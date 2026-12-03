@extends('layout')
@section('title', $p->business_name)
@section('content')
<div class="flex flex-wrap items-center justify-between gap-3">
  <div><h1 class="text-2xl font-bold">{{ $p->business_name }} <span class="text-slate-400 font-normal">· {{ $p->city }}</span></h1>
    <span class="text-xs uppercase tracking-wide bg-slate-200 rounded px-2 py-0.5">{{ str_replace('_',' ',$p->status) }}</span>
    <span class="text-xs text-slate-500 ml-2">Bookmark this page: it's your private edit link.</span></div>
  <div class="flex gap-2">
    <form method="post" action="{{ route('projects.rerun',$p) }}">@csrf<button class="border rounded px-3 py-1.5 text-sm bg-white">Retry reading sources</button></form>
    @if($p->sections->count())<a href="{{ route('projects.preview',$p) }}" target="_blank" class="border rounded px-3 py-1.5 text-sm bg-white">Preview</a>@endif
  </div>
</div>

@if($p->status==='published')
<div class="rounded bg-indigo-50 border border-indigo-200 px-4 py-3">🌐 Live at <a class="font-semibold underline" target="_blank" href="{{ url('/s/'.$p->slug) }}">{{ url('/s/'.$p->slug) }}</a></div>
@endif

{{-- Questions: the golden rule in action --}}
@foreach($p->questions as $q)
<form method="post" action="{{ route('projects.answer',[$p,$q]) }}" class="bg-amber-50 border border-amber-300 rounded-xl p-5 space-y-3">
  @csrf
  <div class="font-semibold">🤔 {{ $q->prompt }}</div>
  @if($q->kind==='disambiguation')
    @foreach($q->options as $i=>$o)
      <label class="flex gap-2 bg-white border rounded p-3"><input type="radio" name="choice" value="{{ $i }}" required>
        <span><b>{{ $o['name'] ?? '' }}</b> — {{ $o['address'] ?? '' }}<br><span class="text-sm text-slate-600">{{ $o['summary'] ?? '' }} {{ $o['website'] ?? '' }}</span></span></label>
    @endforeach
    <label class="flex gap-2 bg-white border rounded p-3"><input type="radio" name="choice" value="none"> None of these, use only what I provided</label>
    <button class="bg-indigo-600 text-white rounded px-4 py-2">Confirm</button>
  @elseif($q->kind==='conflict')
    @foreach($q->options as $o)
      <label class="flex gap-2 bg-white border rounded p-3"><input type="radio" name="choice" value="{{ $o['id'] }}"><span><b>{{ $o['value'] }}</b> <span class="text-sm text-slate-500">from {{ \Illuminate\Support\Str::limit($o['origin'],60) }}</span></span></label>
    @endforeach
    <label class="flex gap-2 bg-white border rounded p-3 items-center"><input type="radio" name="choice" value="custom"> Something else: <input name="custom" class="border rounded px-2 py-1 flex-1"></label>
    <div class="flex gap-2"><button class="bg-indigo-600 text-white rounded px-4 py-2">Use this</button>
    <button name="choice" value="skip" formnovalidate class="border rounded px-4 py-2 bg-white">Leave it off the site</button></div>
  @else
    <textarea name="custom" rows="3" class="w-full border rounded px-3 py-2" placeholder="Type here…"></textarea>
    <div class="flex gap-2"><button name="choice" value="submit" class="bg-indigo-600 text-white rounded px-4 py-2">Save</button>
    <button name="choice" value="skip" class="border rounded px-4 py-2 bg-white">Skip</button></div>
  @endif
</form>
@endforeach

{{-- Generate --}}
@if(!$p->questions->count())
<form method="post" action="{{ route('projects.generate',$p) }}" onsubmit="this.querySelector('button').innerText='Writing your site…'">@csrf
  <button class="bg-indigo-600 text-white rounded px-5 py-2.5 font-medium">{{ $p->sections->count() ? '↻ Regenerate whole site' : '✨ Generate my website' }}</button>
  @if($p->sections->count())<span class="text-sm text-slate-500 ml-2">This replaces your manual edits.</span>@endif
</form>
@endif

