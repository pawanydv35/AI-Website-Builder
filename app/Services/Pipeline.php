<?php
namespace App\Services;

use App\Models\{Fact, Project, Question, Section, Source};
use Illuminate\Support\Facades\Storage;

class Pipeline
{
    const SINGLE = ['phone', 'email', 'address', 'hours'];
    const FIELDS = ['phone', 'email', 'address', 'hours', 'category', 'service', 'price', 'about', 'social'];
    const AI_SECTIONS = ['hero', 'about', 'services'];
    const SCHEMA = [
        'hero' => '"hero":{"headline":"","subheadline":"","cta_label":""}',
        'about' => '"about":{"title":"","body":""}',
        'services' => '"services":{"title":"","intro":"","items":[{"name":"","description":""}]}',
    ];

    public function __construct(private Gemini $ai, private SourceFetcher $fetch, private WebSearch $web) {}

    /** Problems from this request (e.g. rate limits), shown to the owner instead of crashing. */
    public array $issues = [];

    // ───────────── 1. Ingest + extract ─────────────
    public function run(Project $p): void
    {
        set_time_limit(300);
        $p->update(['status' => 'processing']);

        $known = $p->sources()->pluck('url')->all();
        $new = [];
        foreach ($p->links ?? [] as $u) if (!in_array($u, $known) && ($s = $this->ingestUrl($p, $u, 'link', false))) $new[] = $s;
        if ($p->gbp_url && !in_array($p->gbp_url, $known) && ($s = $this->ingestUrl($p, $p->gbp_url, 'gbp', false))) $new[] = $s;
        foreach ($p->sources()->where('kind', 'file')->where('status', 'pending')->get() as $s) {
            $s->text = $this->fetch->file(Storage::disk('public')->path($s->path), $s->mime);
            $s->status = 'ok';
            $s->save();
            $new[] = $s;
        }
        // Retry sources that failed earlier because of a rate limit; failed web searches are simply re-run.
        $p->sources()->where('kind', 'search')->where('status', 'failed')->delete();
        foreach ($p->sources()->where('status', 'failed')->where('kind', '!=', 'search')->where('note', 'like', 'Rate limit or API error%')->get() as $s) {
            $s->update(['status' => 'ok', 'note' => null]);
            $new[] = $s;
        }
        // Calls are paced and run with limited concurrency (see Gemini::batch).
        $this->extractMany($p, $new, !$p->questions()->where('kind', 'disambiguation')->exists());
        foreach ($new as $s) if (in_array($s->kind, ['link', 'gbp'])) $this->checkUseful($p, $s);
        $this->finalize($p);
    }

    private function ingestUrl(Project $p, string $url, string $kind, bool $extractNow = true): ?Source
    {
        $r = $this->fetch->url($url);
        $s = $p->sources()->create(['kind' => $kind, 'label' => $url, 'url' => $url, 'text' => $r['text'], 'status' => $r['status'], 'note' => $r['note']]);
        if ($r['status'] !== 'ok') { $this->askToPaste($p, $s, $r['note']); return null; }
        if (!$extractNow) return $s;
        $this->extract($p, $s);
        $this->checkUseful($p, $s);
        return null;
    }

    /** A page that opened but produced no verifiable facts (login wall, generic page) is treated as blocked. */
    private function checkUseful(Project $p, Source $s): void
    {
        if ($s->status !== 'ok' || $p->facts()->where('source_id', $s->id)->exists()) return;
        $note = 'The page opened, but nothing verifiable about this business was found (login wall or generic page).';
        $s->update(['status' => 'blocked', 'note' => $note]);
        $this->askToPaste($p, $s, $note);
    }

    private function askToPaste(Project $p, Source $s, ?string $note): void
    {
        $p->questions()->create(['kind' => 'blocked_source', 'source_id' => $s->id,
            'prompt' => "We couldn't read {$s->url} ($note) Paste anything useful from it (bio, phone, hours, services, prices), or skip it."]);
    }

