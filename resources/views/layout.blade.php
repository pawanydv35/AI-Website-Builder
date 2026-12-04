<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title', 'AI Builds My Website')</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500..800&family=Instrument+Sans:wght@400..700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}">
<style>
:root{--ink:#14262b;--mute:#5d6e72;--line:#d6dedd;--bg:#f3f6f5;--brand:#0f4c5c;--brand-d:#0a3844;--sun:#f2a900;--soft:#e4eeee}
body{font-family:'Instrument Sans',system-ui,sans-serif;background:var(--bg);color:var(--ink);-webkit-font-smoothing:antialiased}
h1,h2,h3,.display{font-family:'Bricolage Grotesque','Instrument Sans',system-ui,sans-serif;letter-spacing:-.02em}
:focus-visible{outline:3px solid var(--sun);outline-offset:2px}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;border-radius:.6rem;padding:.6rem 1.1rem;font-weight:600;font-size:.95rem;border:1.5px solid var(--ink);background:#fff;color:var(--ink);cursor:pointer;transition:background .15s}
.btn:hover{background:var(--soft)}
.btn-primary{background:var(--brand);border-color:var(--brand);color:#fff}.btn-primary:hover{background:var(--brand-d)}
.btn-sm{padding:.35rem .75rem;font-size:.85rem}
.field{width:100%;border:1.5px solid var(--line);border-radius:.6rem;padding:.6rem .8rem;background:#fff;font-size:.95rem}
.field:focus{border-color:var(--brand);outline:none;box-shadow:0 0 0 3px #f2a90055}
.label{display:block;font-weight:600;font-size:.9rem;margin-bottom:.3rem}.hint{color:var(--mute);font-size:.82rem;margin-top:.25rem}
.panel{background:#fff;border:1.5px solid var(--line);border-radius:1rem}
@media (prefers-reduced-motion:no-preference){.spin{animation:s 1s linear infinite}@keyframes s{to{transform:rotate(360deg)}}}
</style></head>
<body>
<header class="border-b border-[var(--line)] bg-white"><div class="max-w-6xl mx-auto px-5 h-14 flex items-center justify-between">
  <a href="/" class="display font-bold text-lg flex items-center gap-2"><span class="inline-block w-5 h-5 rounded-md" style="background:var(--brand);box-shadow:5px 5px 0 var(--sun)"></span>&nbsp;AI Builds My Website</a>
  <a href="/" class="btn btn-sm">New website</a></div></header>
<main class="max-w-6xl mx-auto px-5 py-8">
@if(session('ok'))<div role="status" class="mb-5 rounded-lg border-l-4 border-green-600 bg-green-50 px-4 py-3 text-green-900">{{ session('ok') }}</div>@endif
@if(session('error'))<div role="alert" class="mb-5 rounded-lg border-l-4 border-red-600 bg-red-50 px-4 py-3 text-red-900">{{ session('error') }}</div>@endif
@if($errors->any())<div role="alert" class="mb-5 rounded-lg border-l-4 border-red-600 bg-red-50 px-4 py-3 text-red-900">{{ $errors->first() }}</div>@endif
@yield('content')
</main></body></html>