{{-- Section editor --}}
@foreach($p->sections as $s)
@php($c=$s->content)
<div class="bg-white border rounded-xl p-5">
  <div class="flex items-center justify-between mb-3"><h2 class="font-semibold capitalize">{{ $s->type }}</h2></div>
  @foreach($s->warnings ?? [] as $w)<div class="text-sm bg-red-50 border border-red-200 text-red-700 rounded px-3 py-1 mb-2">⚠ {{ $w }} Please check or remove it.</div>@endforeach
  <form method="post" action="{{ route('sections.update',[$p,$s]) }}" class="space-y-2">@csrf
    @switch($s->type)
      @case('hero')
        <input name="headline" value="{{ $c['headline'] ?? '' }}" class="w-full border rounded px-3 py-2 font-semibold" placeholder="Headline">
        <input name="subheadline" value="{{ $c['subheadline'] ?? '' }}" class="w-full border rounded px-3 py-2" placeholder="Sub-headline">
        <input name="cta_label" value="{{ $c['cta_label'] ?? '' }}" class="w-full border rounded px-3 py-2" placeholder="Button text">
      @break
      @case('about')
        <input name="title" value="{{ $c['title'] ?? '' }}" class="w-full border rounded px-3 py-2">
        <textarea name="body" rows="5" class="w-full border rounded px-3 py-2">{{ $c['body'] ?? '' }}</textarea>
      @break
      @case('services')
        <input name="title" value="{{ $c['title'] ?? '' }}" class="w-full border rounded px-3 py-2">
        <input name="intro" value="{{ $c['intro'] ?? '' }}" class="w-full border rounded px-3 py-2" placeholder="Intro">
        <textarea name="items" rows="5" class="w-full border rounded px-3 py-2 font-mono text-sm" placeholder="Name: description">{{ collect($c['items'] ?? [])->map(fn($i)=>$i['name'].(($i['description']??'')!==''?': '.$i['description']:''))->implode("\n") }}</textarea>
        <p class="text-xs text-slate-500">One per line as “Name: description”.</p>
      @break
      @case('pricing')
        <input name="title" value="{{ $c['title'] ?? '' }}" class="w-full border rounded px-3 py-2">
        <textarea name="items" rows="5" class="w-full border rounded px-3 py-2 font-mono text-sm">{{ collect($c['items'] ?? [])->map(fn($i)=>$i['name'].' | '.($i['price']??''))->implode("\n") }}</textarea>
        <p class="text-xs text-slate-500">One per line as “Item | price”.</p>
      @break
      @case('contact')
        @foreach(['phone','email','address'] as $f)<input name="{{ $f }}" value="{{ $c[$f] ?? '' }}" class="w-full border rounded px-3 py-2" placeholder="{{ ucfirst($f) }}">@endforeach
        <textarea name="hours" rows="3" class="w-full border rounded px-3 py-2" placeholder="Opening hours">{{ $c['hours'] ?? '' }}</textarea>
        <textarea name="socials" rows="2" class="w-full border rounded px-3 py-2" placeholder="Social links, one per line">{{ implode("\n",$c['socials'] ?? []) }}</textarea>
      @break
      @case('gallery')
        <div class="flex flex-wrap gap-3">@foreach($c['images'] ?? [] as $img)<label class="text-xs text-center"><img src="{{ $img }}" class="h-24 rounded border"><input type="checkbox" name="remove[]" value="{{ $img }}"> remove</label>@endforeach</div>
      @break
    @endswitch
    <button class="border rounded px-3 py-1.5 text-sm bg-white hover:bg-slate-50">Save edits</button>
  </form>
  <form method="post" action="{{ route('sections.regenerate',[$p,$s]) }}" class="mt-3 flex gap-2 border-t pt-3" onsubmit="this.querySelector('button').innerText='…'">@csrf
    @if(in_array($s->type,['hero','about','services']))<input name="instruction" class="flex-1 border rounded px-3 py-1.5 text-sm" placeholder="Optional: e.g. “make it more formal”">@else<span class="flex-1 text-sm text-slate-500">Rebuilds from your confirmed facts. No AI wording involved.</span>@endif
    <button class="bg-slate-800 text-white rounded px-3 py-1.5 text-sm">↻ Regenerate</button>
  </form>
</div>
@endforeach

@if($p->sections->count())
<form method="post" action="{{ route('projects.publish',$p) }}">@csrf
  <button class="bg-green-600 hover:bg-green-700 text-white rounded px-5 py-2.5 font-medium">🚀 {{ $p->status==='published' ? 'Publish latest changes' : 'Publish to a public URL' }}</button></form>
@endif

{{-- Transparency --}}
<details class="bg-white border rounded-xl p-5"><summary class="font-semibold cursor-pointer">Sources read ({{ $p->sources->count() }})</summary>
  <ul class="mt-3 space-y-1 text-sm">@foreach($p->sources as $s)
    <li><span class="inline-block w-16 text-xs rounded px-1.5 py-0.5 text-center {{ ['ok'=>'bg-green-100','blocked'=>'bg-red-100','failed'=>'bg-red-100','pending'=>'bg-slate-100'][$s->status] }}">{{ $s->status }}</span>
    <span class="text-slate-500">{{ $s->kind }}</span> {{ \Illuminate\Support\Str::limit($s->label,80) }} @if($s->note)<span class="text-slate-500">· {{ \Illuminate\Support\Str::limit($s->note,140) }}</span>@endif</li>
  @endforeach</ul></details>
<details class="bg-white border rounded-xl p-5"><summary class="font-semibold cursor-pointer">Facts used ({{ $p->facts->where('status','active')->count() }})</summary>
  <table class="mt-3 text-sm w-full"><tbody>@foreach($p->facts as $f)
    <tr class="border-t {{ $f->status==='rejected'?'opacity-40 line-through':'' }}"><td class="py-1 pr-3 font-mono text-xs">{{ $f->field }}</td><td class="pr-3">{{ $f->value }}</td><td class="text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($f->origin,40) }} @if($f->status!=='active')· {{ $f->status }}@endif</td></tr>
  @endforeach</tbody></table></details>
@endsection
