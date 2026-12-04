@php
  $s=$p->sections->keyBy('type'); $h=$s['hero']->content ?? []; $ct=$s['contact']->content ?? [];
  $hue=crc32($p->business_name)%360;
  $tel=!empty($ct['phone'])?'tel:'.preg_replace('/[^\d+]/','',explode('/',$ct['phone'])[0]):null;
  $cta=$tel ?: (!empty($ct['email'])?'mailto:'.$ct['email']:'#contact');
@endphp
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $p->business_name }}, {{ $p->city }}</title>
<meta name="description" content="{{ $h['subheadline'] ?? $p->business_name }}">
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500..800&family=Instrument+Sans:wght@400..700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}">
<style>
:root{--a:hsl({{ $hue }} 55% 28%);--a2:hsl({{ $hue }} 45% 94%);--ink:#161b1c;--mute:#586365;--line:#dfe3e2;--sun:hsl({{ ($hue+150)%360 }} 90% 60%)}
body{font-family:'Instrument Sans',system-ui,sans-serif;color:var(--ink);background:#fff;-webkit-font-smoothing:antialiased}
h1,h2,h3,.display{font-family:'Bricolage Grotesque','Instrument Sans',system-ui,sans-serif;letter-spacing:-.025em}
:focus-visible{outline:3px solid var(--a);outline-offset:3px}
.btn{display:inline-block;background:var(--a);color:#fff;font-weight:600;border-radius:.7rem;padding:.8rem 1.4rem}
.rule{border-top:1.5px solid var(--ink)}
</style></head>
<body>
@if($preview && !request('embed'))<div class="text-center text-sm py-1.5" style="background:var(--a2)">Preview. This site is not published yet.</div>@endif
<header class="sticky top-0 z-10 bg-white/95 backdrop-blur border-b border-[var(--line)]"><div class="max-w-5xl mx-auto px-5 h-14 flex items-center justify-between">
  <span class="display font-bold text-lg">{{ $p->business_name }}</span>
  <a href="{{ $cta }}" class="btn !py-1.5 !px-4 text-sm">{{ $tel ? 'Call '.$ct['phone'] : 'Contact' }}</a></div></header>

<section style="background:var(--a2)"><div class="max-w-5xl mx-auto px-5 py-16 sm:py-24 grid gap-10 {{ $ct ? 'md:grid-cols-[1.4fr_1fr]' : '' }} items-end">
  <div><p class="font-semibold" style="color:var(--a)">{{ $p->city }}</p>
    <h1 class="display font-extrabold text-4xl sm:text-6xl leading-[1.02] mt-2">{{ $h['headline'] ?? $p->business_name }}</h1>
    @if(!empty($h['subheadline']))<p class="mt-5 text-lg sm:text-xl text-[var(--mute)] max-w-xl">{{ $h['subheadline'] }}</p>@endif
    @if(!empty($h['cta_label']))<a href="{{ $cta }}" class="btn mt-8">{{ $h['cta_label'] }}</a>@endif</div>
  @if($ct)<dl class="bg-white rounded-2xl p-5 space-y-3 text-sm border border-[var(--line)]">
    @if(!empty($ct['address']))<div><dt class="font-semibold">Find us</dt><dd class="text-[var(--mute)]">{{ $ct['address'] }}</dd></div>@endif
    @if(!empty($ct['hours']))<div><dt class="font-semibold">Hours</dt><dd class="text-[var(--mute)] whitespace-pre-line">{{ $ct['hours'] }}</dd></div>@endif
    @if(!empty($ct['phone']))<div><dt class="font-semibold">Phone</dt><dd><a class="underline" href="{{ $tel }}">{{ $ct['phone'] }}</a></dd></div>@endif
  </dl>@endif
</div></section>

<main class="max-w-5xl mx-auto px-5 py-16 space-y-20">
@if(isset($s['about']))<section class="grid md:grid-cols-[1fr_1.6fr] gap-6 rule pt-6">
  <h2 class="display text-2xl font-bold">{{ $s['about']->content['title'] ?? 'About' }}</h2>
  <p class="text-lg leading-relaxed max-w-prose whitespace-pre-line">{{ $s['about']->content['body'] ?? '' }}</p></section>@endif

@if(isset($s['services']))@php($c=$s['services']->content)<section class="grid md:grid-cols-[1fr_1.6fr] gap-6 rule pt-6">
  <div><h2 class="display text-2xl font-bold">{{ $c['title'] ?? 'Services' }}</h2>@if(!empty($c['intro']))<p class="mt-2 text-[var(--mute)]">{{ $c['intro'] }}</p>@endif</div>
  <ul>@foreach($c['items'] ?? [] as $i)<li class="py-4 border-b border-[var(--line)] first:pt-0"><h3 class="font-semibold text-lg">{{ $i['name'] }}</h3>@if(!empty($i['description']))<p class="text-[var(--mute)] mt-1">{{ $i['description'] }}</p>@endif</li>@endforeach</ul></section>@endif

@if(isset($s['pricing']))@php($c=$s['pricing']->content)<section class="grid md:grid-cols-[1fr_1.6fr] gap-6 rule pt-6">
  <h2 class="display text-2xl font-bold">{{ $c['title'] ?? 'Pricing' }}</h2>
  <ul class="space-y-3">@foreach($c['items'] ?? [] as $i)<li class="flex items-baseline gap-2 text-lg"><span>{{ $i['name'] }}</span><span class="flex-1 border-b-2 border-dotted border-[var(--line)] translate-y-[-4px]"></span><span class="font-bold" style="color:var(--a)">{{ $i['price'] ?? '' }}</span></li>@endforeach</ul></section>@endif

@if(isset($s['gallery']))<section class="rule pt-6"><h2 class="display text-2xl font-bold mb-5">Gallery</h2>
  <div class="grid grid-cols-2 md:grid-cols-3 gap-3">@foreach($s['gallery']->content['images'] ?? [] as $n=>$img)<img src="{{ $img }}" alt="{{ $p->business_name }} photo {{ $n+1 }}" loading="lazy" class="w-full object-cover rounded-xl {{ $n===0 ? 'col-span-2 row-span-2 h-full min-h-[16rem]' : 'h-44' }}">@endforeach</div></section>@endif
</main>

@if($ct)<section id="contact" style="background:var(--a);color:#fff"><div class="max-w-5xl mx-auto px-5 py-16 grid md:grid-cols-2 gap-8">
  <div><h2 class="display text-3xl font-bold">Get in touch</h2>
    @if(!empty($ct['phone']))<a href="{{ $tel }}" class="display block text-3xl sm:text-4xl font-bold mt-4 underline underline-offset-4">{{ $ct['phone'] }}</a>@endif
    @if(!empty($ct['email']))<a href="mailto:{{ $ct['email'] }}" class="block mt-3 text-lg underline break-all">{{ $ct['email'] }}</a>@endif</div>
  <div class="space-y-3">
    @if(!empty($ct['address']))<p>{{ $ct['address'] }}</p>@endif
    @if(!empty($ct['hours']))<p class="whitespace-pre-line opacity-90">{{ $ct['hours'] }}</p>@endif
    @foreach($ct['socials'] ?? [] as $u)<p><a class="underline break-all" rel="noopener" target="_blank" href="{{ $u }}">{{ preg_replace('~^https?://(www\.)?~','',$u) }}</a></p>@endforeach</div>
</div></section>@endif
<footer class="text-center text-sm text-[var(--mute)] py-8">© {{ date('Y') }} {{ $p->business_name }}, {{ $p->city }}</footer>
</body></html>
