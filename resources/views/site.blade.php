@php($s=$p->sections->keyBy('type'))
@php($h=$s['hero']->content ?? [])
@php($ct=$s['contact']->content ?? [])
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $p->business_name }} · {{ $p->city }}</title>
<meta name="description" content="{{ $h['subheadline'] ?? $p->business_name }}">
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="text-slate-800 antialiased">
@if($preview)<div class="bg-amber-100 text-amber-900 text-center text-sm py-1">Preview · not published yet</div>@endif
<section class="bg-gradient-to-br from-indigo-700 to-indigo-900 text-white">
  <div class="max-w-4xl mx-auto px-6 py-24 text-center">
    <p class="uppercase tracking-widest text-indigo-200 text-sm">{{ $p->business_name }} · {{ $p->city }}</p>
    <h1 class="text-4xl sm:text-5xl font-bold mt-3">{{ $h['headline'] ?? $p->business_name }}</h1>
    @if(!empty($h['subheadline']))<p class="mt-4 text-lg text-indigo-100">{{ $h['subheadline'] }}</p>@endif
    @if(!empty($h['cta_label']))
      <a href="{{ !empty($ct['phone']) ? 'tel:'.preg_replace('/[^\d+]/','',$ct['phone']) : (!empty($ct['email']) ? 'mailto:'.$ct['email'] : '#contact') }}" class="inline-block mt-8 bg-white text-indigo-800 font-semibold rounded-full px-7 py-3">{{ $h['cta_label'] }}</a>
    @endif
  </div>
</section>
<main class="max-w-4xl mx-auto px-6 py-14 space-y-16">
@if(isset($s['about']))<section><h2 class="text-2xl font-bold">{{ $s['about']->content['title'] ?? 'About' }}</h2><p class="mt-3 text-lg leading-relaxed whitespace-pre-line">{{ $s['about']->content['body'] ?? '' }}</p></section>@endif
@if(isset($s['services']))@php($c=$s['services']->content)<section><h2 class="text-2xl font-bold">{{ $c['title'] ?? 'Services' }}</h2>
  @if(!empty($c['intro']))<p class="mt-2 text-slate-600">{{ $c['intro'] }}</p>@endif
  <div class="grid sm:grid-cols-2 gap-4 mt-5">@foreach($c['items'] ?? [] as $i)<div class="border rounded-xl p-4"><h3 class="font-semibold">{{ $i['name'] }}</h3>@if(!empty($i['description']))<p class="text-slate-600 text-sm mt-1">{{ $i['description'] }}</p>@endif</div>@endforeach</div></section>@endif
@if(isset($s['pricing']))@php($c=$s['pricing']->content)<section><h2 class="text-2xl font-bold">{{ $c['title'] ?? 'Pricing' }}</h2>
  <div class="mt-4 divide-y border rounded-xl">@foreach($c['items'] ?? [] as $i)<div class="flex justify-between px-4 py-3"><span>{{ $i['name'] }}</span><span class="font-semibold">{{ $i['price'] ?? '' }}</span></div>@endforeach</div></section>@endif
@if(isset($s['gallery']))<section><h2 class="text-2xl font-bold">Gallery</h2><div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mt-4">@foreach($s['gallery']->content['images'] ?? [] as $img)<img src="{{ $img }}" loading="lazy" class="w-full h-48 object-cover rounded-xl">@endforeach</div></section>@endif
@if($ct)<section id="contact"><h2 class="text-2xl font-bold">Contact</h2>
  <div class="mt-4 space-y-2">
    @if(!empty($ct['phone']))<p>📞 <a class="underline" href="tel:{{ preg_replace('/[^\d+]/','',$ct['phone']) }}">{{ $ct['phone'] }}</a></p>@endif
    @if(!empty($ct['email']))<p>✉️ <a class="underline" href="mailto:{{ $ct['email'] }}">{{ $ct['email'] }}</a></p>@endif
    @if(!empty($ct['address']))<p>📍 {{ $ct['address'] }}</p>@endif
    @if(!empty($ct['hours']))<p class="whitespace-pre-line">🕒 {{ $ct['hours'] }}</p>@endif
    @foreach($ct['socials'] ?? [] as $u)<p><a class="underline text-indigo-700" rel="noopener" target="_blank" href="{{ $u }}">{{ $u }}</a></p>@endforeach
  </div></section>@endif
</main>
<footer class="text-center text-sm text-slate-400 py-8">© {{ date('Y') }} {{ $p->business_name }}</footer>
</body></html>
