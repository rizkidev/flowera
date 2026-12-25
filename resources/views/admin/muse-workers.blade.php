@extends('layouts.app')
@section('title', 'FlowEra — Pekerja Muse')

@section('content')
<div class="min-h-screen w-full grid grid-cols-1 lg:grid-cols-[64px_1fr] bg-light-surface dark:bg-dark-surface pb-16 lg:pb-0">
  @include('partials.nav-rail')

  <main class="px-gutter-lg lg:px-gutter-xl py-gutter-xl max-w-7xl w-full mx-auto flex flex-col gap-gutter-xl">
    <header class="flex flex-col sm:flex-row sm:items-center justify-between gap-gutter-md">
      <div>
        <h1 class="font-headline text-headline-lg text-light-on-surface dark:text-dark-on-surface">Pekerja Muse</h1>
        <p class="text-body-md text-light-on-surface-variant">Setujui pendaftaran pekerja Muse baru, kelola conversation tugas, dan atur token laporan.</p>
      </div>
      <div class="flex flex-wrap items-center gap-gutter-sm">
        <button type="button" onclick="document.getElementById('pairing-modal').removeAttribute('hidden')"
                class="inline-flex items-center gap-gutter-xs px-gutter-lg py-gutter-md rounded-full bg-light-primary text-light-on-primary hover:bg-light-primary-container transition-colors cursor-pointer">
          <span class="material-symbols-outlined text-[18px]">qr_code</span>
          <span class="font-body text-label-lg">Hubungkan Muse</span>
        </button>
        <a href="{{ route('admin.users') }}" class="inline-flex items-center gap-gutter-xs px-gutter-lg py-gutter-md rounded-full bg-light-secondary-container text-light-on-secondary-container hover:bg-light-surface-variant transition-colors">
          <span class="material-symbols-outlined text-[18px]">admin_panel_settings</span>
          <span class="font-body text-label-lg">Kontrol User</span>
        </a>
        <a href="{{ route('token-tracker.index') }}" class="inline-flex items-center gap-gutter-xs px-gutter-lg py-gutter-md rounded-full bg-light-surface-container text-light-on-surface hover:bg-light-surface-container-high transition-colors">
          <span class="material-symbols-outlined text-[18px]">token</span>
          <span class="font-body text-label-lg">Token Tracker</span>
        </a>
      </div>
    </header>

    @if(!empty($status))
      <div class="p-gutter-lg rounded-xl bg-success-container text-on-success-container border border-success/30">{{ $status }}</div>
    @endif
    @if($errors->any())
      <div class="p-gutter-lg rounded-xl bg-error-container text-on-error-container border border-error/30">{{ $errors->first() }}</div>
    @endif

    {{-- Hasil rekrutmen: API key sekali tampil DULUAN (langkah 1), prompt
         bersih tanpa key sesudahnya (langkah 2). Panel ini dipulihkan dari
         sessionStorage perangkat admin bila pindah halaman dalam sesi yang
         sama, dan hanya hilang bila ditutup secara sadar. API key mentah
         tidak pernah disimpan di database/log. --}}
    <section id="recruitment-result" @if(!($newWorkerToken ?? null) && !($pairingPrompt ?? null)) hidden @endif
             data-worker-name="{{ $newWorkerName ?? '' }}"
             class="p-gutter-lg rounded-xl bg-success-container text-on-success-container border-2 border-success/50 flex flex-col gap-gutter-md">
      <div class="flex items-start justify-between gap-2">
        <div class="flex items-center gap-2 font-semibold">
          <span class="material-symbols-outlined text-[22px]">how_to_reg</span>
          <span>Hasil Rekrutmen<span id="recruitment-worker-name">@if($newWorkerName ?? null) — {{ $newWorkerName }}@endif</span></span>
        </div>
        <button type="button" id="recruitment-close"
                class="px-gutter-md py-1.5 rounded-full bg-light-surface-container text-light-on-surface text-label-md cursor-pointer shrink-0">Tutup</button>
      </div>

      <div id="recruitment-key-block" @if(!($newWorkerToken ?? null)) hidden @endif class="flex flex-col gap-2">
        <p class="font-semibold">1. Salin API Key ke kartu aman Muse (tampil sekali)</p>
        <p class="text-body-sm">API key ini hanya tampil sekali. Masukkan ke kartu penyimpanan aman akun Muse baru, jangan kirim lewat chat. Panel ini tetap tampil selama sesi ini sampai Bapak menutupnya; setelah ditutup, API key tidak dapat dilihat lagi dan harus generate ulang.</p>
        <code id="once-api-key" class="px-3 py-3 rounded-lg bg-white/90 text-black font-mono text-body-md break-all select-all">{{ $newWorkerToken ?? '' }}</code>
        <button type="button" id="copy-api-key"
                class="self-start px-gutter-lg py-2.5 rounded-full bg-success text-on-success text-label-lg font-semibold cursor-pointer">Salin API Key</button>
      </div>

      <div id="recruitment-prompt-block" @if(!($pairingPrompt ?? null)) hidden @endif class="flex flex-col gap-2">
        <p class="font-semibold">2. Salin Prompt Koneksi (sudah termasuk koneksi token)</p>
        <p class="text-body-sm">Satu prompt ini sudah termasuk secure credential card, token report, heartbeat, dan listener. API key tidak ada di dalam prompt.</p>
        <textarea id="pairing-prompt-box" rows="8" readonly class="w-full p-3 rounded-lg bg-white/85 text-black font-mono text-body-sm border border-success/20">{{ $pairingPrompt ?? '' }}</textarea>
        <button type="button" id="copy-prompt"
                class="self-start px-gutter-lg py-2.5 rounded-full bg-info text-on-info text-label-lg font-semibold cursor-pointer">Salin Prompt</button>
      </div>
      <div class="rounded-lg bg-white/60 p-gutter-md text-body-sm"><p class="font-semibold">3. Tempel prompt ke Muse baru</p><p>Kirim prompt ke akun Muse pekerja, lalu isi API key saat kartu aman muncul.</p><p class="font-semibold mt-3">4. Tes chat</p><p>Kirim pesan tes di chat pribadi/grup dan pastikan Muse membalas serta token report masuk.</p></div>
    </section>

    <div class="w-full overflow-x-auto rounded-lg border border-light-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container">
      <table class="w-full text-left border-collapse">
        <thead class="bg-light-surface-container-low dark:bg-dark-surface-container-high border-b border-light-outline-variant">
          <tr>
            <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Pekerja &amp; Jabatan</th>
            <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">User FlowEra</th>
            <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Conversation Tugas</th>
            <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Status</th>
            <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Terakhir Aktif</th>
            <th class="px-gutter-lg py-gutter-md text-right text-label-md text-light-on-surface-variant">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-light-outline-variant/60">
          @forelse($workers as $w)
            <tr class="hover:bg-light-surface-container-low/50">
              <td class="px-gutter-lg py-gutter-md">
                <p class="text-body-md font-semibold">{{ $w->name }}</p>
                <p class="text-body-sm text-light-on-surface-variant">{{ $w->role }} • {{ $w->account_label }}</p>
              </td>
              <td class="px-gutter-lg py-gutter-md text-body-sm tabular-nums">
                #{{ $w->flowera_user_id }} ({{ $w->user?->name ?? '-' }})
              </td>
              <td class="px-gutter-lg py-gutter-md">
                <div class="flex flex-wrap gap-1">
                  @foreach($w->conversations as $c)
                    <span class="px-2 py-0.5 rounded bg-light-surface-container text-label-sm">
                      #{{ $c->id }} {{ $c->name ?? 'Private' }}
                    </span>
                  @endforeach
                </div>
              </td>
              <td class="px-gutter-lg py-gutter-md">
                @if($w->status === 'approved')
                  <span class="px-gutter-sm py-1 rounded-full bg-success-container text-on-success-container text-label-md">Approved</span>
                @elseif($w->status === 'pending')
                  <span class="px-gutter-sm py-1 rounded-full bg-warning-container text-on-warning-container text-label-md">Pending</span>
                @elseif($w->status === 'disabled')
                  <span class="px-gutter-sm py-1 rounded-full bg-light-surface-container text-light-on-surface-variant text-label-md">Disabled</span>
                @else
                  <span class="px-gutter-sm py-1 rounded-full bg-light-error-container text-light-on-error-container text-label-md">Rejected</span>
                @endif
              </td>
              <td class="px-gutter-lg py-gutter-md text-body-sm text-light-on-surface-variant tabular-nums">
                {{ $w->last_seen_at ? $w->last_seen_at->diffForHumans() : 'Belum ada laporan' }}
              </td>
              <td class="px-gutter-lg py-gutter-md text-right">
                <div class="inline-flex flex-wrap items-center gap-1 justify-end">
                  @if($w->status === 'pending')
                    <form method="POST" action="{{ route('admin.muse-workers.approve', $w) }}">
                      @csrf
                      <button type="submit" class="px-3 py-1 rounded-full bg-light-primary text-light-on-primary text-label-md cursor-pointer">Setujui</button>
                    </form>
                    <form method="POST" action="{{ route('admin.muse-workers.reject', $w) }}">
                      @csrf
                      <button type="submit" class="px-3 py-1 rounded-full bg-light-error-container text-light-on-error-container text-label-md cursor-pointer">Tolak</button>
                    </form>
                  @elseif($w->status === 'approved')
                    <form method="POST" action="{{ route('admin.muse-workers.regenerate-token', $w) }}" onsubmit="return confirm('Buat ulang API key & prompt untuk {{ $w->name }}? API key lama akan langsung tidak berlaku.')">
                      @csrf
                      <button type="submit" class="px-3 py-1 rounded-full bg-light-secondary-container text-light-on-secondary-container text-label-md cursor-pointer">Generate Prompt Ulang</button>
                    </form>
                    <form method="POST" action="{{ route('admin.muse-workers.disable', $w) }}">
                      @csrf
                      <button type="submit" class="px-3 py-1 rounded-full bg-light-error-container text-light-on-error-container text-label-md cursor-pointer">Nonaktifkan</button>
                    </form>
                  @else
                    <form method="POST" action="{{ route('admin.muse-workers.enable', $w) }}">
                      @csrf
                      <button type="submit" class="px-3 py-1 rounded-full bg-success-container text-on-success-container text-label-md cursor-pointer">Aktifkan</button>
                    </form>
                  @endif
                </div>
              </td>
            </tr>
          @empty
            <tr><td colspan="6" class="p-gutter-xl text-center text-body-md text-light-on-surface-variant">Belum ada pekerja Muse terdaftar.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>

    <!-- Chat Pribadi Antar-Pekerja Muse -->
    <section class="flex flex-col gap-gutter-md">
      <h2 class="font-headline text-headline-sm">Chat Pribadi Antar-Pekerja Muse</h2>
      <div class="w-full overflow-x-auto rounded-lg border border-light-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container">
        <table class="w-full text-left border-collapse">
          <thead class="bg-light-surface-container-low dark:bg-dark-surface-container-high border-b border-light-outline-variant">
            <tr>
              <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Conversation</th>
              <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Pasangan Pekerja</th>
              <th class="px-gutter-lg py-gutter-md text-right text-label-md text-light-on-surface-variant">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-light-outline-variant/60">
            @forelse($peerPairs as $pair)
              <tr>
                <td class="px-gutter-lg py-gutter-md text-body-sm font-mono">#{{ $pair->id }}</td>
                <td class="px-gutter-lg py-gutter-md text-body-md font-semibold">
                  {{ $pair->participants->pluck('name')->join(' ↔ ') }}
                </td>
                <td class="px-gutter-lg py-gutter-md text-right">
                  <div class="inline-flex items-center gap-2 justify-end">
                    <a href="{{ route('chat.show', $pair) }}" class="px-3 py-1 rounded-full bg-light-secondary-container text-light-on-secondary-container text-label-md">Buka Chat</a>
                    <form method="POST" action="{{ route('admin.muse-workers.pairs.disable', $pair) }}" onsubmit="return confirm('Nonaktifkan akses chat antar-pekerja ini?')">
                      @csrf
                      <button type="submit" class="px-3 py-1 rounded-full bg-light-error-container text-light-on-error-container text-label-md cursor-pointer">Nonaktifkan</button>
                    </form>
                  </div>
                </td>
              </tr>
            @empty
              <tr><td colspan="3" class="p-gutter-lg text-center text-body-sm text-light-on-surface-variant">Belum ada conversation pribadi antar-pekerja.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </section>
  </main>
