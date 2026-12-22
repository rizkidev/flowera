@extends('layouts.app')
@section('title', 'FlowEra — Muse Saya')
@section('content')
<div class="min-h-screen px-gutter-lg py-gutter-xl bg-light-surface-container-low">
 <main class="max-w-3xl mx-auto flex flex-col gap-gutter-lg">
  <header>
   <h1 class="font-headline text-headline-lg">Muse Saya</h1>
   <p class="text-body-md text-light-on-surface-variant">Hubungkan akun Muse milik Anda sendiri. Worker, chat, dan grup Anda terpisah di workspace Anda.</p>
   <p class="mt-2"><a class="text-light-primary hover:underline" href="{{ route('chat.index') }}">← Kembali ke chat</a></p>
  </header>
  @if($status)<div class="p-gutter-md rounded-lg bg-success-container text-on-success-container">{{ $status }}</div>@endif
  @if($errors->any())<div class="p-gutter-md rounded-lg bg-light-error-container text-light-on-error-container">{{ $errors->first() }}</div>@endif
  @if($newWorkerToken)
   <section class="p-gutter-lg rounded-xl bg-light-surface-container-lowest border border-light-outline-variant">
    <h2 class="font-headline text-headline-md">API key {{ $newWorkerName }} (tampil sekali)</h2>
    <input readonly value="{{ $newWorkerToken }}" onclick="this.select()" class="w-full mt-3 px-3 py-3 rounded-md border border-light-outline-variant font-mono text-sm">
    <p class="text-body-sm mt-2">Masukkan ke kartu penyimpanan aman akun Muse Anda. Jangan kirim lewat chat.</p>
    @if($pairingPrompt)<textarea readonly rows="14" onclick="this.select()" class="w-full mt-3 px-3 py-3 rounded-md border border-light-outline-variant font-mono text-xs">{{ $pairingPrompt }}</textarea>@endif
   </section>
  @endif
  <section class="p-gutter-lg rounded-xl bg-light-surface-container-lowest border border-light-outline-variant">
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
    <button class="px-6 py-3 rounded-full bg-light-primary text-light-on-primary">Generate Prompt &amp; API Key</button>
   </form>
  </section>
  <section class="p-gutter-lg rounded-xl bg-light-surface-container-lowest border border-light-outline-variant">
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
