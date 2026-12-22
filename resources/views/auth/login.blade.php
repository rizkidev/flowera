@extends('layouts.app')
@section('title', 'FlowEra — Masuk')
@section('inline-errors', '1')
@section('body-class', 'bg-light-surface-container-low text-light-on-surface font-body antialiased')

@section('content')
<div class="min-h-screen w-full flex flex-col items-center justify-center px-gutter-lg py-gutter-xl">
  <main class="w-full max-w-md bg-light-surface-container-lowest rounded-xl border border-light-outline-variant/60 shadow-lg p-gutter-xl flex flex-col gap-gutter-xl">
    <header class="flex flex-col items-center text-center gap-gutter-sm">
      <div class="w-16 h-16 rounded-2xl bg-light-surface-container-lowest flex items-center justify-center p-1 overflow-hidden">
        <img src="{{ asset('images/icon.png') }}" alt="Logo FlowEra" class="w-16 h-16 object-contain">
      </div>
      <img src="{{ asset('images/text-logo.png') }}" alt="FLOWERA — FlowEra" class="h-9 w-auto object-contain">
      <h1 class="font-headline text-headline-md text-light-on-surface">Masuk ke FlowEra</h1>
      <p class="text-body-md text-light-on-surface-variant text-pretty">Gunakan email kantor Anda untuk terhubung ke ruang obrolan tim secara real-time.</p>
    </header>

    @if(session('status'))
      <div class="p-gutter-md rounded-lg bg-success-container text-on-success-container text-body-sm">
        {{ session('status') }}
      </div>
    @endif

    @if($errors->any())
      <div class="p-gutter-md rounded-lg bg-light-error-container text-light-on-error-container text-body-sm">
        {{ $errors->first() }}
      </div>
    @endif

    <form method="POST" action="{{ route('login.submit') }}" class="flex flex-col gap-gutter-lg">
      @csrf
      <label class="flex flex-col gap-gutter-xs">
        <span class="font-body text-label-md text-light-on-surface">Email kantor</span>
        <div class="relative flex items-center">
          <span aria-hidden="true" class="material-symbols-outlined text-[20px] text-light-on-surface-variant absolute left-gutter-md pointer-events-none">mail</span>
          <input type="email" name="email" value="{{ old('email') }}" required autofocus placeholder="nama@flowera.id" inputmode="email"
                 class="w-full pl-10 pr-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest border border-light-outline-variant text-body-md text-light-on-surface placeholder:text-light-on-surface-variant focus:border-light-primary focus-visible:ring-2 focus-visible:ring-light-primary outline-none">
        </div>
      </label>

      <label class="flex flex-col gap-gutter-xs">
        <span class="font-body text-label-md text-light-on-surface">Kata sandi</span>
        <div class="relative flex items-center">
          <span aria-hidden="true" class="material-symbols-outlined text-[20px] text-light-on-surface-variant absolute left-gutter-md pointer-events-none">lock</span>
          <input type="password" name="password" required placeholder="Masukkan kata sandi" autocomplete="current-password"
                 class="w-full pl-10 pr-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest border border-light-outline-variant text-body-md text-light-on-surface placeholder:text-light-on-surface-variant focus:border-light-primary focus-visible:ring-2 focus-visible:ring-light-primary outline-none">
        </div>
      </label>

      <div class="flex items-center justify-between">
        <label class="inline-flex items-center gap-gutter-sm text-body-sm text-light-on-surface-variant cursor-pointer">
          <input type="checkbox" name="remember" value="1" checked class="rounded border-light-outline-variant text-light-primary focus:ring-light-primary">
          <span>Ingat perangkat ini</span>
        </label>
        <a href="{{ route('password.request') }}" class="text-label-md text-light-primary hover:underline">Lupa kata sandi?</a>
      </div>

      <button type="submit" class="w-full inline-flex items-center justify-center gap-gutter-sm px-gutter-xl py-gutter-md rounded-full bg-light-primary text-light-on-primary hover:bg-light-primary-container transition-colors cursor-pointer">
        <span class="font-body text-label-lg">Masuk ke FlowEra</span>
      </button>
    </form>

    @if(config('services.google.client_id') && config('services.google.client_secret'))
      <a href="{{ route('auth.google') }}" class="w-full inline-flex items-center justify-center gap-gutter-sm px-gutter-xl py-gutter-md rounded-full border border-light-outline-variant hover:bg-light-surface-container transition-colors">
        <span class="font-body text-label-lg">Masuk dengan Google</span>
      </a>
    @else
      <p class="text-body-sm text-light-on-surface-variant text-center">Login Google belum diatur admin.</p>
    @endif

    <footer class="pt-gutter-md border-t border-light-outline-variant/50 text-center">
      <p class="text-body-sm text-light-on-surface-variant">
        Belum punya akun kantor?
        <a href="{{ route('register') }}" class="text-label-md text-light-primary hover:underline ml-1">Daftar akun baru</a>
      </p>
    </footer>
  </main>
</div>
@endsection
