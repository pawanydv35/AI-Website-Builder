@extends('layout')
@section('title', $p->business_name)
@section('content')
@php
  $open=$p->questions->count(); $has=$p->sections->count();
  $steps=[['Read sources',true],['Confirm details',$open===0],['Edit your site',$has>0],['Publish',$p->status==='published']];
  $cur=collect($steps)->search(fn($s)=>!$s[1]); $cur=$cur===false?4:$cur;
  $liveUrl=$p->slug?url('/s/'.$p->slug):null;
  $short=fn($s)=>match($s->type){'hero'=>$s->content['headline']??'','about'=>$s->content['title']??'','services'=>count($s->content['items']??[]).' services','pricing'=>count($s->content['items']??[]).' items','contact'=>$s->content['phone']??($s->content['email']??''),'gallery'=>count($s->content['images']??[]).' photos',default=>''};
@endphp

<div class="flex flex-wrap items-end justify-between gap-4">
  <div><h1 class="text-3xl font-bold">{{ $p->business_name }}</h1><p class="text-[var(--mute)]">{{ $p->city }}</p></div>
  <div class="flex flex-wrap gap-2 items-center">
    <form method="post" action="{{ route('projects.rerun',$p) }}">@csrf<button class="btn btn-sm">Re-read sources</button></form>
    @if($has)<form method="post" action="{{ route('projects.publish',$p) }}">@csrf<button class="btn btn-primary">{{ $liveUrl ? 'Publish changes' : 'Publish website' }}</button></form>@endif
  </div>
</div>

<ol class="mt-6 grid grid-cols-2 sm:grid-cols-4 gap-2" aria-label="Progress">
  @foreach($steps as $i=>[$name,$done])
  <li class="rounded-lg px-3 py-2 text-sm border-[1.5px] {{ $done ? 'bg-[var(--soft)] border-transparent' : ($i===$cur ? 'bg-white border-[var(--brand)] font-semibold' : 'bg-white border-[var(--line)] text-[var(--mute)]') }}" @if($i===$cur) aria-current="step" @endif>
    <span class="inline-grid place-items-center w-5 h-5 rounded-full text-xs mr-1 {{ $done ? 'bg-[var(--brand)] text-white' : 'bg-[var(--line)]' }}">{{ $done ? '✓' : $i+1 }}</span>{{ $name }}</li>
  @endforeach
</ol>

@if($liveUrl)
<div class="mt-5 panel p-4 flex flex-wrap items-center gap-3 border-[var(--brand)]">
  <span class="font-semibold">Live</span><a href="{{ $liveUrl }}" target="_blank" rel="noopener" class="underline break-all">{{ $liveUrl }}</a>
  <button type="button" class="btn btn-sm ml-auto" onclick="navigator.clipboard.writeText('{{ $liveUrl }}');this.innerText='Copied'">Copy link</button></div>
@endif

<div class="mt-8 grid gap-8 {{ $has ? 'lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]' : 'max-w-3xl' }}">
<div class="space-y-6 min-w-0">

