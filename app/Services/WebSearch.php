<?php
namespace App\Services;

use Illuminate\Support\Facades\Http;

/** Plain web search (DuckDuckGo's HTML page, no API key, no Gemini quota). */
class WebSearch
{
    /** @return array<int, array{title:string, url:string, snippet:string}> */
    public function search(string $query, int $limit = 8): array
    {
        try {
            $r = Http::withUserAgent('Mozilla/5.0 (compatible; SiteBuilderBot/1.0)')->asForm()->timeout(12)
                ->post('https://html.duckduckgo.com/html/', ['q' => $query]);
            if (!$r->ok()) return [];
            libxml_use_internal_errors(true);
            $d = new \DOMDocument();
            $d->loadHTML('<?xml encoding="utf-8"?>' . $r->body());
            $x = new \DOMXPath($d);
            $out = [];
            foreach ($x->query('//div[contains(@class,"result__body")]') as $node) {
                $a = $x->query('.//a[contains(@class,"result__a")]', $node)->item(0);
                if (!$a) continue;
                $href = $a->getAttribute('href');
                if (preg_match('~uddg=([^&]+)~', $href, $m)) $href = urldecode($m[1]);
                elseif (str_starts_with($href, '//')) $href = 'https:' . $href;
                $host = parse_url($href, PHP_URL_HOST) ?: '';
                if (!str_starts_with($href, 'http') || str_contains($host, 'duckduckgo.com')) continue;   // skip ads
                $sn = $x->query('.//*[contains(@class,"result__snippet")]', $node)->item(0);
                $out[] = ['title' => trim($a->textContent), 'url' => $href, 'snippet' => $sn ? trim($sn->textContent) : ''];
                if (count($out) >= $limit) break;
            }
            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }
}