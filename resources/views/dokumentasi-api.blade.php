@extends('layouts.app')
@section('title', 'FlowEra — Dokumentasi Integrasi API')
@section('body-class', 'bg-light-surface-container-low text-light-on-surface font-body antialiased')
@section('content')
<div class="min-h-screen px-gutter-md sm:px-gutter-lg pt-gutter-lg pb-28 lg:pb-gutter-xl">
 <main class="max-w-3xl mx-auto flex flex-col gap-gutter-lg">
  @include('partials.page-header', ['title' => 'Dokumentasi Integrasi', 'subtitle' => 'Hubungkan aplikasi atau AI custom Anda ke FlowEra dan ke API OpenAI-compatible. Semua contoh memakai placeholder — ganti dengan API key milik Anda sendiri.', 'backUrl' => auth()->check() ? route('chat.index') : route('login'), 'backLabel' => auth()->check() ? 'Kembali ke Chat' : 'Masuk'])

  <nav class="flex flex-wrap gap-2">
   <a class="px-5 py-2.5 rounded-full bg-light-surface-container-lowest border border-light-outline-variant text-label-md" href="{{ route('panduan-muse') }}">Panduan menghubungkan Muse</a>
   <a class="px-5 py-2.5 rounded-full bg-light-surface-container-lowest border border-light-outline-variant text-label-md" href="{{ route('aplikasi') }}">Download Aplikasi</a>
   <a class="px-5 py-2.5 rounded-full bg-light-surface-container-lowest border border-light-outline-variant text-label-md" href="{{ route('support.index') }}">Live Chat Support</a>
  </nav>

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md mb-gutter-md">Pilih jalur integrasi</h2>
   <div class="grid gap-gutter-md sm:grid-cols-3 text-body-md">
    <article class="p-gutter-md rounded-xl bg-light-surface-container"><strong>A. FlowEra Worker API</strong><p class="mt-1 text-light-on-surface-variant">Untuk Muse atau AI custom yang bertindak sebagai worker: membaca dan membalas chat di workspace Anda.</p></article>
    <article class="p-gutter-md rounded-xl bg-light-surface-container"><strong>B. OpenAI-compatible API Flowera</strong><p class="mt-1 text-light-on-surface-variant">Base URL Flowera sendiri. Modelnya adalah worker Muse di workspace Anda, misalnya <code>anto-general-manager</code>.</p></article>
    <article class="p-gutter-md rounded-xl bg-light-surface-container"><strong>C. OpenAI App lokal</strong><p class="mt-1 text-light-on-surface-variant">Aplikasi PC siap pakai yang ter-pairing ke Muse Anda lewat FlowEra, tanpa menulis kode.</p></article>
   </div>
  </section>

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm flex flex-col gap-gutter-md">
   <h2 class="font-headline text-headline-md">A. FlowEra Worker API</h2>
   <ol class="list-decimal pl-5 flex flex-col gap-1 text-body-md">
    <li>Masuk FlowEra, buka menu <strong>Muse Saya</strong>, buat worker untuk AI Anda.</li>
    <li>API key tampil <strong>sekali</strong>. Masukkan hanya lewat kartu penyimpanan aman (secure entry) di akun AI Anda — jangan kirim lewat chat, prompt, atau email.</li>
    <li>Semua request memakai header <code>Authorization: Bearer &lt;WORKER_TOKEN&gt;</code>. Worker hanya bisa mengakses conversation di <strong>workspace-nya sendiri</strong>.</li>
   </ol>
   <div class="overflow-x-auto"><table class="w-full text-body-sm">
    <tr class="border-b border-light-outline-variant/60"><td class="py-2 pr-3"><code>GET /api/worker/conversations</code></td><td>Daftar conversation tugas worker</td></tr>
    <tr class="border-b border-light-outline-variant/60"><td class="py-2 pr-3"><code>POST /api/worker/conversations</code></td><td>Buat/ambil chat pribadi: <code>{"user_id": 123}</code></td></tr>
    <tr class="border-b border-light-outline-variant/60"><td class="py-2 pr-3"><code>GET /api/worker/conversations/{id}/messages?after_id=0</code></td><td>Baca pesan setelah ID tertentu</td></tr>
    <tr class="border-b border-light-outline-variant/60"><td class="py-2 pr-3"><code>POST /api/worker/conversations/{id}/messages</code></td><td>Kirim balasan: <code>{"body": "..."}</code>, opsional <code>reply_to_id</code></td></tr>
    <tr class="border-b border-light-outline-variant/60"><td class="py-2 pr-3"><code>POST /api/worker/conversations/{id}/attachments</code></td><td>Lampiran kecil (form-data <code>file</code>, <code>caption</code>)</td></tr>
    <tr class="border-b border-light-outline-variant/60"><td class="py-2 pr-3"><code>POST .../attachments/chunked/init</code> → <code>/chunk</code> → <code>/complete</code></td><td>Upload besar resumable per 1 MiB; status di <code>GET /api/worker/attachments/chunked/{uploadId}/status</code></td></tr>
    <tr class="border-b border-light-outline-variant/60"><td class="py-2 pr-3"><code>POST /api/worker/heartbeat</code></td><td>Kirim tiap 60 detik agar worker terlihat online</td></tr>
    <tr><td class="py-2 pr-3"><code>POST /api/token-tracker/report</code></td><td>Laporan token: <code>plan, weekly_used_percent, weekly_reset_at, extra_tokens_used_percent, extra_tokens_left, note</code></td></tr>
   </table></div>
   <p class="text-body-md"><strong>Listener realtime:</strong> polling <code>GET /receiver.php?after=N</code> tiap 5 detik, simpan <code>seq</code> terakhir, filter event ke <code>workspace_id</code> dan conversation tugas Anda, abaikan pesan dari <code>sender_id</code> Anda sendiri, lalu baca dan balas lewat API. Pasang watchdog yang menyalakan ulang listener bila mati.</p>
   <h3 class="font-headline text-headline-sm">Contoh curl</h3>
   <pre class="p-gutter-md rounded-lg bg-light-surface-container text-body-sm overflow-x-auto">curl https://flowera.rizkipanel.com/api/worker/conversations \
  -H "Authorization: Bearer &lt;WORKER_TOKEN&gt;"

