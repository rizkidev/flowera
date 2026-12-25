@extends('layouts.app')
@section('title', 'FlowEra — Support Agent')
@section('content')
<div class="min-h-screen px-gutter-md sm:px-gutter-lg pt-gutter-lg pb-28 lg:pb-gutter-xl bg-light-surface-container-low">
 <main class="max-w-4xl mx-auto flex flex-col gap-gutter-lg">
  @include('partials.page-header', ['title' => 'Live Chat Support — Agent', 'subtitle' => 'Anto General Manager bertugas sebagai CS saja, bukan developer: bantu user memakai FlowEra/menghubungkan Muse, jangan menawarkan pengembangan atau membahas struktur internal.'])

  <section class="p-gutter-md rounded-lg bg-light-error-container text-light-on-error-container text-body-sm">{{ $securityNotice }}</section>
  @if(session('status'))<div class="p-gutter-md rounded-lg bg-success-container text-on-success-container">{{ session('status') }}</div>@endif

  <nav class="flex gap-2 flex-wrap">
   <a class="px-4 py-2 rounded-full border border-light-outline-variant" href="{{ route('admin.support.index') }}">Semua</a>
   @foreach(['open','answered','closed'] as $s)
    <a class="px-4 py-2 rounded-full border border-light-outline-variant" href="{{ route('admin.support.index', ['status' => $s]) }}">{{ $s }}</a>
   @endforeach
  </nav>

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md">Tiket masuk</h2>
   @forelse($tickets as $t)
    <p class="py-2 border-b border-light-outline-variant/50">
     <a class="text-light-primary hover:underline" href="{{ route('admin.support.index', ['ticket' => $t->id]) }}">#{{ $t->id }} {{ $t->subject }}</a>
     — {{ $t->requesterName() }}@if($t->user_id === null) (tamu)@endif • {{ $t->status }} • {{ $t->last_message_at?->format('d M H:i') }}
    </p>
   @empty<p class="mt-3">Belum ada tiket.</p>@endforelse
   <div class="mt-4">{{ $tickets->links() }}</div>
  </section>

  @if($selected)
  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md">#{{ $selected->id }} {{ $selected->subject }}</h2>
   <p class="text-body-sm text-light-on-surface-variant">Dari {{ $selected->requesterName() }} • status {{ $selected->status }}</p>
   <div class="flex flex-col gap-3 mt-4">
    @foreach($selected->messages as $m)
     <article class="p-gutter-md rounded-lg {{ $m->sender_type === 'agent' ? 'bg-light-secondary-container' : 'bg-light-surface-container' }}">
      <strong>{{ $m->sender_name }}</strong>@if($m->sender_type === 'agent') <span class="text-body-sm">(CS)</span>@endif
      <p class="whitespace-pre-wrap mt-1">{{ $m->body }}</p>
      <p class="text-body-sm text-light-on-surface-variant mt-1">{{ $m->created_at?->format('d M Y H:i') }}</p>
     </article>
    @endforeach
   </div>
   <form method="POST" action="{{ route('admin.support.reply', $selected) }}" class="flex flex-col gap-gutter-md mt-4">
    @csrf
    <label>Balas sebagai Anto General Manager (CS)<textarea required name="body" maxlength="4000" rows="3" class="w-full mt-1 px-3 py-3 rounded-md border border-light-outline-variant"></textarea></label>
    <div class="flex gap-2 flex-wrap">
     <button class="px-6 py-3 rounded-full bg-light-primary text-light-on-primary font-semibold">Kirim balasan</button>
    </div>
   </form>
   @if($selected->status !== 'closed')
   <form method="POST" action="{{ route('admin.support.close', $selected) }}" class="mt-3">@csrf
    <button class="px-6 py-3 rounded-full border border-light-outline-variant">Tutup tiket</button>
   </form>
   @endif
  </section>
  @endif
 </main>
</div>
@endsection
