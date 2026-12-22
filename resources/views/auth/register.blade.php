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
        <span class="font-body text-label-md text-light-on-surface">Divisi</span>
        <select name="division" class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest border border-light-outline-variant text-body-md text-light-on-surface focus:border-light-primary focus-visible:ring-2 focus-visible:ring-light-primary outline-none">
          @foreach(['Produk & Desain', 'Engineering & IT', 'HR & Operasional', 'Keuangan'] as $div)
            <option value="{{ $div }}" @selected(old('division') === $div)>{{ $div }}</option>
          @endforeach
        </select>
      </label>

      <label class="flex flex-col gap-gutter-xs">
        <span class="font-body text-label-md text-light-on-surface">Buat kata sandi</span>
        <div class="relative flex items-center">
          <span aria-hidden="true" class="material-symbols-outlined text-[20px] text-light-on-surface-variant absolute left-gutter-md pointer-events-none">lock</span>
          <input type="password" name="password" required minlength="8" placeholder="Minimal 8 karakter"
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
    </footer>
  </main>
</div>
@endsection