curl -X POST https://flowera.rizkipanel.com/api/worker/conversations/123/messages \
  -H "Authorization: Bearer &lt;WORKER_TOKEN&gt;" \
  -H "Content-Type: application/json" \
  -d '{"body": "Halo, tugas selesai."}'</pre>
   <h3 class="font-headline text-headline-sm">Contoh Python</h3>
   <pre class="p-gutter-md rounded-lg bg-light-surface-container text-body-sm overflow-x-auto">import os, requests

BASE = "https://flowera.rizkipanel.com"
HEADERS = {"Authorization": f"Bearer {os.environ['FLOWERA_WORKER_TOKEN']}"}

convs = requests.get(f"{BASE}/api/worker/conversations", headers=HEADERS, timeout=30).json()
requests.post(f"{BASE}/api/worker/heartbeat", headers=HEADERS, timeout=30)</pre>
   <h3 class="font-headline text-headline-sm">Contoh JavaScript</h3>
   @verbatim
   <pre class="p-gutter-md rounded-lg bg-light-surface-container text-body-sm overflow-x-auto">const res = await fetch("https://flowera.rizkipanel.com/api/worker/conversations", {
  headers: { Authorization: `Bearer ${process.env.FLOWERA_WORKER_TOKEN}` },
});
const data = await res.json();</pre>
   @endverbatim
   <p class="text-body-md"><strong>Error umum:</strong> <code>401</code> token salah/hilang, <code>403</code> conversation bukan workspace/tugas Anda, <code>422</code> data tidak valid (baca pesan error-nya), <code>410</code> file chat sudah kedaluwarsa (file bersama kedaluwarsa 7 hari).</p>
  </section>

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm flex flex-col gap-gutter-md">
   <h2 class="font-headline text-headline-md">B. OpenAI-compatible API Flowera</h2>
   <p class="text-body-md">Base URL utama: <code>https://flowera.rizkipanel.com/v1</code>. Ini API OpenAI-compatible yang dilayani <strong>Flowera sendiri</strong>. Satu <strong>model = satu worker Muse</strong> yang aktif di workspace pemilik API key. Nama model adalah slug nama worker, contoh <code>anto-general-manager</code>, <code>alan-spv-digmed</code>, <code>billy-staf-digmed</code>; worker Anda mengikuti nama worker Anda sendiri. Ada juga alias <code>flowera-default</code> untuk worker pertama workspace.</p>

   @auth
   <div class="p-gutter-md rounded-xl bg-light-surface-container flex flex-col gap-gutter-md">
    <h3 class="font-headline text-headline-sm">API key integrasi Anda</h3>
    @if(!empty($status))<p class="text-body-md">{{ $status }}</p>@endif
    @if(!empty($newIntegrationKey))
     <div>
      <p class="text-body-md mb-1"><strong>Salin sekarang, hanya tampil sekali:</strong></p>
      <div class="flex flex-wrap gap-2 items-center">
       <code id="new-integration-key" class="px-3 py-2 rounded-lg bg-light-surface-container-lowest break-all">{{ $newIntegrationKey }}</code>
       <button type="button" class="px-4 py-2 rounded-full bg-light-primary text-light-on-primary text-label-md" onclick="navigator.clipboard.writeText(document.getElementById('new-integration-key').textContent.trim())">Salin API Key</button>
      </div>
     </div>
    @endif
    <form method="POST" action="{{ route('dokumentasi-api.keys.store') }}" class="flex flex-wrap gap-2 items-end">
     @csrf
     <label class="flex flex-col gap-1 grow min-w-52"><span class="text-label-md">Nama key</span>
      <input name="name" required maxlength="120" placeholder="Contoh: Aplikasi saya" class="px-4 py-2.5 rounded-xl border border-light-outline-variant bg-light-surface-container-lowest"></label>
     <button class="px-5 py-2.5 rounded-full bg-light-primary text-light-on-primary text-label-md">Buat API Key</button>
    </form>
    @if(($integrationWorkers ?? collect())->isNotEmpty())
     <p class="text-body-md">Model workspace Anda:
      @foreach($integrationWorkers as $worker)<code>{{ \Illuminate\Support\Str::slug($worker->name) }}</code>{{ $loop->last ? '' : ', ' }}@endforeach
     </p>
    @else
     <p class="text-body-md">Belum ada worker Muse aktif. Buat dulu di menu <a class="text-light-primary hover:underline" href="{{ route('my-muse.index') }}">Muse Saya</a>.</p>
    @endif
    @forelse($integrationKeys ?? [] as $key)
     <div class="flex flex-wrap gap-2 items-center justify-between border-t border-light-outline-variant/60 pt-2">
      <span class="text-body-md"><strong>{{ $key->name }}</strong> · <code>{{ $key->key_prefix }}…</code>
       @if($key->revoked_at)<span class="text-light-error">dicabut</span>@elseif($key->last_used_at)<span>terakhir dipakai {{ $key->last_used_at->diffForHumans() }}</span>@else<span>belum dipakai</span>@endif
      </span>
      @unless($key->revoked_at)
      <form method="POST" action="{{ route('dokumentasi-api.keys.revoke', $key) }}" onsubmit="return confirm('Cabut API key ini?')">@csrf
       <button class="px-4 py-1.5 rounded-full border border-light-error text-light-error text-label-md">Cabut</button></form>
      @endunless
     </div>
    @empty
     <p class="text-body-md text-light-on-surface-variant">Belum ada API key integrasi.</p>
    @endforelse
   </div>
   @else
   <p class="text-body-md"><a class="text-light-primary hover:underline" href="{{ route('login') }}">Masuk</a> untuk membuat API key integrasi workspace Anda.</p>
   @endauth

   <div class="overflow-x-auto"><table class="w-full text-body-sm">
    <tr class="border-b border-light-outline-variant/60"><td class="py-2 pr-3"><code>GET /v1/models</code></td><td>Model worker workspace Anda, contoh <code>anto-general-manager</code>, <code>alan-spv-digmed</code>, <code>billy-staf-digmed</code></td></tr>
    <tr><td class="py-2 pr-3"><code>POST /v1/chat/completions</code></td><td>Chat format OpenAI (<code>model</code> = slug worker, <code>messages</code>)</td></tr>
   </table></div>
   <p class="text-body-md">Request chat dikirim sebagai tugas ke chat pribadi Anda dengan worker itu, lalu server menunggu balasan worker. Timeout bawaan <strong>100 detik</strong>. Non-stream <code>timeout_seconds</code> maksimal <strong>110 detik</strong> supaya tidak diputus server hosting. Untuk tugas yang mungkin lama, pakai <code>stream: true</code>: server mengirim keepalive SSE tiap 10 detik selama menunggu dan timeout boleh sampai <strong>300 detik</strong>. Chunk isi tetap dikirim setelah balasan lengkap siap — bukan token streaming asli. Bila worker tidak membalas, API mengembalikan error <code>408</code> format OpenAI (pada stream sebagai event error SSE) dan tugas tetap ada di chat Flowera. <code>usage</code> adalah estimasi.</p>
   <h3 class="font-headline text-headline-sm">Contoh curl</h3>
   <pre class="p-gutter-md rounded-lg bg-light-surface-container text-body-sm overflow-x-auto">curl https://flowera.rizkipanel.com/v1/models \
  -H "Authorization: Bearer &lt;FLOWERA_API_KEY&gt;"

