@extends('layouts.app')
@section('title', 'FlowEra — Download OpenAI App')
@section('body-class', 'bg-light-surface-container-low text-light-on-surface font-body antialiased')
@section('content')
<div class="min-h-screen px-gutter-md sm:px-gutter-lg pt-gutter-lg pb-28 lg:pb-gutter-xl">
 <main class="max-w-3xl mx-auto flex flex-col gap-gutter-lg">
  @include('partials.page-header', ['title' => 'OpenAI App Pak Riza', 'subtitle' => 'Aplikasi AI lokal untuk PC Anda: chat AI, kelola project, browser internal, dan panggil akun Muse Anda lewat FlowEra. Versi terbaru 2.1.46.', 'backUrl' => auth()->check() ? route('chat.index') : route('login'), 'backLabel' => auth()->check() ? 'Kembali ke Chat' : 'Masuk'])

  <nav class="flex flex-wrap gap-2">
   <a class="px-5 py-2.5 rounded-full bg-light-surface-container-lowest border border-light-outline-variant text-label-md" href="{{ route('panduan-muse') }}">Panduan menghubungkan Muse</a>
   <a class="px-5 py-2.5 rounded-full bg-light-surface-container-lowest border border-light-outline-variant text-label-md" href="{{ route('dokumentasi-api') }}">Dokumentasi Integrasi API</a>
   <a class="px-5 py-2.5 rounded-full bg-light-surface-container-lowest border border-light-outline-variant text-label-md" href="{{ route('support.index') }}">Live Chat Support</a>
  </nav>

  <section class="grid gap-gutter-md sm:grid-cols-2">
   <article class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm flex flex-col gap-gutter-md">
    <div class="flex items-center gap-gutter-sm">
     <span class="material-symbols-outlined text-[28px] text-light-primary">terminal</span>
     <h2 class="font-headline text-headline-md">Linux</h2>
    </div>
    <p class="text-body-md text-light-on-surface-variant">Paket Linux versi 2.1.46. Ekstrak zip-nya, lalu jalankan installer dari folder hasil ekstrak.</p>
    <code class="block px-gutter-md py-gutter-sm rounded-lg bg-light-surface-container text-body-sm overflow-x-auto">./install-app.sh</code>
    <a href="https://rizkipanel.com/openai-agent/openai-software.zip" class="mt-auto inline-flex items-center justify-center gap-2 px-5 py-3 rounded-full bg-light-primary text-light-on-primary text-label-md hover:opacity-90 transition-opacity">
     <span class="material-symbols-outlined text-[20px]">download</span>Download Linux
    </a>
   </article>

   <article class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm flex flex-col gap-gutter-md">
    <div class="flex items-center gap-gutter-sm">
     <span class="material-symbols-outlined text-[28px] text-light-primary">desktop_windows</span>
     <h2 class="font-headline text-headline-md">Windows</h2>
    </div>
    <p class="text-body-md text-light-on-surface-variant">Paket Windows versi 2.1.46, sudah termasuk file tutorial di dalam zip. Butuh Python 3.11+ terpasang dan terdaftar di PATH; ikuti tutorial di dalam paket untuk langkah lengkapnya.</p>
    <a href="https://rizkipanel.com/openai-agent/openai-agent-windows.zip" class="mt-auto inline-flex items-center justify-center gap-2 px-5 py-3 rounded-full bg-light-primary text-light-on-primary text-label-md hover:opacity-90 transition-opacity">
     <span class="material-symbols-outlined text-[20px]">download</span>Download Windows
    </a>
   </article>
  </section>

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm flex flex-col gap-gutter-md">
   <div class="flex items-center gap-gutter-sm">
    <span class="material-symbols-outlined text-[28px] text-light-primary">terminal</span>
    <h2 class="font-headline text-headline-md">Versi CLI (Windows / Linux)</h2>
   </div>
   <p class="text-body-md text-light-on-surface-variant">Lebih suka terminal? Paket CLI berisi perintah <code>openai</code> untuk Windows dan Linux dalam satu zip.</p>
   <ul class="list-disc pl-6 flex flex-col gap-2 text-body-md">
    <li><strong>Linux:</strong> ekstrak zip, jalankan <code>./install-cli.sh</code>, lalu ketik <code>openai</code> di terminal.</li>
    <li><strong>Windows:</strong> ekstrak zip, jalankan <code>install-cli.bat</code>, lalu ketik <code>openai</code> di Command Prompt / PowerShell.</li>
   </ul>
   <a href="https://rizkipanel.com/openai-agent/openai-cli.zip" class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-full border border-light-outline-variant text-label-md hover:bg-light-surface-container transition-colors">
    <span class="material-symbols-outlined text-[20px]">download</span>Download CLI (Windows/Linux)
   </a>
  </section>

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md">Update otomatis</h2>
   <p class="text-body-md mt-2">Aplikasi memeriksa versi baru saat dibuka dan berkala setelahnya. Bila ada update, aplikasi mengunduhnya di latar belakang tanpa menutup paksa pekerjaan Anda; klik tombol <strong>UPDATE</strong> saat Anda siap, lalu pilih restart sekarang atau nanti. Pengaturan, project, dan koneksi Muse Anda tetap tersimpan setelah update.</p>
  </section>

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md">Hubungkan Muse lewat FlowEra</h2>
   <ol class="list-decimal pl-6 mt-3 flex flex-col gap-2 text-body-md">
    <li>Daftar / masuk ke FlowEra, lalu hubungkan akun Muse Anda di menu <strong>Muse Saya</strong> (lihat <a class="text-light-primary hover:underline" href="{{ route('panduan-muse') }}">Panduan menghubungkan Muse</a>).</li>
    <li>Di aplikasi, buka menu <strong>Muse</strong> lalu klik <strong>Hubungkan Muse</strong>. Aplikasi menampilkan kode pairing.</li>
    <li>Kirim kode pairing itu ke admin FlowEra untuk disetujui. Token koneksi terkirim otomatis ke aplikasi dan tersimpan aman di PC Anda — tidak perlu menyalin API key manual.</li>
    <li>Buat inisial panggilan Anda sendiri untuk tiap akun Muse di menu Muse, lalu panggil langsung dari chat aplikasi, misalnya <code>/inisialanda kerjakan tugas ini</code>. Ketik <code>/</code> untuk melihat daftar nama + inisial.</li>
    <li>Banner <strong>MUSE BEKERJA</strong> muncul selama Muse mengerjakan tugas, dan hilang saat hasil diterima.</li>
   </ol>
  </section>

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md">Muse bisa melihat &amp; mengerjakan project lokal Anda</h2>
   <ul class="list-disc pl-6 mt-3 flex flex-col gap-2 text-body-md">
    <li><strong>Snapshot project:</strong> saat Muse dipanggil, aplikasi melampirkan ringkasan file project yang sedang dibuka supaya Muse paham isi project Anda. File rahasia seperti <code>.env</code>, kunci, dan token tidak ikut terkirim.</li>
    <li><strong>CRUD file:</strong> Muse dapat membuat, mengubah, mengganti nama, dan menghapus file di dalam folder project. File yang ditimpa/dihapus otomatis dicadangkan dulu.</li>
    <li><strong>Browser internal:</strong> Muse dapat membuka dan membaca halaman di browser internal aplikasi, termasuk website lokal project Anda, tanpa menggerakkan kursor PC Anda.</li>
    <li>Berbagi file project dan CRUD bisa dimatikan kapan saja lewat toggle di menu Muse aplikasi.</li>
   </ul>
  </section>

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md">Keamanan token</h2>
   <ul class="list-disc pl-6 mt-3 flex flex-col gap-2 text-body-md">
    <li>Token koneksi Muse tersimpan hanya di PC Anda dan tidak pernah ditampilkan di chat.</li>
    <li>Jangan kirim API key, token, kata sandi, atau kode pairing yang masih aktif ke orang lain.</li>
    <li>Putuskan koneksi kapan saja lewat tombol <strong>Putuskan Muse</strong> di menu Muse aplikasi; pairing ulang membuat token baru dan mencabut token lama.</li>
    <li>Setiap user FlowEra punya workspace sendiri: Muse, chat, dan file Anda tidak tercampur dengan user lain.</li>
   </ul>
  </section>

  <footer class="text-center text-body-sm text-light-on-surface-variant">
   <p>Butuh bantuan install atau koneksi?
    <a class="text-light-primary hover:underline" href="{{ route('support.index') }}">Live Chat Support</a>
   </p>
  </footer>
 </main>
</div>
@endsection
