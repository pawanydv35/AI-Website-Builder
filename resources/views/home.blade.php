@extends('layout')
@section('content')
<div class="grid lg:grid-cols-[1fr_1.1fr] gap-10 items-start py-4">
  <div class="lg:sticky lg:top-8">
    <h1 class="text-4xl sm:text-5xl font-bold leading-[1.05]">Turn what you already have into a website.</h1>
    <p class="mt-5 text-lg text-[var(--mute)] max-w-md">Share a Google listing, social links, a price list or photos. We read them, search the web, and ask you before we guess.</p>
    <ul class="mt-8 space-y-3 max-w-md">
      @foreach([['Only facts we can quote','Every detail on your site comes from something you gave us or a source you confirm.'],['You settle the disagreements','Two phone numbers? Two businesses with your name? We ask you instead of picking.'],['Edit anything, then publish','Rewrite a section, tweak the words, and get a public link.']] as [$t,$d])
      <li class="flex gap-3"><span class="mt-1 w-5 h-5 rounded-full grid place-items-center text-xs text-white shrink-0" style="background:var(--brand)">✓</span><span><b>{{ $t }}</b><br><span class="text-[var(--mute)] text-sm">{{ $d }}</span></span></li>
      @endforeach
    </ul>
  </div>
  <form method="post" action="{{ route('projects.store') }}" enctype="multipart/form-data" class="panel p-6 sm:p-8 space-y-5" id="f">
    @csrf
    <div class="grid sm:grid-cols-2 gap-4">
      <div><label class="label" for="bn">Business name</label><input id="bn" name="business_name" required value="{{ old('business_name') }}" class="field" placeholder="Sharma Sweets"></div>
      <div><label class="label" for="ct">City</label><input id="ct" name="city" required value="{{ old('city') }}" class="field" placeholder="Delhi"></div>
    </div>
    <div><label class="label" for="g">Google Business listing <span class="font-normal text-[var(--mute)]">(optional)</span></label><input id="g" name="gbp_url" type="url" value="{{ old('gbp_url') }}" class="field" placeholder="https://maps.app.goo.gl/…"></div>
    <div><label class="label" for="l">Website and social links <span class="font-normal text-[var(--mute)]">(optional)</span></label><textarea id="l" name="links" rows="3" class="field" placeholder="One link per line">{{ old('links') }}</textarea>
      <p class="hint">Some sites, like Instagram, block readers. If that happens we'll ask you to paste the text.</p></div>
    <div><span class="label">Files <span class="font-normal text-[var(--mute)]">(optional)</span></span>
      <label for="fi" class="block border-2 border-dashed border-[var(--line)] rounded-xl p-5 text-center cursor-pointer hover:border-[var(--brand)] hover:bg-[var(--soft)]">
        <b>Choose files</b> <span class="text-[var(--mute)]">PDF, price list, photos · up to 8 MB each</span>
        <input id="fi" type="file" name="files[]" multiple accept=".pdf,.txt,.csv,.jpg,.jpeg,.png,.webp" class="sr-only"></label>
      <ul id="fl" class="mt-2 text-sm text-[var(--mute)]"></ul></div>
    <button class="btn btn-primary w-full !py-3 text-base">Build my website</button>
  </form>
</div>
<div id="busy" class="hidden fixed inset-0 z-50 bg-[var(--ink)]/80 grid place-items-center p-6" role="alert">
  <div class="panel p-8 max-w-sm text-center"><div class="spin w-10 h-10 mx-auto rounded-full border-4 border-[var(--line)] border-t-[var(--brand)]"></div>
  <h2 class="mt-4 text-xl font-bold">Reading your sources</h2>
  <p class="mt-1 text-[var(--mute)]">We're reading your links and files, searching the web and checking facts. This can take up to a minute. Keep this tab open.</p></div></div>
<script>
document.getElementById('fi').onchange=e=>{document.getElementById('fl').innerHTML=[...e.target.files].map(f=>'<li>'+f.name.replace(/[<>&]/g,'')+'</li>').join('')};
document.getElementById('f').onsubmit=()=>{document.getElementById('busy').classList.remove('hidden');document.getElementById('busy').style.display='grid'};
</script>
@endsection