@if($open)
<section aria-labelledby="qh"><h2 id="qh" class="text-xl font-bold">{{ $open }} {{ $open===1?'thing needs':'things need' }} your answer</h2>
<p class="text-[var(--mute)] text-sm">We won't guess. Answer these and we'll continue.</p></section>
@endif
@foreach($p->questions as $q)
<form method="post" action="{{ route('projects.answer',[$p,$q]) }}" class="panel p-5 space-y-3 border-l-[6px] !border-l-[var(--sun)]">
  @csrf
  <h3 class="font-bold text-lg">{{ $q->prompt }}</h3>
  @if($q->kind==='disambiguation')
    @foreach($q->options as $i=>$o)
    <label class="block cursor-pointer"><input type="radio" name="choice" value="{{ $i }}" required class="peer sr-only">
      <span class="block rounded-lg border-[1.5px] border-[var(--line)] p-3 peer-checked:border-[var(--brand)] peer-checked:bg-[var(--soft)] peer-focus-visible:ring-2 peer-focus-visible:ring-[var(--sun)]"><b>{{ $o['name'] ?? '' }}</b>, {{ $o['address'] ?? '' }}<br><span class="text-sm text-[var(--mute)]">{{ $o['summary'] ?? '' }} {{ $o['website'] ?? '' }}</span></span></label>
    @endforeach
    <label class="block cursor-pointer"><input type="radio" name="choice" value="none" class="peer sr-only"><span class="block rounded-lg border-[1.5px] border-[var(--line)] p-3 peer-checked:border-[var(--brand)] peer-checked:bg-[var(--soft)]">None of these. Use only what I provided.</span></label>
    <button class="btn btn-primary">Confirm</button>
  @elseif($q->kind==='conflict')
    @foreach($q->options as $o)
    <label class="block cursor-pointer"><input type="radio" name="choice" value="{{ $o['id'] }}" class="peer sr-only">
      <span class="block rounded-lg border-[1.5px] border-[var(--line)] p-3 peer-checked:border-[var(--brand)] peer-checked:bg-[var(--soft)]"><b>{{ $o['value'] }}</b><br><span class="text-sm text-[var(--mute)]">from {{ \Illuminate\Support\Str::limit($o['origin'],70) }}</span></span></label>
    @endforeach
    @if(in_array($q->field,['phone','email']))<label class="block cursor-pointer"><input type="radio" name="choice" value="all" class="peer sr-only"><span class="block rounded-lg border-[1.5px] border-[var(--line)] p-3 peer-checked:border-[var(--brand)] peer-checked:bg-[var(--soft)]">Both are right. Show both.</span></label>@endif
    <label class="flex items-center gap-2 rounded-lg border-[1.5px] border-[var(--line)] p-3"><input type="radio" name="choice" value="custom"> Something else <input name="custom" class="field !py-1 flex-1" aria-label="Another value"></label>
    <div class="flex flex-wrap gap-2"><button class="btn btn-primary">Use this</button><button name="choice" value="skip" formnovalidate class="btn">Leave it off the site</button></div>
  @else
    <textarea name="custom" rows="3" class="field" placeholder="Type it here" aria-label="Your answer"></textarea>
    <div class="flex gap-2"><button name="choice" value="submit" class="btn btn-primary">Save answer</button><button name="choice" value="skip" class="btn">Skip</button></div>
  @endif
</form>
@endforeach

@if(!$open)
<form method="post" action="{{ route('projects.generate',$p) }}" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').innerText='Writing your site…'" class="{{ $has ? '' : 'panel p-6' }}">@csrf
  @unless($has)<h2 class="text-xl font-bold">Everything is confirmed.</h2><p class="text-[var(--mute)] mb-4">We'll write your website using only the facts below.</p>@endunless
  <button class="btn {{ $has ? '' : 'btn-primary !py-3' }}">{{ $has ? 'Regenerate whole site' : 'Write my website' }}</button>
  @if($has)<span class="hint ml-2">Replaces manual edits.</span>@endif
</form>
@endif

