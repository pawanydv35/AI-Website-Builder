<?php
namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class Gemini
{
    private function key(): string
    {
        $k = config('sitebuilder.gemini_key');
        if (!$k) throw new \RuntimeException('GEMINI_API_KEY is not set in .env');
        return $k;
    }

    private function endpoint(): string
    {
        return 'https://generativelanguage.googleapis.com/v1beta/models/' . config('sitebuilder.gemini_model') . ':generateContent';
    }

    private function body(string|array $parts, bool $json, bool $search): array
    {
        $parts = is_string($parts) ? [['text' => $parts]] : $parts;
        $body = ['contents' => [['parts' => $parts]], 'generationConfig' => ['temperature' => 0.2]];
        // Gemini cannot combine grounding with JSON mode, so search calls ask for JSON in the prompt instead.
        if ($json && !$search) $body['generationConfig']['responseMimeType'] = 'application/json';
        if ($search) $body['tools'] = [['google_search' => new \stdClass]];
        return $body;
    }

    /** @return array{text:string, sources:array, tokens:int} */
    private function parse(array $data): array
    {
        $cand = $data['candidates'][0] ?? [];
        $text = collect($cand['content']['parts'] ?? [])->pluck('text')->implode('');
        $sources = collect($cand['groundingMetadata']['groundingChunks'] ?? [])
            ->map(fn($c) => ['title' => str_replace(['|', "\n"], ' ', $c['web']['title'] ?? 'source'), 'uri' => $c['web']['uri'] ?? null])
            ->filter(fn($x) => $x['uri'])->unique('uri')->values()->all();
        return ['text' => $text, 'sources' => $sources, 'tokens' => (int) ($data['usageMetadata']['totalTokenCount'] ?? 0)];
    }

    // ───────────── pacing: stay under the per-minute request and token quotas ─────────────
    private function estimate(array $body, bool $search): int
    {
        $t = 0;
        foreach ($body['contents'][0]['parts'] as $p) $t += isset($p['text']) ? intdiv(strlen($p['text']), 3) : 3000;
        return $t + 1500 + ($search ? 20000 : 0);   // grounded calls pull search results into the prompt
    }

    private function window(): array
    {
        $now = time();
        return array_values(array_filter(Cache::get('gemini_usage', []), fn($e) => $e[0] > $now - 60));
    }

    private function record(int $tokens): void
    {
        $log = $this->window(); $log[] = [time(), $tokens];
        Cache::put('gemini_usage', $log, 180);
    }

    /** Wait (up to ~2 minutes) until this call fits inside the per-minute budget, then book it. */
    private function throttle(int $est): void
    {
        $tpm = (int) config('sitebuilder.tpm'); $rpm = (int) config('sitebuilder.rpm');
        $est = min($est, $tpm);
        for ($i = 0; $i < 60; $i++) {
            $log = $this->window();
            if (!$log || (count($log) < $rpm && array_sum(array_column($log, 1)) + $est <= $tpm)) { $this->record($est); return; }
            sleep(2);
        }
        $this->record($est);
    }

    private function waitFor(Response $r, int $attempt): int
    {
        $d = collect($r->json('error.details') ?? [])->pluck('retryDelay')->filter()->first();
        if ($d && preg_match('/([\d.]+)s/', $d, $m)) return min(65, (int) ceil((float) $m[1]) + 1);
        if ($h = $r->header('Retry-After')) return min(65, max(1, (int) $h));
        return min(60, 8 * $attempt);
    }

    /** One call. Waits out 429/500/503 using the server's own retry delay. */
    public function generate(string|array $parts, bool $json = false, bool $search = false): array
    {
        $body = $this->body($parts, $json, $search);
        $est = $this->estimate($body, $search);
        for ($attempt = 1; ; $attempt++) {
            $this->throttle($est);
            $r = Http::withHeaders(['x-goog-api-key' => $this->key()])->timeout(90)->post($this->endpoint(), $body);
            if ($r->successful()) {
                $res = $this->parse($r->json());
                if ($res['tokens'] > $est) $this->record($res['tokens'] - $est);   // true up the budget with real usage
                return $res;
            }
            if (in_array($r->status(), [429, 500, 503]) && $attempt <= 4) {
                if ($r->status() === 429) $this->record((int) config('sitebuilder.tpm'));   // make other calls back off too
                sleep($this->waitFor($r, $attempt));
                continue;
            }
            throw new \RuntimeException('Gemini error ' . $r->status() . ': ' . substr($r->body(), 0, 300), $r->status());
        }
    }

    /**
     * Several calls with limited concurrency. Never throws: a failed job comes back with an 'error' key
     * so one rate-limited source cannot break the whole run.
     */
    public function batch(array $jobs): array
    {
        $key = $this->key(); $out = [];
        foreach (array_chunk($jobs, max(1, (int) config('sitebuilder.concurrency')), true) as $chunk) {
            $bodies = [];
            foreach ($chunk as $i => $j) {
                $bodies[$i] = $this->body($j['parts'], $j['json'] ?? false, $j['search'] ?? false);
                $this->throttle($this->estimate($bodies[$i], $j['search'] ?? false));
            }
            try {
                $resp = Http::pool(function ($pool) use ($bodies, $key) {
                    $reqs = [];
                    foreach ($bodies as $i => $b)
                        $reqs[] = $pool->as((string) $i)->withHeaders(['x-goog-api-key' => $key])->timeout(90)->post($this->endpoint(), $b);
                    return $reqs;
                });
            } catch (\Throwable $e) { $resp = []; }
            foreach ($chunk as $i => $j) {
                $r = $resp[(string) $i] ?? null;
                try {
                    $out[$i] = ($r instanceof Response && $r->successful())
                        ? $this->parse($r->json())
                        : $this->generate($j['parts'], $j['json'] ?? false, $j['search'] ?? false);
                } catch (\Throwable $e) {
                    $out[$i] = ['text' => '', 'sources' => [], 'tokens' => 0, 'error' => $e->getMessage()];
                }
            }
        }
        ksort($out);
        return $out;
    }

    public static function json(string $t): array
    {
        $t = trim(preg_replace('/^```(?:json)?|```$/m', '', $t));
        $s = strpos($t, '{'); $e = strrpos($t, '}');
        if ($s === false || $e === false) return [];
        return json_decode(substr($t, $s, $e - $s + 1), true) ?: [];
    }
}