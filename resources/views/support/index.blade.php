@extends('layouts.app')
@section('title', 'FlowEra — Live Chat Support')
@section('content')
<div class="min-h-screen px-gutter-md sm:px-gutter-lg pt-gutter-lg pb-28 lg:pb-gutter-xl bg-light-surface-container-low">
 <main class="max-w-3xl mx-auto flex flex-col gap-gutter-lg">
  @include('partials.page-header', ['title' => 'Live Chat Support', 'subtitle' => 'Agent Anda: ' . $agentName . ' (CS). Anto membantu pemakaian FlowEra dan menghubungkan Muse Anda.', 'backUrl' => auth()->check() ? route('chat.index') : route('login'), 'backLabel' => auth()->check() ? 'Kembali ke Chat' : 'Masuk'])
  <nav class="flex flex-wrap gap-2"><a class="px-4 py-2 rounded-full bg-light-surface-container-lowest border border-light-outline-variant text-label-md" href="{{ route('panduan-muse') }}">Panduan menghubungkan Muse</a></nav>

  <section class="p-gutter-md rounded-lg bg-light-surface-container border border-light-outline-variant text-body-sm">{{ $securityNotice }}</section>
  @if(session('status'))<div class="p-gutter-md rounded-lg bg-success-container text-on-success-container">{{ session('status') }}</div>@endif
  @if($errors->any())<div class="p-gutter-md rounded-lg bg-light-error-container text-light-on-error-container">{{ $errors->first() }}</div>@endif

  @if($tickets->isNotEmpty())
  <nav class="flex gap-2 flex-wrap">
   @foreach($tickets as $t)
    <a href="{{ route('support.index', ['ticket' => $t->id]) }}" class="px-4 py-2 rounded-full border {{ $selected && $selected->id === $t->id ? 'bg-light-primary text-light-on-primary' : 'border-light-outline-variant' }}">
     #{{ $t->id }} {{ $t->subject }} ({{ $t->status }})</a>
   @endforeach
  </nav>
  @endif

  @if($selected)
  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md">#{{ $selected->id }} {{ $selected->subject }}</h2>
   <p class="text-body-sm text-light-on-surface-variant">Status: <span id="support-status">{{ $selected->status }}</span> • Agent: {{ $agentName }} (CS)</p>
   <div id="support-messages" class="flex flex-col gap-3 mt-4">
    @foreach($selected->messages as $m)
     <article data-message-id="{{ $m->id }}" class="p-gutter-md rounded-lg {{ $m->sender_type === 'agent' ? 'bg-light-secondary-container' : 'bg-light-surface-container' }}">
      <strong>{{ $m->sender_name }}</strong>@if($m->sender_type === 'agent') <span class="text-body-sm">(CS)</span>@endif
      <p class="whitespace-pre-wrap mt-1">{{ $m->body }}</p>
      <p class="text-body-sm text-light-on-surface-variant mt-1">{{ $m->created_at?->format('d M Y H:i') }}</p>
     </article>
    @endforeach
   </div>
   @if($selected->status !== 'closed')
   <form method="POST" action="{{ route('support.reply', $selected) }}" class="flex flex-col gap-gutter-md mt-4">
    @csrf
    <label>Balas<textarea required name="body" maxlength="4000" rows="3" class="w-full mt-1 px-3 py-3 rounded-md border border-light-outline-variant" placeholder="Tulis pesan untuk CS..."></textarea></label>
    <button class="px-6 py-3 rounded-full bg-light-primary text-light-on-primary font-semibold self-start">Kirim</button>
   </form>
   @else
   <p class="mt-4 text-body-md">Tiket ini sudah ditutup. Buat tiket baru di bawah bila masih perlu bantuan.</p>
   @endif
  </section>
  <script>
   (function () {
     var box = document.getElementById('support-messages');
     if (!box) return;
     function lastId() { var n = box.querySelectorAll('[data-message-id]'); return n.length ? n[n.length-1].dataset.messageId : 0; }
     setInterval(function () {
       fetch('{{ route('support.poll', $selected) }}?after_id=' + lastId(), {headers: {'Accept': 'application/json'}})
         .then(function (r) { return r.ok ? r.json() : null; })
         .then(function (data) {
           if (!data) return;
           var st = document.getElementById('support-status'); if (st) st.textContent = data.status;
           (data.messages || []).forEach(function (m) {
             var el = document.createElement('article');
             el.dataset.messageId = m.id;
             el.className = 'p-gutter-md rounded-lg ' + (m.sender_type === 'agent' ? 'bg-light-secondary-container' : 'bg-light-surface-container');
             var name = document.createElement('strong'); name.textContent = m.sender_name + (m.sender_type === 'agent' ? ' (CS)' : '');
             var body = document.createElement('p'); body.className = 'whitespace-pre-wrap mt-1'; body.textContent = m.body;
             el.appendChild(name); el.appendChild(body); box.appendChild(el);
           });
         }).catch(function () {});
     }, 4000);
   })();
  </script>
  @endif

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md">Buat tiket baru</h2>
   <form method="POST" action="{{ route('support.store') }}" class="flex flex-col gap-gutter-md mt-4">
    @csrf
    @guest
     <label>Nama<input required name="guest_name" maxlength="120" class="w-full mt-1 px-3 py-3 rounded-md border border-light-outline-variant"></label>
     <label>Email<input required type="email" name="guest_email" maxlength="150" class="w-full mt-1 px-3 py-3 rounded-md border border-light-outline-variant"></label>
    @endguest
    <label>Subjek<input required name="subject" maxlength="160" class="w-full mt-1 px-3 py-3 rounded-md border border-light-outline-variant" placeholder="Contoh: Muse saya tidak membalas"></label>
    <label>Pesan<textarea required name="body" maxlength="4000" rows="4" class="w-full mt-1 px-3 py-3 rounded-md border border-light-outline-variant" placeholder="Jelaskan kendala Anda. Jangan kirim kata sandi atau API key."></textarea></label>
    <button class="px-6 py-3 rounded-full bg-light-primary text-light-on-primary font-semibold self-start">Kirim ke CS</button>
   </form>
  </section>
 </main>
</div>
@endsection
