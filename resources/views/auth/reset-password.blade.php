@extends('layouts.app')
@section('title', 'FlowEra — Buat Kata Sandi Baru')
@section('inline-errors', '1')
@section('body-class', 'bg-light-surface-container-low text-light-on-surface font-body antialiased')

@section('content')
<div class="min-h-screen w-full flex flex-col items-center justify-center px-gutter-lg py-gutter-xl">
  <main class="w-full max-w-md bg-light-surface-container-lowest rounded-xl border border-light-outline-variant/60 shadow-lg p-gutter-xl flex flex-col gap-gutter-lg">
    <header class="flex flex-col items-center text-center gap-gutter-sm">
      <div class="w-12 h-12 rounded-xl bg-light-secondary-container text-light-primary flex items-center justify-center shadow-sm">
        <span class="material-symbols-outlined text-[26px]">password</span>
      </div>
      <h1 class="font-headline text-headline-lg text-light-on-surface">Buat Kata Sandi Baru</h1>
      <p class="text-body-md text-light-on-surface-variant">Masukkan kata sandi baru minimal 8 karakter untuk akun Anda.</p>
    </header>

    @if($errors->any())
      <div class="p-gutter-md rounded-lg bg-light-error-container text-light-on-error-container text-body-sm">
        {{ $errors->first() }}
      </div>
    @endif

    <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-gutter-md">
      @csrf
      <input type="hidden" name="token" value="{{ $token }}">
      <label class="flex flex-col gap-gutter-xs">
        <span class="font-body text-label-md text-light-on-surface">Email kantor</span>
        <input type="email" name="email" value="{{ old('email', $email) }}" required
               class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-low border border-light-outline-variant text-body-md text-light-on-surface outline-none">
      </label>

      <label class="flex flex-col gap-gutter-xs">
        <span class="font-body text-label-md text-light-on-surface">Kata sandi baru</span>
        <input type="password" name="password" required minlength="8" placeholder="Minimal 8 karakter"
               class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest border border-light-outline-variant text-body-md text-light-on-surface focus:border-light-primary outline-none">
      </label>

      <label class="flex flex-col gap-gutter-xs">
        <span class="font-body text-label-md text-light-on-surface">Konfirmasi kata sandi baru</span>
        <input type="password" name="password_confirmation" required minlength="8" placeholder="Ulangi kata sandi baru"
               class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest border border-light-outline-variant text-body-md text-light-on-surface focus:border-light-primary outline-none">
      </label>

      <button type="submit" class="w-full mt-gutter-xs inline-flex items-center justify-center px-gutter-xl py-gutter-md rounded-full bg-light-primary text-light-on-primary hover:bg-light-primary-container transition-colors cursor-pointer">
        <span class="font-body text-label-lg">Simpan Kata Sandi Baru</span>
      </button>
    </form>
  </main>
</div>
@endsection
