@extends('layouts.app')
@section('title', 'FlowEra — Atur Ulang Kata Sandi')
@section('inline-errors', '1')
@section('body-class', 'bg-light-surface-container-low text-light-on-surface font-body antialiased')

@section('content')
<div class="min-h-screen w-full flex flex-col items-center justify-center px-gutter-lg py-gutter-xl">
  <main class="w-full max-w-md bg-light-surface-container-lowest rounded-xl border border-light-outline-variant/60 shadow-lg p-gutter-xl flex flex-col gap-gutter-xl">
    <header class="flex flex-col items-center text-center gap-gutter-sm">
      <div class="w-12 h-12 rounded-xl bg-light-secondary-container text-light-primary flex items-center justify-center shadow-sm">
        <span class="material-symbols-outlined text-[26px]">lock_reset</span>
      </div>
      <h1 class="font-headline text-headline-lg text-light-on-surface">Atur Ulang Kata Sandi</h1>
      <p class="text-body-md text-light-on-surface-variant text-pretty">Kami akan mengirimkan tautan pemulihan kata sandi ke email kantor Anda.</p>
    </header>

    <div class="p-gutter-md rounded-lg bg-info-container text-on-info-container flex items-start gap-gutter-sm">
      <span class="material-symbols-outlined text-[20px] shrink-0">info</span>
      <p class="text-body-sm">Tautan reset kata sandi hanya berlaku selama 15 menit demi keamanan akun perusahaan.</p>
    </div>

    @if(session('status'))
      <div class="p-gutter-md rounded-lg bg-success-container text-on-success-container text-body-sm flex flex-col gap-2">
        <p>{{ session('status') }}</p>
        @if(session('reset_url'))
          <a href="{{ session('reset_url') }}" class="font-semibold underline break-all">Klik tautan reset kata sandi (Mode Lokal)</a>
        @endif
      </div>
    @endif

    @if($errors->any())
      <div class="p-gutter-md rounded-lg bg-light-error-container text-light-on-error-container text-body-sm">
        {{ $errors->first() }}
      </div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-gutter-lg">
      @csrf
      <label class="flex flex-col gap-gutter-xs">
        <span class="font-body text-label-md text-light-on-surface">Email kantor terdaftar</span>
        <div class="relative flex items-center">
          <span aria-hidden="true" class="material-symbols-outlined text-[20px] text-light-on-surface-variant absolute left-gutter-md pointer-events-none">mail</span>
          <input type="email" name="email" value="{{ old('email') }}" required placeholder="nama@flowera.id"
                 class="w-full pl-10 pr-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest border border-light-outline-variant text-body-md text-light-on-surface placeholder:text-light-on-surface-variant focus:border-light-primary focus-visible:ring-2 focus-visible:ring-light-primary outline-none">
        </div>
      </label>

      <button type="submit" class="w-full inline-flex items-center justify-center gap-gutter-sm px-gutter-xl py-gutter-md rounded-full bg-light-primary text-light-on-primary hover:bg-light-primary-container transition-colors cursor-pointer">
        <span class="font-body text-label-lg">Kirim Tautan Reset</span>
      </button>
    </form>

    <footer class="pt-gutter-md border-t border-light-outline-variant/50 text-center">
      <a href="{{ route('login') }}" class="inline-flex items-center gap-gutter-xs text-label-md text-light-primary hover:underline">
        <span class="material-symbols-outlined text-[18px]">arrow_back</span>
        <span>Kembali ke halaman Masuk</span>
      </a>
    </footer>
  </main>
</div>
@endsection
