<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title', 'AI Builds My Website')</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800">
<header class="border-b bg-white"><div class="max-w-4xl mx-auto px-4 py-3 font-semibold"><a href="/">✨ AI Builds My Website</a></div></header>
<main class="max-w-4xl mx-auto px-4 py-6 space-y-6">
@if(session('ok'))<div class="rounded bg-green-50 border border-green-200 text-green-800 px-4 py-2">{{ session('ok') }}</div>@endif
@if(session('error'))<div class="rounded bg-red-50 border border-red-200 text-red-800 px-4 py-2">{{ session('error') }}</div>@endif
@if($errors->any())<div class="rounded bg-red-50 border border-red-200 text-red-800 px-4 py-2">{{ $errors->first() }}</div>@endif
@yield('content')
</main></body></html>
