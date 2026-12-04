<?php
namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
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

    /** @return array{text:string, sources:array} */
    private function parse(array $data): array
    {
        $cand = $data['candidates'][0] ?? [];
        $text = collect($cand['content']['parts'] ?? [])->pluck('text')->implode('');
        $sources = collect($cand['groundingMetadata']['groundingChunks'] ?? [])
            ->map(fn($c) => ['title' => str_replace(['|', "\n"], ' ', $c['web']['title'] ?? 'source'), 'uri' => $c['web']['uri'] ?? null])
            ->filter(fn($x) => $x['uri'])->unique('uri')->values()->all();
        return ['text' => $text, 'sources' => $sources];
    }

    /** One call, with retries on 429/500/503. */
    public function generate(string|array $parts, bool $json = false, bool $search = false): array
    {
        $r = Http::withHeaders(['x-goog-api-key' => $this->key()])->timeout(90)
            ->retry(3, 2000, fn($e) => $e instanceof RequestException && in_array($e->response->status(), [429, 500, 503]), throw: false)
            ->post($this->endpoint(), $this->body($parts, $json, $search));
        if ($r->failed()) throw new \RuntimeException('Gemini error ' . $r->status() . ': ' . substr($r->body(), 0, 300));
        return $this->parse($r->json());
    }

    /**
     * Several calls at once (4 at a time, to respect free-tier rate limits).
     * Any call that fails is retried on its own with the normal retrying path.
     * @param array<int, array{parts:string|array, json?:bool, search?:bool}> $jobs
     */
    public function batch(array $jobs): array
    {
        $key = $this->key(); $out = [];
        foreach (array_chunk($jobs, 4, true) as $chunk) {
            $resp = Http::pool(function ($pool) use ($chunk, $key) {
                $reqs = [];
                foreach ($chunk as $i => $j)
                    $reqs[] = $pool->as((string) $i)->withHeaders(['x-goog-api-key' => $key])->timeout(90)
                        ->post($this->endpoint(), $this->body($j['parts'], $j['json'] ?? false, $j['search'] ?? false));
                return $reqs;
            });
            foreach ($chunk as $i => $j) {
                $r = $resp[(string) $i] ?? null;
                $out[$i] = ($r instanceof Response && $r->successful())
                    ? $this->parse($r->json())
                    : $this->generate($j['parts'], $j['json'] ?? false, $j['search'] ?? false);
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