    /** Build the Gemini request that extracts facts from ONE source. */
    private function extractJob(Project $p, Source $s): ?array
    {
        $prompt = "Extract facts about the business \"{$p->business_name}\" ({$p->city}) from the source below.\n"
            . "RULES: only facts explicitly stated; never infer or guess; ignore other businesses; if the source is not about this business return an empty list.\n"
            . "Fields: phone, email, address, hours (one string), category (e.g. salon), service (\"Name\" or \"Name: description as written\"), price (\"Item | amount exactly as written\"), about (one factual statement), social (full URL).\n"
            . "For each fact give \"evidence\": a SHORT VERBATIM quote from the source.\n"
            . 'Return JSON: {"facts":[{"field":"","value":"","evidence":""}]}' . "\n\nSOURCE: {$s->label}\n";
        if (filled($s->text))
            return ['verify' => true, 'job' => ['parts' => [['text' => $prompt . mb_substr($s->text, 0, 12000)]], 'json' => true]];
        if ($s->path && $s->mime) {
            $b64 = base64_encode(Storage::disk('public')->get($s->path));
            return ['verify' => false, 'job' => ['parts' => [['text' => $prompt . '(see attached file)'], ['inline_data' => ['mime_type' => $s->mime, 'data' => $b64]]], 'json' => true]];
        }
        return null;
    }

    private function failSource(Source $s, string $err): void
    {
        $s->update(['status' => 'failed', 'note' => 'Rate limit or API error while reading this source. Wait a minute, then click "Re-read sources". (' . \Illuminate\Support\Str::limit($err, 120) . ')']);
        $this->issues[] = $err;
    }

    private function extract(Project $p, Source $s): void
    {
        if (!($b = $this->extractJob($p, $s))) return;
        $this->saveFacts($p, $s, $b['verify'], $this->ai->generate($b['job']['parts'], json: true)['text']);
    }

