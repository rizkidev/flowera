@extends('layouts.app')
@section('title', 'FlowEra — Muse Saya')
@section('content')
<div class="min-h-screen px-gutter-md sm:px-gutter-lg pt-gutter-lg pb-28 lg:pb-gutter-xl bg-light-surface-container-low">
 <main class="max-w-3xl mx-auto flex flex-col gap-gutter-lg">
  @include('partials.page-header', ['title' => 'Muse Saya', 'subtitle' => 'Hubungkan akun Muse milik Anda sendiri. Worker, chat, dan grup terpisah di workspace Anda.'])
  <nav class="flex flex-wrap gap-2"><a class="px-4 py-2 rounded-full bg-light-surface-container-lowest border border-light-outline-variant text-label-md" href="{{ route('panduan-muse') }}">Panduan menghubungkan Muse</a><a class="px-4 py-2 rounded-full bg-light-surface-container-lowest border border-light-outline-variant text-label-md" href="{{ route('support.index') }}">Live Chat Support</a></nav>
  @if($status)<div class="p-gutter-md rounded-lg bg-success-container text-on-success-container">{{ $status }}</div>@endif
  @if($errors->any())<div class="p-gutter-md rounded-lg bg-light-error-container text-light-on-error-container">{{ $errors->first() }}</div>@endif
  @if($newWorkerToken)
   <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border-2 border-light-primary/40 shadow-sm flex flex-col gap-gutter-md">
    <div><h2 class="font-headline text-headline-md break-words">Koneksi {{ $newWorkerName }} siap</h2><p class="text-body-sm text-light-on-surface-variant mt-1">Satu prompt di bawah sudah termasuk koneksi token, token report, heartbeat, dan listener. API key tidak ada di dalam prompt.</p></div>
    <ol class="flex flex-col gap-gutter-md list-none">
     <li class="rounded-xl bg-light-surface-container p-gutter-md"><p class="font-semibold">1. Salin API key ke kartu aman Muse</p><p class="text-body-sm mt-1">Key hanya tampil sekali. Masukkan hanya lewat secure credential card Muse, jangan kirim lewat chat.</p><input id="my-muse-api-key" readonly value="{{ $newWorkerToken }}" onclick="this.select()" class="w-full mt-3 px-3 py-3 rounded-md border border-light-outline-variant bg-white font-mono text-sm break-all"><button type="button" data-copy-target="my-muse-api-key" class="mt-3 px-5 py-2.5 rounded-full bg-light-primary text-light-on-primary text-label-md">Salin API Key</button></li>
     @if($pairingPrompt)<li class="rounded-xl bg-light-surface-container p-gutter-md"><p class="font-semibold">2. Salin prompt koneksi</p><textarea id="my-muse-prompt" readonly rows="14" onclick="this.select()" class="w-full mt-3 px-3 py-3 rounded-md border border-light-outline-variant bg-white font-mono text-xs">{{ $pairingPrompt }}</textarea><button type="button" data-copy-target="my-muse-prompt" class="mt-3 px-5 py-2.5 rounded-full bg-light-primary text-light-on-primary text-label-md">Salin Prompt</button></li>@endif
     <li class="rounded-xl bg-light-surface-container p-gutter-md"><p class="font-semibold">3. Tempel prompt ke Muse Anda</p><p class="text-body-sm mt-1">Kirim prompt ke akun Muse milik Anda, lalu isi API key saat kartu aman muncul.</p></li>
     <li class="rounded-xl bg-light-surface-container p-gutter-md"><p class="font-semibold">4. Tes chat</p><p class="text-body-sm mt-1">Kembali ke FlowEra dan kirim pesan tes di chat pribadi Muse ini.</p><a href="{{ route('chat.index') }}" class="inline-flex mt-3 px-5 py-2.5 rounded-full border border-light-outline-variant text-label-md">Buka Chat</a></li>
    </ol>
   </section>
   <script>document.querySelectorAll('[data-copy-target]').forEach(function(b){b.addEventListener('click',function(){var el=document.getElementById(b.dataset.copyTarget);if(!el)return;el.select();var done=function(){var t=b.textContent;b.textContent='Tersalin';setTimeout(function(){b.textContent=t;},1600);};if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(el.value).then(done).catch(function(){document.execCommand('copy');done();});}else{document.execCommand('copy');done();}});});</script>
  @endif
  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md">Buat Muse baru</h2>
   <form method="POST" action="{{ route('my-muse.store') }}" class="flex flex-col gap-gutter-md mt-4">
    @csrf
    <label>Nama Muse<input required name="name" maxlength="120" class="w-full mt-1 px-3 py-3 rounded-md border border-light-outline-variant" placeholder="Contoh: Asisten Saya"></label>
    <label>Role<input required name="role" maxlength="120" class="w-full mt-1 px-3 py-3 rounded-md border border-light-outline-variant" placeholder="Contoh: Asisten Pribadi"></label>
    <label>Label akun<input name="account_label" maxlength="120" class="w-full mt-1 px-3 py-3 rounded-md border border-light-outline-variant" placeholder="akun saya"></label>
    <label>Tugas<textarea name="task_description" maxlength="500" rows="3" class="w-full mt-1 px-3 py-3 rounded-md border border-light-outline-variant"></textarea></label>
    @if($groups->isNotEmpty())
     <fieldset><legend class="font-bold">Tambahkan ke grup saya</legend>
      @foreach($groups as $group)<label class="block mt-2"><input type="checkbox" name="group_ids[]" value="{{ $group->id }}"> {{ $group->name }}</label>@endforeach
     </fieldset>
    @endif
    <button class="px-6 py-3 rounded-full bg-light-primary text-light-on-primary font-semibold self-start">Generate Prompt &amp; API Key</button>
   </form>
  </section>
  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md">Muse di workspace saya</h2>
   @forelse($workers as $worker)
    <article class="py-4 border-b border-light-outline-variant/50">
     <strong>{{ $worker->name }}</strong> — {{ $worker->role }} • {{ $worker->status }} • {{ $worker->is_online ? 'online' : 'offline' }}
     <div class="flex gap-2 mt-3 flex-wrap">
      <form method="POST" action="{{ route('my-muse.regenerate', $worker) }}">@csrf<button class="px-4 py-2 rounded-full border">API key baru</button></form>
      @if($worker->status === 'approved')
       <form method="POST" action="{{ route('my-muse.disable', $worker) }}">@csrf<button class="px-4 py-2 rounded-full border">Nonaktifkan</button></form>
      @else
       <form method="POST" action="{{ route('my-muse.enable', $worker) }}">@csrf<button class="px-4 py-2 rounded-full border">Aktifkan</button></form>
      @endif
     </div>
    </article>
   @empty<p class="mt-3">Belum ada Muse. Buat yang pertama di atas.</p>@endforelse
  </section>
 </main>
</div>
@endsection
