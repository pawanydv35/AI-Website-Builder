<?php
namespace App\Services;

use Illuminate\Support\Facades\Http;

class SourceFetcher
{
    const SOCIAL = ['instagram.com', 'facebook.com', 'fb.com', 'linkedin.com', 'x.com', 'twitter.com', 'tiktok.com'];

    /** Fetch a public URL safely. Returns status ok|blocked|failed, text, note. */
    public function url(string $url): array
    {
        try {
            $cur = $url; $hops = 0;
            while (true) {
                $this->assertPublic($cur);   // SSRF guard, re-checked on every redirect hop
                $r = Http::withUserAgent('Mozilla/5.0 (compatible; SiteBuilderBot/1.0)')
                    ->connectTimeout(5)->timeout(8)->withOptions(['allow_redirects' => false])->get($cur);
                if ($r->redirect() && $hops++ < 4) { $cur = $this->absolute($cur, $r->header('Location')); continue; }
                break;
            }
        } catch (\Throwable $e) {
            return ['status' => 'failed', 'text' => '', 'note' => $e->getMessage()];
        }
        if (in_array($r->status(), [401, 403, 429, 451, 999]))
            return ['status' => 'blocked', 'text' => '', 'note' => "Site refused automated access (HTTP {$r->status()})."];
        if (preg_match('~(consent|accounts)\.google\.|/login|/signin|/accounts/login~i', $cur))
            return ['status' => 'blocked', 'text' => '', 'note' => 'Redirected to a consent or login page.'];
        if ($r->failed()) return ['status' => 'failed', 'text' => '', 'note' => "HTTP {$r->status()}"];

        [$text, $metaCount, $bodyLen] = $this->parse($r->body());
        if ($bodyLen < 200 && $metaCount < 2)
            return ['status' => 'blocked', 'text' => '', 'note' => 'Page has no readable content (login wall or JavaScript-only).'];
        $host = preg_replace('/^www\./', '', parse_url($cur, PHP_URL_HOST) ?? '');
        $partial = in_array($host, self::SOCIAL) && $bodyLen < 400;
        return ['status' => 'ok', 'text' => $text, 'note' => $partial ? 'Partial: only the public preview of this social page was readable.' : null];
    }

    public function file(string $absPath, string $mime): string
    {
        try {
            if ($mime === 'application/pdf')
                return trim((new \Smalot\PdfParser\Parser())->parseFile($absPath)->getText());
            if (str_starts_with($mime, 'text/') || $mime === 'application/csv')
                return trim(file_get_contents($absPath));
        } catch (\Throwable $e) {}
        return '';   // images / scanned PDFs are read by the vision model instead
    }

    private function parse(string $html): array
    {
        libxml_use_internal_errors(true);
        $d = new \DOMDocument();
        $d->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $x = new \DOMXPath($d);
        $parts = [];
        if ($t = $d->getElementsByTagName('title')->item(0)) $parts[] = 'title: ' . trim($t->textContent);
        foreach ($x->query('//meta[@property or @name]') as $m) {
            $k = $m->getAttribute('property') ?: $m->getAttribute('name');
            if (preg_match('/^(og:(title|description|site_name)|description)$/', $k) && $m->getAttribute('content'))
                $parts[] = "$k: " . $m->getAttribute('content');
        }
        foreach ($x->query('//script[@type="application/ld+json"]') as $s) $parts[] = 'JSON-LD: ' . trim($s->textContent);
        $metaCount = count($parts);
        foreach (['script', 'style', 'noscript', 'svg', 'iframe'] as $tag)
            foreach (iterator_to_array($d->getElementsByTagName($tag)) as $n) $n->parentNode?->removeChild($n);
        $body = trim(preg_replace('/\s+/', ' ', $d->getElementsByTagName('body')->item(0)?->textContent ?? ''));
        $text = implode("\n", $parts) . "\n\nPAGE TEXT:\n" . mb_substr($body, 0, 12000);
        return [$text, $metaCount, strlen($body)];
    }

    private function assertPublic(string $url): void
    {
        $p = parse_url($url);
        if (!in_array($p['scheme'] ?? '', ['http', 'https']) || empty($p['host'])) throw new \RuntimeException('Invalid URL');
        $ips = gethostbynamel($p['host']) ?: [];
        if (!$ips) throw new \RuntimeException('Host could not be resolved');
        foreach ($ips as $ip)
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
                throw new \RuntimeException('Blocked: URL points to a private address');
    }

    private function absolute(string $base, string $loc): string
    {
        if (parse_url($loc, PHP_URL_SCHEME)) return $loc;
        $b = parse_url($base);
        return $b['scheme'] . '://' . $b['host'] . (str_starts_with($loc, '/') ? '' : '/') . $loc;
    }
}