    /** Keep a fact only if its verbatim quote really exists in the source text. */
    private function saveFacts(Project $p, Source $s, bool $verify, string $text): void
    {
        $out = Gemini::json($text)['facts'] ?? [];
        $norm = fn($t) => preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $t));
        foreach ($out as $f) {
            $field = $f['field'] ?? ''; $val = trim((string) ($f['value'] ?? ''));
            if (!in_array($field, self::FIELDS) || $val === '') continue;
            if ($verify && !str_contains($norm($s->text), $norm($f['evidence'] ?? '~'))) continue; // hallucination guard
            $p->facts()->create(['source_id' => $s->id, 'field' => $field, 'value' => $val,
                'evidence' => $f['evidence'] ?? null, 'origin' => $s->label]);
        }
    }

    private function extractMany(Project $p, array $sources, bool $discover): void
    {
        $jobs = []; $meta = [];
        foreach ($sources as $s) if ($b = $this->extractJob($p, $s)) { $jobs[] = $b['job']; $meta[] = [$s, $b['verify']]; }
        if ($jobs) {
            $res = $this->ai->batch($jobs);
            foreach ($meta as $i => [$s, $v]) {
                if (!empty($res[$i]['error'])) { $this->failSource($s, $res[$i]['error']); continue; }
                $this->saveFacts($p, $s, $v, $res[$i]['text'] ?? '');
            }
        }
        // The web search is the heaviest call (search results are added to the prompt), so it runs alone, last.
        if ($discover && config('sitebuilder.auto_search')) {
            try {
                if (config('sitebuilder.search_provider') === 'gemini') $this->saveDiscovery($p, $this->ai->generate($this->discoverJob($p)['parts'], search: true));
                else $this->discoverViaWeb($p);
            }
            catch (\Throwable $e) {
                $p->sources()->create(['kind' => 'search', 'label' => 'Web search: businesses with this name', 'status' => 'failed',
                    'note' => 'Rate limit or API error. Use the Web search panel to try again.']);
                $this->issues[] = $e->getMessage();
            }
        }
    }

    // ───────────── 2. Web search + "which business?" ─────────────
    /** Plain web search, then ONE small Gemini call that reads only the result snippets. */
    private function discoverViaWeb(Project $p): void
    {
        $results = $this->web->search("{$p->business_name} {$p->city}", 8);
        if (!$results) throw new \RuntimeException('Web search returned no results (the search site may be blocking this network).');
        $list = collect($results)->map(fn($r, $i) => ($i + 1) . ". {$r['title']} | {$r['url']} | {$r['snippet']}")->implode("\n");
        $res = $this->ai->generate(
            "From ONLY these web search results, list the distinct real businesses called \"{$p->business_name}\" in or near {$p->city}. Use nothing outside the results; leave a field empty if it is not in the results. "
            . "\"website\" must be a URL from the results. \"details\" is plain text copied from the results about that business (phone, hours, services, prices, social links). "
            . "Return ONLY JSON: {\"candidates\":[{\"name\":\"\",\"address\":\"\",\"website\":\"\",\"summary\":\"\",\"details\":\"\"}]} (max 3). Empty list if none match.\n\n$list", json: true);
        $res['sources'] = collect($results)->map(fn($r) => ['title' => \Illuminate\Support\Str::limit($r['title'], 40), 'uri' => $r['url']])->all();
        $this->saveDiscovery($p, $res);
    }

    private function discoverJob(Project $p): array
    {
        $hints = trim(($p->gbp_url ? "Google listing the owner gave: {$p->gbp_url}\n" : '') . implode("\n", $p->links ?? []));
        return ['search' => true, 'parts' =>
            "Use Google Search to find real businesses named \"{$p->business_name}\" in or near {$p->city}. Different businesses with similar names count separately. "
            . "Never invent one; return an empty list if you find none. For each, \"details\" is plain text listing ONLY what public sources state about that business: phone, email, opening hours, services, prices, social links (write nothing you did not find). "
            . "Return ONLY JSON: {\"candidates\":[{\"name\":\"\",\"address\":\"\",\"website\":\"\",\"summary\":\"\",\"details\":\"\"}]} (max 3).\n$hints"];
    }

    private function saveDiscovery(Project $p, array $res): void
    {
        $c = array_slice(Gemini::json($res['text'])['candidates'] ?? [], 0, 5);
        $p->sources()->create(['kind' => 'search', 'label' => "Web search: businesses named \"{$p->business_name}\" in {$p->city}", 'status' => 'ok',
            'note' => $this->searchNote($res['sources'], count($c) . ' possible business(es) found')]);
        if (!$c) return;
        $p->questions()->create([
            'kind' => 'disambiguation',
            'prompt' => count($c) > 1
                ? "We found several businesses matching \"{$p->business_name}\" in {$p->city}. Which one is yours?"
                : "We found this business on the web. Is it yours?",
            'options' => $c,
        ]);
    }

    private function enrich(Project $p, array $c): void
    {
        if (!empty($c['details'])) {
            $detail = $c['details']; $note = 'From the earlier web search (Google Search grounding)';
        } else {   // older questions without stored details
            $res = $this->ai->generate(
                "Using Google Search, report ONLY what public sources state about the business \"{$c['name']}\" at \"{$c['address']}\": phone, email, opening hours, services, prices, social links. Write 'unknown' for anything not found. Do not guess.",
                search: true);
            $detail = $res['text']; $note = $this->searchNote($res['sources']);
        }
        $text = "Business: {$c['name']}\nAddress: {$c['address']}\nWebsite: " . ($c['website'] ?? '') . "\nSummary: " . ($c['summary'] ?? '') . "\n\n" . $detail;
        $s = $p->sources()->create(['kind' => 'search', 'label' => "Web search: {$c['name']}", 'text' => $text, 'status' => 'ok', 'note' => $note]);
        $this->extract($p, $s);
        if (!empty($c['website']) && !$p->sources()->where('url', $c['website'])->exists()) $this->ingestUrl($p, $c['website'], 'link');
    }

    /** Owner-triggered web search: results become a source; facts still need a verbatim quote. */
    public function webSearch(Project $p, string $query): void
    {
        set_time_limit(300);
        if (config('sitebuilder.search_provider') === 'gemini') {
            $res = $this->ai->generate(
                "Using Google Search, find what public sources state about the business \"{$p->business_name}\" in {$p->city} for this request: {$query}\n"
                . "Report ONLY what sources explicitly state about THIS business (phone, email, address, hours, services, prices, social links, short description). "
                . "Write 'unknown' for anything not found. Never guess. Ignore other businesses with similar names.", search: true);
            $text = $res['text']; $links = $res['sources'];
        } else {
            $results = $this->web->search("{$p->business_name} {$p->city} $query", 8);
            if (!$results) throw new \RuntimeException('Web search returned no results (the search site may be blocking this network). Try a different query.');
            $text = ''; $links = [];
            foreach ($results as $r) {
                $text .= "[{$r['title']}] {$r['url']}\n{$r['snippet']}\n\n";
                $links[] = ['title' => \Illuminate\Support\Str::limit($r['title'], 40), 'uri' => $r['url']];
            }
            foreach (array_slice($results, 0, 3) as $r) {   // read the top pages too (public addresses only)
                $page = $this->fetch->url($r['url']);
                if ($page['status'] === 'ok') $text .= "PAGE {$r['url']}:\n" . mb_substr($page['text'], 0, 2500) . "\n\n";
            }
        }
        $s = $p->sources()->create(['kind' => 'search', 'label' => "Web search: $query", 'text' => $text, 'status' => 'ok', 'note' => $this->searchNote($links)]);
        $this->extract($p, $s);
        $this->finalize($p);
    }

    private function searchNote(array $links, string $head = 'Google Search grounding'): string
    {
        return $head . "\n" . collect($links)->take(8)->map(fn($l) => $l['title'] . '|' . $l['uri'])->implode("\n");
    }

    // ───────────── 3. Conflicts + missing info → questions ─────────────
    public function finalize(Project $p): void
    {
        $waiting = $p->openQuestions()->whereIn('kind', ['disambiguation', 'blocked_source'])->exists();
        if (!$waiting) { $this->detectConflicts($p); $this->detectMissing($p); }
        $p->update(['status' => $p->openQuestions()->exists() ? 'needs_input' : (in_array($p->status, ['generated', 'published']) ? $p->status : 'ready')]);
    }

    private function norm(string $field, string $v): string
    {
        return match ($field) {
            'phone' => substr(preg_replace('/\D/', '', $v), -10),
            'email' => mb_strtolower(trim($v)),
            default => preg_replace('/[^a-z0-9]/', '', mb_strtolower($v)),
        };
    }

    private function same(string $field, string $a, string $b): bool
    {
        $a = $this->norm($field, $a); $b = $this->norm($field, $b);
        if ($a === $b) return true;
        return in_array($field, ['address', 'hours']) && min(strlen($a), strlen($b)) >= 8 && (str_contains($a, $b) || str_contains($b, $a));
    }

    /** Same item priced differently by two sources → ask. Same item, same price → de-duplicate. */
    private function detectPriceConflicts(Project $p): void
    {
        $amt = fn($f) => preg_replace('/\D/', '', explode('|', $f->value, 2)[1] ?? '');
        $groups = $p->facts()->where('field', 'price')->whereIn('status', ['active', 'conflict'])->get()
            ->reject(fn($f) => $f->origin === 'user')
            ->groupBy(fn($f) => $this->norm('x', explode('|', $f->value, 2)[0]));
        foreach ($groups as $fs) {
            $distinct = $fs->unique($amt)->values();
            $fs->diff($distinct)->each->update(['status' => 'rejected']);
            if ($distinct->count() < 2) continue;
            $ids = $distinct->pluck('id');
            if ($p->openQuestions()->where('kind', 'conflict')->where('field', 'price')->get()->contains(fn($q) => collect($q->options)->pluck('id')->intersect($ids)->isNotEmpty())) continue;
            $distinct->each->update(['status' => 'conflict']);
            $item = trim(explode('|', $distinct->first()->value, 2)[0]);
            $p->questions()->create(['kind' => 'conflict', 'field' => 'price', 'prompt' => "Your sources show different prices for \"$item\". Which is right?",
                'options' => $distinct->map(fn($f) => ['id' => $f->id, 'value' => $f->value, 'origin' => $f->origin])->all()]);
        }
    }

    private function detectConflicts(Project $p): void
    {
        $this->detectPriceConflicts($p);
        foreach (self::SINGLE as $field) {
            $facts = $p->facts()->where('field', $field)->whereIn('status', ['active', 'conflict'])->get();
            if ($facts->contains('origin', 'user')) continue;           // user already decided
            if ($p->questions()->where('kind', 'conflict')->where('field', $field)->where('resolved', true)->exists()) continue;
            $distinct = collect();
            foreach ($facts as $f) if (!$distinct->contains(fn($d) => $this->same($field, $d->value, $f->value))) $distinct->push($f);
            if ($distinct->count() < 2) { $facts->each->update(['status' => 'active']); continue; }
            if ($p->openQuestions()->where('kind', 'conflict')->where('field', $field)->exists()) continue;
            $facts->each->update(['status' => 'conflict']);
            $p->questions()->create([
                'kind' => 'conflict', 'field' => $field,
                'prompt' => "Your sources disagree about the $field. Which is correct?",
                'options' => $distinct->map(fn($f) => ['id' => $f->id, 'value' => $f->value, 'origin' => $f->origin])->values()->all(),
            ]);
        }
    }

    private function detectMissing(Project $p): void
    {
        $has = fn($f) => $p->facts()->where('field', $f)->where('status', 'active')->exists();
        $need = [];
        if (!$has('phone') && !$has('email')) $need['contact'] = 'We could not find a phone number or email for customers to reach you. What should we show?';
        if (!$has('address')) $need['address'] = 'We could not find a street address. What is it? (Skip if you are online/mobile only.)';
        if (!$has('service')) $need['service'] = 'We could not find what you offer. List your services, one per line.';
        foreach ($need as $field => $prompt)
            if (!$p->questions()->where('kind', 'missing')->where('field', $field)->exists())
                $p->questions()->create(['kind' => 'missing', 'field' => $field, 'prompt' => $prompt]);
    }

    public function answer(Project $p, Question $q, ?string $choice, ?string $custom): void
    {
        set_time_limit(300);
        $custom = trim((string) $custom);
        $user = fn($field, $val) => $p->facts()->create(['field' => $field, 'value' => $val, 'origin' => 'user']);

        switch ($q->kind) {
            case 'disambiguation':
                if (is_numeric($choice) && isset($q->options[(int) $choice])) $this->enrich($p, $q->options[(int) $choice]);
                break;
            case 'blocked_source':
                if ($choice !== 'skip' && $custom !== '') {
                    $s = $p->sources()->create(['kind' => 'paste', 'label' => 'Pasted by owner (instead of ' . ($q->source?->url ?? 'link') . ')', 'text' => $custom, 'status' => 'ok']);
                    $this->extract($p, $s);
                }
                break;
            case 'conflict':
                $base = $p->facts()->where('field', $q->field)->where('status', 'conflict');
                if ($q->field === 'price') $base->whereIn('id', collect($q->options)->pluck('id'));
                $base->get()->each(fn($f) => $f->update(['status' => $choice === 'all'
                    || (!in_array($choice, ['custom', 'skip']) && ($f->id == $choice || $this->sameAsChosen($p, $q->field, $choice, $f))) ? 'active' : 'rejected']));
                if ($choice === 'custom' && $custom !== '') $user($q->field, $custom);
                break;
            case 'missing':
                if ($choice === 'skip' || $custom === '') break;
                if ($q->field === 'service') foreach (preg_split('/\R/', $custom) as $l) { if (trim($l) !== '') $user('service', trim($l)); }
                elseif ($q->field === 'contact') $user(str_contains($custom, '@') ? 'email' : 'phone', $custom);
                else $user($q->field, $custom);
                break;
        }
        $q->update(['answer' => $choice === 'custom' || $q->kind !== 'disambiguation' ? ($custom ?: $choice) : $choice, 'resolved' => true]);
        $this->finalize($p);
    }

    private function sameAsChosen(Project $p, string $field, ?string $choice, Fact $f): bool
    {
        $c = is_numeric($choice) ? Fact::find($choice) : null;   // duplicates of the chosen value from other sources stay active
        return $c && $this->norm($field, $c->value) === $this->norm($field, $f->value);
    }

    // ───────────── 4. Generate / regenerate ─────────────
    public function facts(Project $p): array
    {
        $out = ['business_name' => $p->business_name, 'city' => $p->city];
        $multi = ['service' => 'services', 'price' => 'prices', 'about' => 'about_facts', 'social' => 'socials'];
        foreach ($p->facts()->where('status', 'active')->get() as $f) {
            if (isset($multi[$f->field])) $out[$multi[$f->field]][] = $f->value;
            elseif (in_array($f->field, ['phone', 'email']) && isset($out[$f->field])) { if (!str_contains($out[$f->field], $f->value)) $out[$f->field] .= ' / ' . $f->value; }
            else $out[$f->field] = $f->value;
        }
        foreach ($out as $k => $v) if (is_array($v)) $out[$k] = array_values(array_unique($v));
        return $out;
    }

    public function generate(Project $p): void
    {
        set_time_limit(300);
        $facts = $this->facts($p);
        $keys = array_values(array_filter(self::AI_SECTIONS, fn($k) => $k !== 'services' || !empty($facts['services'])));
        $copy = $this->copy($facts, $keys);
        $p->sections()->delete();
        $static = $this->staticSections($p, $facts);
        $i = 0;
        foreach (['hero', 'about', 'services', 'pricing', 'gallery', 'contact'] as $type) {
            $content = $copy[$type] ?? $static[$type] ?? null;
            if (!$content) continue;
            $p->sections()->create(['type' => $type, 'position' => $i++, 'content' => $content,
                'warnings' => in_array($type, self::AI_SECTIONS) ? $this->guard($content, $facts) : []]);
        }
        $p->update(['status' => $p->status === 'published' ? 'published' : 'generated']);
    }

    public function regenerate(Section $s, ?string $instruction): void
    {
        $p = $s->project; $facts = $this->facts($p);
        if (in_array($s->type, self::AI_SECTIONS)) {
            $content = $this->copy($facts, [$s->type], $instruction, $s->content)[$s->type] ?? $s->content;
            $s->update(['content' => $content, 'warnings' => $this->guard($content, $facts)]);
        } else {
            $content = $this->staticSections($p, $facts)[$s->type] ?? $s->content;
            $s->update(['content' => $content, 'warnings' => []]);
        }
    }

    private function copy(array $facts, array $keys, ?string $instr = null, ?array $current = null): array
    {
        $schema = '{' . implode(',', array_map(fn($k) => self::SCHEMA[$k], $keys)) . '}';
        $prompt = "You write website copy for a small business using ONLY the FACTS JSON below.\n"
            . "GOLDEN RULE: never invent facts. No made-up numbers, years, awards, prices, testimonials, guarantees, staff names or locations. Do not claim anything not in FACTS.\n"
            . "If there is little to say, write less. Warm, clear, concise. Service items must map 1:1 to FACTS.services; description only restates what FACTS gives (else \"\").\n"
            . ($instr ? "Owner's instruction for this rewrite (still obey the golden rule): $instr\nCurrent text: " . json_encode($current) . "\n" : '')
            . "Return JSON exactly shaped like $schema\n\nFACTS:\n" . json_encode($facts, JSON_UNESCAPED_UNICODE);
        return Gemini::json($this->ai->generate($prompt, json: true)['text']);
    }

    /** Sections built straight from facts: the AI never touches phone numbers, prices, hours or photos. */
    private function staticSections(Project $p, array $f): array
    {
        $o = [];
        if (!empty($f['prices'])) $o['pricing'] = ['title' => 'Pricing', 'items' => array_map(function ($v) {
            [$n, $pr] = array_pad(array_map('trim', explode('|', $v, 2)), 2, '');
            return ['name' => $n, 'price' => $pr];
        }, $f['prices'])];
        $imgs = $p->sources()->where('kind', 'file')->where('mime', 'like', 'image/%')->pluck('path')->map(fn($x) => Storage::disk('public')->url($x))->all();
        if ($imgs) $o['gallery'] = ['title' => 'Gallery', 'images' => $imgs];
        $c = array_filter(['phone' => $f['phone'] ?? null, 'email' => $f['email'] ?? null, 'address' => $f['address'] ?? null, 'hours' => $f['hours'] ?? null, 'socials' => $f['socials'] ?? null]);
        if ($c) $o['contact'] = ['title' => 'Contact'] + $c;
        return $o;
    }

    /** Flag numbers / emails / URLs in AI copy that appear nowhere in the verified facts. */
    private function guard(array $content, array $facts): array
    {
        $blob = json_encode($facts, JSON_UNESCAPED_UNICODE);
        $tok = fn($t) => collect((preg_match_all('/\d[\d\s,.\-]*\d|\d/', $t, $m) ? $m[0] : []))->map(fn($x) => preg_replace('/\D/', '', $x))->all();
        $known = $tok($blob); $warn = [];
        array_walk_recursive($content, function ($s) use (&$warn, $tok, $known, $blob) {
            foreach ($tok((string) $s) as $n) if (!in_array($n, $known)) $warn[] = "Number \"$n\" is not in your sources.";
            if (preg_match_all('~[\w.+-]+@[\w-]+\.[\w.]+|https?://\S+~i', (string) $s, $m))
                foreach ($m[0] as $x) if (stripos($blob, $x) === false) $warn[] = "\"$x\" is not in your sources.";
        });
        return array_values(array_unique($warn));
    }
}