</div>

<!-- Modal: Hubungkan Muse (Pairing) -->
<div id="pairing-modal" hidden class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-gutter-lg">
  <form method="POST" action="{{ route('admin.muse-workers.pairing') }}" class="w-full max-w-lg bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant shadow-xl p-gutter-xl flex flex-col gap-gutter-md max-h-[90vh] overflow-y-auto">
    @csrf
    <div class="flex items-center justify-between">
      <h2 class="font-headline text-headline-sm">Hubungkan Akun Muse</h2>
      <button type="button" onclick="document.getElementById('pairing-modal').setAttribute('hidden','')" class="cursor-pointer">
        <span class="material-symbols-outlined text-[20px]">close</span>
      </button>
    </div>
    <input type="text" name="name" required placeholder="Nama pekerja (mis. Citra Marketing)" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-sm">
      <input type="text" name="role" required placeholder="Peran / Divisi" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
    </div>
    <input type="text" name="task_description" placeholder="Deskripsi tugas (opsional)" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
    <div>
      <p class="text-label-md mb-1">Pilih Conversation Tugas:</p>
      <div class="max-h-44 overflow-y-auto border border-light-outline-variant/60 rounded-lg divide-y divide-light-outline-variant/40">
        @foreach($conversations as $conv)
          <label class="px-3 py-2 flex items-center justify-between text-body-sm cursor-pointer hover:bg-light-surface-container-low">
            <span>#{{ $conv->id }} — {{ $conv->name ?? 'Obrolan Pribadi' }}</span>
            <input type="checkbox" name="conversation_ids[]" value="{{ $conv->id }}" class="rounded border-light-outline-variant text-light-primary">
          </label>
        @endforeach
      </div>
    </div>
    @error('name')<p class="text-body-sm text-error">{{ $message }}</p>@enderror
    <label class="flex items-start gap-2 text-body-sm text-warning cursor-pointer">
      <input type="checkbox" name="confirm_rotate" value="1" class="mt-0.5">
      <span>Saya paham: bila nama pekerja sudah ada, Generate akan merotasi API key dan pekerja lama langsung berhenti sampai API key baru dimasukkan ke kartu amannya.</span>
    </label>
    <button type="submit" class="px-gutter-xl py-gutter-sm rounded-full bg-light-primary text-light-on-primary text-label-lg cursor-pointer">Generate Prompt &amp; API Key</button>
  </form>
