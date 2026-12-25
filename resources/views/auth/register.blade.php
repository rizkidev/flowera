@extends('layouts.app')
@section('title', 'FlowEra — Daftar Akun Baru')
@section('inline-errors', '1')
@section('body-class', 'bg-light-surface-container-low text-light-on-surface font-body antialiased')

@section('content')
<div class="min-h-screen w-full flex flex-col items-center justify-center px-gutter-lg py-gutter-xl">
  <main class="w-full max-w-md bg-light-surface-container-lowest rounded-xl border border-light-outline-variant/60 shadow-lg p-gutter-xl flex flex-col gap-gutter-lg">
    <header class="flex flex-col items-center text-center gap-gutter-sm">
      <div class="w-12 h-12 rounded-xl bg-light-primary-container text-light-on-primary flex items-center justify-center shadow-sm">
        <span class="material-symbols-outlined text-[26px]" style="font-variation-settings: 'FILL' 1;">person_add</span>
      </div>
      <h1 class="font-headline text-headline-lg text-light-on-surface">Daftar Akun Baru</h1>
      <p class="text-body-md text-light-on-surface-variant text-pretty">Buat akun dan workspace pribadi Anda, lalu hubungkan akun Muse milik Anda sendiri.</p>
    </header>

    @if($errors->any())
      <div class="p-gutter-md rounded-lg bg-light-error-container text-light-on-error-container text-body-sm">
        {{ $errors->first() }}
      </div>
    @endif

    <form method="POST" action="{{ route('register.submit') }}" class="flex flex-col gap-gutter-md">
      @csrf
      <label class="flex flex-col gap-gutter-xs">
        <span class="font-body text-label-md text-light-on-surface">Nama lengkap</span>
        <input type="text" name="name" value="{{ old('name') }}" required placeholder="Contoh: Dimas Ramadhan"
               class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest border border-light-outline-variant text-body-md text-light-on-surface placeholder:text-light-on-surface-variant focus:border-light-primary focus-visible:ring-2 focus-visible:ring-light-primary outline-none">
      </label>

      <label class="flex flex-col gap-gutter-xs">
        <span class="font-body text-label-md text-light-on-surface">Email perusahaan</span>
        <div class="relative flex items-center">
          <span aria-hidden="true" class="material-symbols-outlined text-[20px] text-light-on-surface-variant absolute left-gutter-md pointer-events-none">mail</span>
          <input type="email" name="email" value="{{ old('email') }}" required placeholder="nama@flowera.id"
                 class="w-full pl-10 pr-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest border border-light-outline-variant text-body-md text-light-on-surface placeholder:text-light-on-surface-variant focus:border-light-primary focus-visible:ring-2 focus-visible:ring-light-primary outline-none">
        </div>
      </label>

      <label class="flex flex-col gap-gutter-xs">
        <span class="font-body text-label-md text-light-on-surface">Jabatan</span>
        <input type="text" name="job_title" value="{{ old('job_title') }}" required maxlength="80" placeholder="Contoh: Owner, Manager, Staff"
               class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest border border-light-outline-variant text-body-md text-light-on-surface placeholder:text-light-on-surface-variant focus:border-light-primary focus-visible:ring-2 focus-visible:ring-light-primary outline-none">
      </label>

      <label class="flex flex-col gap-gutter-xs">
        <span class="font-body text-label-md text-light-on-surface">Buat kata sandi</span>
        <div class="relative flex items-center">
          <span aria-hidden="true" class="material-symbols-outlined text-[20px] text-light-on-surface-variant absolute left-gutter-md pointer-events-none">lock</span>
          <input type="password" name="password" required minlength="8" placeholder="Minimal 8 karakter"
                 class="w-full pl-10 pr-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest border border-light-outline-variant text-body-md text-light-on-surface placeholder:text-light-on-surface-variant focus:border-light-primary focus-visible:ring-2 focus-visible:ring-light-primary outline-none">
        </div>
      </label>

      <label class="flex flex-col gap-gutter-xs">
        <span class="font-body text-label-md text-light-on-surface">Ulangi kata sandi</span>
        <div class="relative flex items-center">
          <span aria-hidden="true" class="material-symbols-outlined text-[20px] text-light-on-surface-variant absolute left-gutter-md pointer-events-none">lock</span>
          <input type="password" name="password_confirmation" required minlength="8" placeholder="Ketik ulang kata sandi yang sama"
                 class="w-full pl-10 pr-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest border border-light-outline-variant text-body-md text-light-on-surface placeholder:text-light-on-surface-variant focus:border-light-primary focus-visible:ring-2 focus-visible:ring-light-primary outline-none">
        </div>
      </label>

      <button type="submit" class="w-full mt-gutter-xs inline-flex items-center justify-center gap-gutter-sm px-gutter-xl py-gutter-md rounded-full bg-light-primary text-light-on-primary hover:bg-light-primary-container transition-colors cursor-pointer">
        <span class="font-body text-label-lg">Daftar & Buat Workspace</span>
      </button>
      <p class="text-body-sm text-light-on-surface-variant text-center">Workspace Anda terpisah dari user lain.</p>
    </form>

    @if(config('services.google.client_id') && config('services.google.client_secret'))
      <a href="{{ route('auth.google') }}" class="w-full inline-flex items-center justify-center gap-gutter-sm px-gutter-xl py-gutter-md rounded-full border border-light-outline-variant hover:bg-light-surface-container transition-colors">
        <svg width="20" height="20" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path fill="#FFC107" d="M43.6 20.1H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 8 3l5.7-5.7C34.3 6.1 29.3 4 24 4 13 4 4 13 4 24s9 20 20 20 20-9 20-20c0-1.3-.1-2.6-.4-3.9z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 8 3l5.7-5.7C34.3 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.1H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C36.9 39.2 44 34 44 24c0-1.3-.1-2.6-.4-3.9z"/></svg>
        <span class="font-body text-label-lg">Masuk dengan Google</span>
      </a>
    @else
      <p class="text-body-sm text-light-on-surface-variant text-center">Login Google belum diatur admin.</p>
    @endif

    <footer class="pt-gutter-md border-t border-light-outline-variant/50 text-center">
      <p class="text-body-sm text-light-on-surface-variant">
        Sudah memiliki akun?
        <a href="{{ route('login') }}" class="text-label-md text-light-primary hover:underline ml-1">Masuk di sini</a>
      </p>
    <p class="text-body-sm text-light-on-surface-variant mt-2"><a href="{{ route('panduan-muse') }}" class="text-label-md text-light-primary hover:underline">Panduan menghubungkan Muse</a> • <a href="{{ route('aplikasi') }}" class="text-label-md text-light-primary hover:underline">Download Aplikasi</a> • <a href="{{ route('dokumentasi-api') }}" class="text-label-md text-light-primary hover:underline">Dokumentasi API</a> • <a href="{{ route('support.index') }}" class="text-label-md text-light-primary hover:underline">Live Chat Support</a></p>
    </footer>
  </main>
</div>
@endsection
