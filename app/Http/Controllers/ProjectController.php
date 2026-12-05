<?php
namespace App\Http\Controllers;

use App\Models\{Project, Question, Section};
use App\Services\Pipeline;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProjectController extends Controller
{
    public function __construct(private Pipeline $pipe) {}

    public function home() { return view('home'); }

    public function store(Request $r)
    {
        $d = $r->validate([
            'business_name' => 'required|string|max:150', 'city' => 'required|string|max:100',
            'gbp_url' => 'nullable|url|max:1000', 'links' => 'nullable|string|max:4000',
            'files.*' => 'file|max:8192|mimes:pdf,txt,csv,jpg,jpeg,png,webp',
        ]);
        $links = collect(preg_split('/\R/', $d['links'] ?? ''))->map('trim')->filter(fn($u) => filter_var($u, FILTER_VALIDATE_URL))->unique()->values()->all();
        $p = Project::create(['business_name' => $d['business_name'], 'city' => $d['city'], 'gbp_url' => $d['gbp_url'] ?? null, 'links' => $links, 'status' => 'processing']);
        foreach ($r->file('files', []) as $f) {
            $path = $f->store("projects/{$p->id}", 'public');
            $p->sources()->create(['kind' => 'file', 'label' => $f->getClientOriginalName(), 'path' => $path, 'mime' => $f->getMimeType(), 'status' => 'pending']);
        }
        return $this->guarded($p, fn() => $this->pipe->run($p));
    }

    public function show(Project $project)
    {
        $project->load(['sources', 'questions' => fn($q) => $q->where('resolved', false), 'facts', 'sections']);
        return view('project', ['p' => $project]);
    }

    public function rerun(Project $project) { return $this->guarded($project, fn() => $this->pipe->run($project)); }

    public function answer(Request $r, Project $project, Question $question)
    {
        abort_unless($question->project_id === $project->id && !$question->resolved, 404);
        return $this->guarded($project, fn() => $this->pipe->answer($project, $question, $r->input('choice'), $r->input('custom')));
    }

    public function generate(Project $project)
    {
        if ($project->openQuestions()->exists()) return back()->with('error', 'Please answer the open questions first.');
        return $this->guarded($project, fn() => $this->pipe->generate($project), 'Website generated.');
    }

    public function updateSection(Request $r, Project $project, Section $section)
    {
        abort_unless($section->project_id === $project->id, 404);
        $lines = fn($k) => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $r->input($k)))));
        $c = match ($section->type) {
            'hero' => $r->only(['headline', 'subheadline', 'cta_label']),
            'about' => $r->only(['title', 'body']),
            'services' => ['title' => $r->title, 'intro' => $r->intro, 'items' => array_map(fn($l) => array_combine(['name', 'description'], array_pad(array_map('trim', explode(':', $l, 2)), 2, '')), $lines('items'))],
            'pricing' => ['title' => $r->title, 'items' => array_map(fn($l) => array_combine(['name', 'price'], array_pad(array_map('trim', explode('|', $l, 2)), 2, '')), $lines('items'))],
            'contact' => ['title' => $section->content['title'] ?? 'Contact', 'phone' => $r->phone, 'email' => $r->email, 'address' => $r->address, 'hours' => $r->hours, 'socials' => $lines('socials')],
            'gallery' => ['title' => $section->content['title'] ?? 'Gallery', 'images' => array_values(array_diff($section->content['images'] ?? [], (array) $r->input('remove', [])))],
        };
        $section->update(['content' => array_filter($c, fn($v) => $v !== null && $v !== '' && $v !== []) + ['title' => $c['title'] ?? null], 'warnings' => []]);
        return back()->with('ok', ucfirst($section->type) . ' saved.');
    }

    public function regenerate(Request $r, Project $project, Section $section)
    {
        abort_unless($section->project_id === $project->id, 404);
        return $this->guarded($project, fn() => $this->pipe->regenerate($section, $r->input('instruction')), ucfirst($section->type) . ' regenerated.');
    }

    public function publish(Project $project)
    {
        abort_if($project->sections()->count() === 0, 422);
        $project->slug ??= Str::slug($project->business_name) . '-' . Str::lower(Str::random(5));
        $project->update(['status' => 'published', 'published_at' => now()]);
        return back()->with('ok', 'Published at ' . url('/s/' . $project->slug));
    }

    public function search(Request $r, Project $project)
    {
        $q = $r->validate(['query' => 'required|string|max:200'])['query'];
        return $this->guarded($project, fn() => $this->pipe->webSearch($project, $q), 'Web search finished. New facts, if any, are listed under "Where this came from". Regenerate to use them.');
    }

    public function preview(Project $project) { return view('site', ['p' => $project, 'preview' => true]); }

    public function site(string $slug)
    {
        $p = Project::where('slug', $slug)->where('status', 'published')->firstOrFail();
        return view('site', ['p' => $p, 'preview' => false]);
    }

    private function guarded(Project $p, \Closure $fn, ?string $ok = null)
    {
        try { $fn(); }
        catch (\Throwable $e) {
            report($e);
            return redirect()->route('projects.show', $p)->with('error', 'Something went wrong: ' . $e->getMessage() . ' (you can retry)');
        }
        if ($this->pipe->issues) {
            $err = (string) $this->pipe->issues[0];
            \Illuminate\Support\Facades\Log::warning('Pipeline issue: ' . $err);
            $hint = str_contains($err, 'limit: 0') ? ' Limit 0 means this model or feature is not available on your key: try another GEMINI_MODEL.' : '';
            return redirect()->route('projects.show', $p)->with('error', 'Some sources were skipped. Gemini said: ' . \Illuminate\Support\Str::limit($err, 280) . $hint . ' Wait a minute, then click "Re-read sources".');
        }
        return redirect()->route('projects.show', $p)->with('ok', $ok);
    }
}