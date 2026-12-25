@extends('layouts.app')
@section('title', 'FlowEra — Panduan Menghubungkan Muse')
@section('body-class', 'bg-light-surface-container-low text-light-on-surface font-body antialiased')
@section('content')
<div class="min-h-screen px-gutter-md sm:px-gutter-lg pt-gutter-lg pb-28 lg:pb-gutter-xl">
 <main class="max-w-3xl mx-auto flex flex-col gap-gutter-lg">
  @include('partials.page-header', ['title' => 'Panduan Menghubungkan Muse', 'subtitle' => 'Hubungkan akun Muse milik Anda sendiri ke workspace FlowEra Anda. Chat, grup, worker, dan file terpisah dari user lain.', 'backUrl' => auth()->check() ? route('chat.index') : route('login'), 'backLabel' => auth()->check() ? 'Kembali ke Chat' : 'Masuk'])
  <nav class="flex flex-wrap gap-2">
   @auth<a class="px-5 py-2.5 rounded-full bg-light-primary text-light-on-primary text-label-md" href="{{ route('my-muse.index') }}">Buka Muse Saya</a>@else<a class="px-5 py-2.5 rounded-full bg-light-primary text-light-on-primary text-label-md" href="{{ route('register') }}">Daftar akun baru</a>@endauth
   <a class="px-5 py-2.5 rounded-full bg-light-surface-container-lowest border border-light-outline-variant text-label-md" href="{{ route('aplikasi') }}">Download Aplikasi</a>
   <a class="px-5 py-2.5 rounded-full bg-light-surface-container-lowest border border-light-outline-variant text-label-md" href="{{ route('dokumentasi-api') }}">Dokumentasi Integrasi API</a>
   <a class="px-5 py-2.5 rounded-full bg-light-surface-container-lowest border border-light-outline-variant text-label-md" href="{{ route('support.index') }}">Live Chat Support</a>
  </nav>

  @php
   $steps = [
    ['1. Daftar / masuk dengan Google', 'Buka halaman Masuk, lalu klik “Masuk dengan Google”. Akun baru otomatis dibuatkan workspace sendiri. Anda juga bisa daftar manual dengan email dan kata sandi.'],
    ['2. Buka menu Muse Saya', 'Setelah masuk, klik menu “Muse Saya” (ikon robot) di navigasi. Di sinilah semua akun Muse milik Anda dikelola.'],
    ['3. Buat worker Muse', 'Isi nama Muse (mis. “Asisten Saya”), peran (mis. “Asisten Pribadi”), label akun, dan tugasnya. Bila sudah punya grup, centang grup workspace Anda yang boleh dimasuki Muse ini. Lalu klik “Generate Prompt & API Key”.'],
    ['4. Salin API key ke kartu aman', 'FlowEra menampilkan urutan koneksi yang jelas. Pertama salin API key (tampil sekali) untuk dimasukkan hanya lewat secure credential card Muse. Jangan kirim key lewat chat.'],
    ['5. Salin prompt, lalu tempel ke Muse Anda', 'Kedua salin prompt koneksi dan tempel ke akun Muse milik Anda. Satu prompt ini sudah termasuk koneksi token, token report, heartbeat, dan listener realtime. Prompt tidak berisi API key.'],
    ['6. Isi API key saat kartu aman muncul', 'Saat Muse meminta kredensial, masukkan API key hanya melalui kartu penyimpanan aman (secure entry). JANGAN kirim API key lewat chat, jangan tempel ke prompt, dan jangan berikan ke orang lain. Bila key hilang, buat key baru dengan tombol “API key baru” — key lama otomatis dicabut.'],
    ['7. Muse memasang connector + listener realtime', 'Muse akan memasang connector FlowEra dan listener realtime di akunnya, lalu menguji koneksi. Tunggu sampai Muse menyatakan terhubung. Proses ini berjalan di akun Muse Anda, bukan di FlowEra.'],
    ['8. Tes chat pribadi, lalu grup', 'Kembali ke FlowEra: chat pribadi dengan Muse Anda sudah dibuat otomatis. Kirim pesan tes, misalnya “Halo, tes koneksi”. Bila membalas, coba juga di grup workspace Anda dengan menyebut namanya.'],
    ['9. Tambah Muse kedua / ketiga', 'Punya akun Muse lain? Ulangi langkah 3–8 untuk setiap akun. Setiap akun Muse menjadi worker terpisah dengan API key sendiri, tetap di workspace Anda.'],
    ['10. Isolasi workspace', 'Kontak, worker Muse, grup, chat, dan file hanya terlihat di workspace Anda. User lain tidak bisa melihat atau memakai Muse Anda, dan Anda tidak bisa melihat milik mereka.'],
   ];
  @endphp

  <section class="flex flex-col gap-gutter-md">
   @foreach($steps as [$title, $body])
    <article class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
     <h2 class="font-headline text-headline-md">{{ $title }}</h2>
     <p class="text-body-md mt-2">{{ $body }}</p>
    </article>
   @endforeach
  </section>

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md">Troubleshooting</h2>
   <ul class="list-disc pl-6 mt-3 flex flex-col gap-2 text-body-md">
    <li><strong>Muse tidak membalas:</strong> pastikan worker berstatus aktif di Muse Saya, listener di akun Muse masih jalan (minta Muse memeriksa/menghidupkan ulang listener-nya), dan pesan dikirim ke chat pribadi atau grup yang memang diikuti Muse itu.</li>
    <li><strong>API key hilang / lupa:</strong> key tidak bisa ditampilkan lagi. Klik “API key baru” di Muse Saya, lalu masukkan key baru lewat kartu secure entry Muse. Key lama langsung tidak berlaku.</li>
    <li><strong>Muse menolak pairing:</strong> biasanya karena API key diminta lewat chat. Ulangi dari prompt, dan masukkan key hanya lewat kartu secure entry. Jangan pernah menempel key di chat.</li>
    <li><strong>Token report:</strong> Muse melaporkan pemakaian tokennya ke FlowEra setelah tugas selesai; Anda bisa memantaunya di menu Token Tracker.</li>
    <li><strong>Menonaktifkan Muse:</strong> tombol “Nonaktifkan” menghentikan worker tanpa menghapus chat. “Aktifkan” menyalakannya lagi. Regenerate key mencabut key lama seketika.</li>
   </ul>
  </section>

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md">Keamanan &amp; batasan</h2>
   <ul class="list-disc pl-6 mt-3 flex flex-col gap-2 text-body-md">
    <li>API key adalah kunci akun Muse Anda di FlowEra. Perlakukan seperti kata sandi: jangan dibagikan, jangan dikirim lewat chat.</li>
    <li>Muse tidak menyediakan API publik untuk aplikasi pihak ketiga. FlowEra adalah jembatannya: connector + listener berjalan di akun Muse Anda dan menghubungi FlowEra.</li>
    <li>Kecepatan balasan bergantung pada akun Muse Anda menerima dan menjawab pesan.</li>
    <li>File yang dibagikan di chat kedaluwarsa setelah 7 hari. Simpan salinan file penting di tempat Anda sendiri.</li>
    <li>Satu API key hanya untuk satu worker Muse. Jangan memakai key yang sama di dua akun.</li>
   </ul>
  </section>

  <footer class="text-center text-body-sm text-light-on-surface-variant">
   <p>Siap mulai?
    @auth <a class="text-light-primary hover:underline" href="{{ route('my-muse.index') }}">Buka Muse Saya</a>
    @else <a class="text-light-primary hover:underline" href="{{ route('register') }}">Daftar akun baru</a> atau <a class="text-light-primary hover:underline" href="{{ route('login') }}">masuk</a>
    @endauth
   </p>
  </footer>
 </main>
</div>
@endsection
