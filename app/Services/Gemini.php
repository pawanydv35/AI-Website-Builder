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

    /** Main model first, then optional fallbacks. Free-tier quotas are per model, so a fallback has its own budget. */
    private function models(): array
    {
        $list = array_merge([config('sitebuilder.gemini_model')], explode(',', (string) config('sitebuilder.fallback_models')));
        return array_values(array_unique(array_filter(array_map('trim', $list))));
    }

    private function endpoint(string $model): string
    {
        return "https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent";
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

    // ───────────── result cache: identical request = no new quota used ─────────────
    private function ckey(array $body): string { return 'gemres:' . md5(json_encode($body)); }

    private function cached(array $body): ?array
    {
        return config('sitebuilder.cache') ? Cache::get($this->ckey($body)) : null;
    }

    private function remember(array $body, array $res): void
    {
        if (config('sitebuilder.cache') && $res['text'] !== '') Cache::put($this->ckey($body), $res, 21600);
    }

    // ───────────── pacing (per model) ─────────────
    private function estimate(array $body, bool $search): int
    {
        $t = 0;
        foreach ($body['contents'][0]['parts'] as $p) $t += isset($p['text']) ? intdiv(strlen($p['text']), 3) : 3000;
        return $t + 1500 + ($search ? 30000 : 0);   // grounded calls pull search results into the prompt
    }

    private function window(string $m): array
    {
        $now = time();
        return array_values(array_filter(Cache::get("gemini_usage:$m", []), fn($e) => $e[0] > $now - 60));
    }

    private function record(string $m, int $tokens): void
    {
        $log = $this->window($m); $log[] = [time(), $tokens];
        Cache::put("gemini_usage:$m", $log, 180);
    }

    private function throttle(string $m, int $est): void
    {
        $tpm = min((int) config('sitebuilder.tpm'), (int) Cache::get('gemini_tpm_cap', PHP_INT_MAX)); $rpm = (int) config('sitebuilder.rpm');
        $est = min($est, $tpm);
        for ($i = 0; $i < 60; $i++) {
            $log = $this->window($m);
            if (!$log || (count($log) < $rpm && array_sum(array_column($log, 1)) + $est <= $tpm)) { $this->record($m, $est); return; }
            sleep(2);
        }
        $this->record($m, $est);
    }

    private function coolUntil(string $m): int { return (int) Cache::get("gemini_cool:$m", 0); }

    private function cool(string $m, int $secs): void { Cache::put("gemini_cool:$m", time() + $secs, $secs + 5); }

    /** First model that is not cooling down. If all are, wait briefly, or fail clearly if the wait would be long. */
    private function pickModel(array $models): string
    {
        for ($i = 0; $i < 40; $i++) {
            foreach ($models as $m) if ($this->coolUntil($m) <= time()) return $m;
            $wait = min(array_map(fn($m) => $this->coolUntil($m), $models)) - time();
            if ($wait > 90) throw new \RuntimeException('Gemini quota is used up for now (' . implode(', ', $models) . '). Try again in a few minutes, or add a fallback model with GEMINI_FALLBACK_MODELS in .env.', 429);
            sleep(max(1, min(5, $wait)));
        }
        return $models[0];
    }

    private function waitFor(Response $r, int $attempt): int
    {
        $d = collect($r->json('error.details') ?? [])->pluck('retryDelay')->filter()->first();
        if ($d && preg_match('/([\d.]+)s/', $d, $m)) return min(65, (int) ceil((float) $m[1]) + 1);
        if ($h = $r->header('Retry-After')) return min(65, max(1, (int) $h));
        return min(60, 8 * $attempt);
    }

    /** One call: cached if seen before, paced, and on 429 it moves to the next model or waits. */
    public function generate(string|array $parts, bool $json = false, bool $search = false): array
    {
        $body = $this->body($parts, $json, $search);
        if ($hit = $this->cached($body)) return $hit;
        $est = $this->estimate($body, $search); $models = $this->models(); $last = '';
        for ($attempt = 1; $attempt <= 8; $attempt++) {
            $m = $this->pickModel($models);
            $this->throttle($m, $est);
            $r = Http::withHeaders(['x-goog-api-key' => $this->key()])->timeout(90)->post($this->endpoint($m), $body);
            if ($r->successful()) {
                $res = $this->parse($r->json());
                if ($res['tokens'] > $est) $this->record($m, $res['tokens'] - $est);   // true up with real usage
                $this->remember($body, $res);
                return $res;
            }
            $last = "Gemini error {$r->status()} ($m): " . substr($r->body(), 0, 300);
            if ($r->status() === 429) {
                $daily = str_contains($r->body(), 'PerDay');
                $used = array_sum(array_column($this->window($m), 1));   // we hit the limit at about this many tokens, so pace below it
                if (!$daily && $used > 0) Cache::put('gemini_tpm_cap', max(4000, (int) ($used * 0.75)), 3600);
                $this->cool($m, $daily ? 3600 : $this->waitFor($r, $attempt));
                $this->record($m, (int) config('sitebuilder.tpm'));
                continue;   // pickModel moves to a fallback, or waits if every model is cooling down
            }
            if (in_array($r->status(), [500, 503])) { sleep(min(20, 5 * $attempt)); continue; }
            throw new \RuntimeException($last, $r->status());
        }
        throw new \RuntimeException($last ?: 'Gemini is busy', 429);
    }

    /**
     * Several calls, limited concurrency. Cached results are free. Never throws: a failed job returns an
     * 'error' key so one rate-limited source cannot break the whole run.
     */
    public function batch(array $jobs): array
    {
        $key = $this->key(); $out = []; $models = $this->models();
        foreach (array_chunk($jobs, max(1, (int) config('sitebuilder.concurrency')), true) as $chunk) {
            $pending = [];
            foreach ($chunk as $i => $j) {
                $body = $this->body($j['parts'], $j['json'] ?? false, $j['search'] ?? false);
                if ($hit = $this->cached($body)) { $out[$i] = $hit; continue; }
                $pending[$i] = $body;
            }
            $resp = [];
            if ($pending && $this->coolUntil($models[0]) <= time()) {
                foreach ($pending as $i => $b) $this->throttle($models[0], $this->estimate($b, $jobs[$i]['search'] ?? false));
                try {
                    $resp = Http::pool(function ($pool) use ($pending, $key, $models) {
                        $reqs = [];
                        foreach ($pending as $i => $b)
                            $reqs[] = $pool->as((string) $i)->withHeaders(['x-goog-api-key' => $key])->timeout(90)->post($this->endpoint($models[0]), $b);
                        return $reqs;
                    });
                } catch (\Throwable $e) { $resp = []; }
            }
            foreach ($pending as $i => $b) {
                $r = $resp[(string) $i] ?? null;
                try {
                    if ($r instanceof Response && $r->successful()) { $out[$i] = $this->parse($r->json()); $this->remember($b, $out[$i]); }
                    else $out[$i] = $this->generate($jobs[$i]['parts'], $jobs[$i]['json'] ?? false, $jobs[$i]['search'] ?? false);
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