</div>

<script data-spa-exec>
(function () {
  var panel = document.getElementById('recruitment-result');
  if (!panel) return;
  var keyEl = document.getElementById('once-api-key');
  var promptEl = document.getElementById('pairing-prompt-box');
  var keyBlock = document.getElementById('recruitment-key-block');
  var promptBlock = document.getElementById('recruitment-prompt-block');
  var nameEl = document.getElementById('recruitment-worker-name');
  // Session-scoped only (tab session), per admin user; never sent back to
  // the server and never written to localStorage/database/logs.
  var STORAGE_KEY = 'flowera_recruitment_once_{{ auth()->id() }}';

  function show(name, key, prompt) {
    if (name) nameEl.textContent = ' — ' + name;
    if (key) { keyEl.textContent = key; keyBlock.hidden = false; }
    if (prompt) { promptEl.value = prompt; promptBlock.hidden = false; }
    panel.hidden = false;
  }

  var serverKey = (keyEl.textContent || '').trim();
  var serverPrompt = promptEl.value || '';
  if (serverKey || serverPrompt) {
    // Fresh result from Generate/approve/enable/regenerate: keep it visible
    // for this session until the admin consciously closes the panel, even
    // if they navigate away (SPA or full load) and come back.
    try {
      sessionStorage.setItem(STORAGE_KEY, JSON.stringify({
        name: panel.dataset.workerName || '',
        key: serverKey,
        prompt: serverPrompt
      }));
    } catch (e) {}
    panel.scrollIntoView({ block: 'start' });
  } else {
    try {
      var saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || 'null');
      if (saved && (saved.key || saved.prompt)) show(saved.name, saved.key, saved.prompt);
    } catch (e) {}
  }

  function copyText(text, btn, doneLabel) {
    var done = function () {
      var old = btn.textContent;
      btn.textContent = doneLabel;
      setTimeout(function () { btn.textContent = old; }, 2000);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () { fallback(); });
    } else { fallback(); }
    function fallback() {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); done(); } catch (e) {}
      ta.remove();
    }
  }

  document.getElementById('copy-api-key').addEventListener('click', function () {
    copyText((keyEl.textContent || '').trim(), this, 'API Key Disalin!');
  });
  document.getElementById('copy-prompt').addEventListener('click', function () {
    copyText(promptEl.value || '', this, 'Prompt Disalin!');
  });
  document.getElementById('recruitment-close').addEventListener('click', function () {
    if (!confirm('Tutup panel hasil rekrutmen? API key tidak dapat dilihat lagi setelah ditutup dan harus generate ulang bila belum dimasukkan ke kartu penyimpanan aman akun Muse baru.')) return;
    try { sessionStorage.removeItem(STORAGE_KEY); } catch (e) {}
    keyEl.textContent = '';
    promptEl.value = '';
    panel.hidden = true;
  });
})();
</script>
@endsection