@foreach($p->sections as $s)
<details class="panel group" @if(count($s->warnings ?? [])) open @endif>
  <summary class="flex items-center gap-3 p-4 cursor-pointer list-none">
    <span class="display font-bold capitalize">{{ $s->type }}</span>
    <span class="text-sm text-[var(--mute)] truncate flex-1">{{ \Illuminate\Support\Str::limit($short($s),60) }}</span>
    @if(count($s->warnings ?? []))<span class="text-xs font-semibold rounded-full px-2 py-0.5 bg-[var(--sun)]">Check facts</span>@endif
    <span class="text-[var(--mute)] group-open:rotate-180 transition-transform">▾</span></summary>
  <div class="px-4 pb-4 space-y-3 border-t border-[var(--line)] pt-4">
  @foreach($s->warnings ?? [] as $w)<div class="text-sm rounded-lg bg-amber-50 border border-amber-300 px-3 py-2">{{ $w }} Check it against your sources, or remove it.</div>@endforeach
  @php($c=$s->content)
  <form method="post" action="{{ route('sections.update',[$p,$s]) }}" class="space-y-3">@csrf
    @switch($s->type)
      @case('hero')
        <div><label class="label">Headline</label><input name="headline" value="{{ $c['headline'] ?? '' }}" class="field"></div>
        <div><label class="label">Sub-headline</label><input name="subheadline" value="{{ $c['subheadline'] ?? '' }}" class="field"></div>
        <div><label class="label">Button text</label><input name="cta_label" value="{{ $c['cta_label'] ?? '' }}" class="field"></div>
      @break
      @case('about')
        <div><label class="label">Title</label><input name="title" value="{{ $c['title'] ?? '' }}" class="field"></div>
        <div><label class="label">Text</label><textarea name="body" rows="5" class="field">{{ $c['body'] ?? '' }}</textarea></div>
      @break
      @case('services')
        <div><label class="label">Title</label><input name="title" value="{{ $c['title'] ?? '' }}" class="field"></div>
        <div><label class="label">Intro</label><input name="intro" value="{{ $c['intro'] ?? '' }}" class="field"></div>
        <div><label class="label">Services</label><textarea name="items" rows="5" class="field">{{ collect($c['items'] ?? [])->map(fn($i)=>$i['name'].(($i['description']??'')!==''?': '.$i['description']:''))->implode("\n") }}</textarea><p class="hint">One per line: Name: description</p></div>
      @break
      @case('pricing')
        <div><label class="label">Title</label><input name="title" value="{{ $c['title'] ?? '' }}" class="field"></div>
        <div><label class="label">Prices</label><textarea name="items" rows="5" class="field">{{ collect($c['items'] ?? [])->map(fn($i)=>$i['name'].' | '.($i['price']??''))->implode("\n") }}</textarea><p class="hint">One per line: Item | price</p></div>
      @break
      @case('contact')
        @foreach(['phone','email','address'] as $f)<div><label class="label capitalize">{{ $f }}</label><input name="{{ $f }}" value="{{ $c[$f] ?? '' }}" class="field"></div>@endforeach
        <div><label class="label">Opening hours</label><textarea name="hours" rows="3" class="field">{{ $c['hours'] ?? '' }}</textarea></div>
        <div><label class="label">Social links</label><textarea name="socials" rows="2" class="field">{{ implode("\n",$c['socials'] ?? []) }}</textarea><p class="hint">One link per line</p></div>
      @break
      @case('gallery')
        <div class="flex flex-wrap gap-3">@foreach($c['images'] ?? [] as $img)<label class="text-xs text-center"><img src="{{ $img }}" alt="" class="h-24 w-24 object-cover rounded-lg border"><input type="checkbox" name="remove[]" value="{{ $img }}"> Remove</label>@endforeach</div>
      @break
    @endswitch
    <button class="btn btn-primary btn-sm">Save changes</button>
  </form>
  <form method="post" action="{{ route('sections.regenerate',[$p,$s]) }}" class="flex flex-wrap gap-2 border-t border-[var(--line)] pt-3" onsubmit="this.querySelector('button').innerText='Rewriting…'">@csrf
    @if(in_array($s->type,['hero','about','services']))<input name="instruction" class="field flex-1 min-w-[12rem] !py-1.5 text-sm" placeholder="Optional: make it more formal" aria-label="Rewrite instruction">@else<span class="flex-1 text-sm text-[var(--mute)] self-center">Rebuilds from your confirmed facts. No AI wording.</span>@endif
    <button class="btn btn-sm">Regenerate section</button>
  </form></div>
</details>
@endforeach

