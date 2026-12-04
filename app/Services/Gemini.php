<?php
namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class Gemini
{
    /** @return array{text:string, sources:array} */
    public function generate(string|array $parts, bool $json = false, bool $search = false): array
    {
        $key = config('sitebuilder.gemini_key');
        if (!$key) throw new \RuntimeException('GEMINI_API_KEY is not set in .env');
        $parts = is_string($parts) ? [['text' => $parts]] : $parts;

        $body = ['contents' => [['parts' => $parts]], 'generationConfig' => ['temperature' => 0.2]];
        // Gemini cannot combine grounding with JSON mode, so search calls ask for JSON in the prompt instead.
        if ($json && !$search) $body['generationConfig']['responseMimeType'] = 'application/json';
        if ($search) $body['tools'] = [['google_search' => new \stdClass]];

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . config('sitebuilder.gemini_model') . ':generateContent';
        $r = Http::withHeaders(['x-goog-api-key' => $key])->timeout(120)
            ->retry(3, 2000, fn($e) => $e instanceof RequestException && in_array($e->response->status(), [429, 500, 503]), throw: false)
            ->post($url, $body);
        if ($r->failed()) throw new \RuntimeException('Gemini error ' . $r->status() . ': ' . substr($r->body(), 0, 300));

        $cand = $r->json('candidates.0');
        $text = collect($cand['content']['parts'] ?? [])->pluck('text')->implode('');
        $sources = collect($cand['groundingMetadata']['groundingChunks'] ?? [])->map(fn($c) => ['title' => str_replace(['|', "\n"], ' ', $c['web']['title'] ?? 'source'), 'uri' => $c['web']['uri'] ?? null])->filter(fn($x) => $x['uri'])->unique('uri')->values()->all();
        return ['text' => $text, 'sources' => $sources];
    }

    public static function json(string $t): array
    {
        $t = trim(preg_replace('/^```(?:json)?|```$/m', '', $t));
        $s = strpos($t, '{'); $e = strrpos($t, '}');
        if ($s === false || $e === false) return [];
        return json_decode(substr($t, $s, $e - $s + 1), true) ?: [];
    }
}
