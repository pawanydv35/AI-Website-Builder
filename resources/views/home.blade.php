@extends('layout')
@section('content')
<div class="bg-white rounded-xl border p-6">
  <h1 class="text-2xl font-bold">Turn what you have into a website</h1>
  <p class="text-slate-600 mt-1">Give us any mix of the below. We read it, search the web, and ask you whenever we're unsure. We never make facts up.</p>
  <form method="post" action="{{ route('projects.store') }}" enctype="multipart/form-data" class="mt-5 space-y-4" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').innerText='Reading your sources… (up to a minute)'">
    @csrf
    <div class="grid sm:grid-cols-2 gap-4">
      <label class="block text-sm font-medium">Business name *<input name="business_name" required value="{{ old('business_name') }}" class="mt-1 w-full border rounded px-3 py-2"></label>
      <label class="block text-sm font-medium">City *<input name="city" required value="{{ old('city') }}" class="mt-1 w-full border rounded px-3 py-2"></label>
    </div>
    <label class="block text-sm font-medium">Google Business listing link<input name="gbp_url" type="url" value="{{ old('gbp_url') }}" class="mt-1 w-full border rounded px-3 py-2" placeholder="https://maps.app.goo.gl/…"></label>
    <label class="block text-sm font-medium">Website / social links (one per line)<textarea name="links" rows="3" class="mt-1 w-full border rounded px-3 py-2" placeholder="https://instagram.com/…&#10;https://facebook.com/…">{{ old('links') }}</textarea></label>
    <label class="block text-sm font-medium">Files: PDF, price list, photos (max 8MB each)<input type="file" name="files[]" multiple accept=".pdf,.txt,.csv,.jpg,.jpeg,.png,.webp" class="mt-1 block w-full text-sm"></label>
    <button class="bg-indigo-600 hover:bg-indigo-700 text-white rounded px-5 py-2 font-medium">Build my website</button>
  </form>
</div>
@endsection