@php($searches=$p->sources->where('kind','search')->reverse())
<section class="panel p-5 space-y-3 border-l-[6px] !border-l-[var(--brand)]" aria-labelledby="wsh">
  <h2 id="wsh" class="display text-xl font-bold">Web search</h2>
  <p class="text-sm text-[var(--mute)]">Look the business up on the open web. A finding is kept only if it contains a quotable fact, and disagreements are put to you.</p>
  <form method="post" action="{{ route('projects.search',$p) }}" class="flex flex-wrap gap-2" onsubmit="this.querySelector('button').innerText='Searching…'">@csrf
    <input id="wq" name="query" required maxlength="200" class="field flex-1 min-w-[14rem]" placeholder="What should we look for?" aria-label="Search query">
    <button class="btn btn-primary">Search the web</button></form>
  <div class="flex flex-wrap gap-2">@foreach(['Opening hours','Menu and prices','Services offered','Phone and address','Social media pages'] as $t)<button type="button" class="text-xs font-semibold border rounded-full px-2.5 py-1 bg-white hover:bg-slate-100" onclick="wq.value=this.innerText;wq.focus()">{{ $t }}</button>@endforeach</div>
  @foreach($searches as $s)
  <div class="rounded-lg border border-[var(--line)] p-3 text-sm">
    <div class="flex justify-between gap-3"><b class="break-words">{{ \Illuminate\Support\Str::limit(preg_replace('/^Web search: /','',$s->label),90) }}</b>
      <span class="shrink-0 text-xs rounded-full px-2 py-0.5 bg-[var(--soft)]">{{ $p->facts->where('source_id',$s->id)->count() }} facts</span></div>
    @php($lines=collect(explode("\n",(string)$s->note)))
    <div class="text-[var(--mute)] text-xs mt-1">{{ $lines->first() }}</div>
    <div class="flex flex-wrap gap-1.5 mt-2">@foreach($lines->skip(1)->map(fn($l)=>explode('|',$l,2))->filter(fn($x)=>count($x)===2) as [$t,$u])<a class="text-xs border rounded-full px-2 py-0.5 hover:bg-slate-100" href="{{ $u }}" target="_blank" rel="noopener noreferrer">{{ \Illuminate\Support\Str::limit($t,28) }} ↗</a>@endforeach</div>
  </div>
  @endforeach
</section>

<details class="panel"><summary class="p-4 cursor-pointer font-bold display">Where this came from <span class="font-normal text-[var(--mute)] text-sm">{{ $p->sources->count() }} sources, {{ $p->facts->where('status','active')->count() }} facts</span></summary>
  <div class="px-4 pb-4 border-t border-[var(--line)] pt-3 space-y-4 text-sm">
  <ul class="space-y-1">@foreach($p->sources as $s)<li class="flex gap-2"><span class="shrink-0 rounded px-1.5 text-xs leading-5 {{ $s->status==='ok'?'bg-green-100 text-green-900':($s->status==='pending'?'bg-slate-100':'bg-red-100 text-red-900') }}">{{ $s->status==='ok'?'Read':ucfirst($s->status) }}</span><span class="break-all">{{ \Illuminate\Support\Str::limit($s->label,80) }} @if($s->note)<span class="text-[var(--mute)]">{{ \Illuminate\Support\Str::limit($s->note,140) }}</span>@endif</span></li>@endforeach</ul>
  <table class="w-full"><tbody>@foreach($p->facts as $f)<tr class="border-t border-[var(--line)] {{ $f->status==='rejected'?'opacity-40 line-through':'' }}"><td class="py-1 pr-3 text-[var(--mute)] capitalize w-24">{{ $f->field }}</td><td class="pr-3">{{ $f->value }}</td><td class="text-xs text-[var(--mute)]">{{ \Illuminate\Support\Str::limit($f->origin,36) }}{{ $f->status!=='active' ? ' · '.$f->status : '' }}</td></tr>@endforeach</tbody></table></div></details>
</div>

@if($has)
<aside class="lg:sticky lg:top-4 self-start min-w-0" aria-label="Live preview">
  <div class="rounded-xl overflow-hidden border-[1.5px] border-[var(--ink)] bg-white shadow-[6px_6px_0_var(--sun)]">
    <div class="flex items-center gap-2 px-3 py-2 border-b border-[var(--line)] bg-[var(--soft)] text-xs">
      <span class="w-2.5 h-2.5 rounded-full bg-[var(--ink)]/25"></span><span class="w-2.5 h-2.5 rounded-full bg-[var(--ink)]/25"></span><span class="w-2.5 h-2.5 rounded-full bg-[var(--ink)]/25"></span>
      <span class="flex-1 truncate rounded bg-white px-2 py-1">{{ $liveUrl ? preg_replace('~^https?://~','',$liveUrl) : 'Preview, not published yet' }}</span>
      <button type="button" class="btn btn-sm !py-0.5" onclick="pv.style.width='100%'">Desktop</button>
      <button type="button" class="btn btn-sm !py-0.5" onclick="pv.style.width='390px'">Phone</button></div>
    <div class="bg-[var(--line)]"><iframe id="pv" loading="lazy" title="Website preview" src="{{ route('projects.preview',$p) }}?embed=1&t={{ time() }}" class="block mx-auto bg-white" style="width:100%;height:72vh;border:0"></iframe></div>
  </div>
</aside>
@endif
</div>
@endsection