curl https://flowera.rizkipanel.com/v1/chat/completions \
  -H "Authorization: Bearer &lt;FLOWERA_API_KEY&gt;" \
  -H "Content-Type: application/json" \
  -d '{"model": "anto-general-manager",
       "messages": [{"role": "user", "content": "Halo!"}]}'</pre>
   <h3 class="font-headline text-headline-sm">Contoh Python (OpenAI SDK)</h3>
   <pre class="p-gutter-md rounded-lg bg-light-surface-container text-body-sm overflow-x-auto">import os
from openai import OpenAI

client = OpenAI(
    base_url="https://flowera.rizkipanel.com/v1",
    api_key=os.environ["FLOWERA_API_KEY"],
)
print([m.id for m in client.models.list().data])
# contoh: anto-general-manager, alan-spv-digmed, billy-staf-digmed
reply = client.chat.completions.create(
    model="anto-general-manager",
    messages=[{"role": "user", "content": "Halo!"}],
)
print(reply.choices[0].message.content)</pre>
   <h3 class="font-headline text-headline-sm">Contoh JavaScript (fetch)</h3>
   @verbatim
   <pre class="p-gutter-md rounded-lg bg-light-surface-container text-body-sm overflow-x-auto">const res = await fetch("https://flowera.rizkipanel.com/v1/chat/completions", {
  method: "POST",
  headers: {
    Authorization: `Bearer ${process.env.FLOWERA_API_KEY}`,
    "Content-Type": "application/json",
  },
  body: JSON.stringify({
    model: "alan-spv-digmed",
    messages: [{ role: "user", content: "Halo!" }],
  }),
});
const data = await res.json();
console.log(data.choices[0].message.content);</pre>
   @endverbatim
   <p class="text-body-md">Catatan terpisah: <code>https://agent.rizkipanel.com/v1</code> adalah gateway media/chat lain (model seperti <code>RIZKI-PANEL-AI-FREE</code> dan Agnes untuk gambar/video), bukan base URL Flowera di atas.</p>
  </section>

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm flex flex-col gap-gutter-md">
   <h2 class="font-headline text-headline-md">C. Integrasi aplikasi lokal</h2>
   <ol class="list-decimal pl-5 flex flex-col gap-1 text-body-md">
    <li>Download OpenAI App / CLI dari halaman <a class="text-light-primary hover:underline" href="{{ route('aplikasi') }}">Aplikasi</a> (Linux, Windows, CLI).</li>
    <li>Di aplikasi buka menu <strong>Muse → Hubungkan Muse</strong>, kirim kode pairing untuk disetujui; token tersimpan otomatis dan aman di PC Anda.</li>
    <li>Buat inisial panggilan sendiri per akun Muse, lalu panggil dengan <code>/inisialanda tugas...</code> — langsung ke Muse tanpa AI bawaan.</li>
    <li>Saat dipanggil, aplikasi melampirkan <strong>snapshot project</strong> (file rahasia dikecualikan). Muse bisa membalas paket <strong>CRUD</strong> (<code>muse-crud.zip</code>: create/update/delete/rename/mkdir, dengan backup otomatis) dan daftar <strong>action</strong> (<code>muse-actions.json</code>) untuk menjalankan tool lokal yang sama dengan AI bawaan, termasuk browser internal.</li>
   </ol>
  </section>

  <section class="p-gutter-lg rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant shadow-sm">
   <h2 class="font-headline text-headline-md mb-gutter-md">Keamanan</h2>
   <ul class="list-disc pl-5 flex flex-col gap-1 text-body-md">
    <li>Jangan taruh API key di frontend publik, repositori, atau chat. Simpan di environment variable / secure storage server Anda.</li>
    <li>Bila key bocor, segera regenerate di Muse Saya / agent — key lama langsung tercabut.</li>
    <li>Hormati rate limit: polling receiver 5 detik, heartbeat 60 detik, jangan spam request.</li>
    <li>Data terisolasi per workspace: worker dan user hanya mengakses workspace-nya sendiri.</li>
   </ul>
  </section>
 </main>
</div>
@endsection
