@extends('layouts.app')
@section('title', 'FlowEra — Token Tracker')

@section('content')
<div class="min-h-screen w-full grid grid-cols-1 lg:grid-cols-[64px_1fr] bg-light-surface dark:bg-dark-surface pb-16 lg:pb-0">
  @include('partials.nav-rail')

  <main class="px-gutter-lg lg:px-gutter-xl py-gutter-xl max-w-7xl w-full mx-auto flex flex-col gap-gutter-xl">
    <header class="flex flex-col sm:flex-row sm:items-center justify-between gap-gutter-md">
      <div>
        <h1 class="font-headline text-headline-lg text-light-on-surface dark:text-dark-on-surface">Token Tracker Muse</h1>
        <p class="text-body-md text-light-on-surface-variant">Pantau pemakaian kuota mingguan dan token tambahan setiap pekerja AI secara real-time.</p>
      </div>
      @if($isAdmin ?? false)
      <button type="button" onclick="document.getElementById('manual-token-modal').removeAttribute('hidden')"
              class="inline-flex items-center justify-center gap-gutter-sm px-gutter-lg py-gutter-md rounded-full bg-light-primary text-light-on-primary hover:bg-light-primary-container transition-colors cursor-pointer shrink-0">
        <span class="material-symbols-outlined text-[20px]">add</span>
        <span class="font-body text-label-lg">Input Laporan Manual</span>
      </button>
      @endif
    </header>

    <!-- API Endpoint Info -->
    <section class="p-gutter-md rounded-xl bg-light-surface-container-low dark:bg-dark-surface-container border border-light-outline-variant/60 flex flex-col sm:flex-row sm:items-center justify-between gap-gutter-sm text-body-sm">
      <div>
        <span class="font-semibold text-light-on-surface dark:text-dark-on-surface">Endpoint API Laporan Token:</span>
        <code class="font-mono text-light-primary ml-1 select-all">POST {{ url('/api/token-tracker/report') }}</code>
        <span class="text-light-on-surface-variant ml-1">(Header: <code class="font-mono">Authorization: Bearer &lt;TOKEN_PEKERJA&gt;</code>)</span>
      </div>
      <div>
        <span class="font-semibold text-light-on-surface dark:text-dark-on-surface">Daftar Pekerja:</span>
        <code class="font-mono text-light-primary ml-1 select-all">POST {{ url('/api/workers/register') }}</code>
      </div>
    </section>

    <!-- Latest Worker Cards -->
    <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-gutter-lg">
      @forelse($latestByWorker as $item)
        @php
          $pct = (float) $item->weekly_used_percent;
          $barColor = $pct >= 90 ? 'bg-light-error' : ($pct >= 70 ? 'bg-warning' : 'bg-success');
          $badgeClass = $pct >= 90 ? 'bg-light-error-container text-light-on-error-container' : ($pct >= 70 ? 'bg-warning-container text-on-warning-container' : 'bg-success-container text-on-success-container');
          $isOverdue = $item->weekly_reset_at && $item->weekly_reset_at->isPast() && $item->reported_at->lt($item->weekly_reset_at);
        @endphp
        <div class="p-gutter-lg rounded-xl bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant/60 flex flex-col gap-gutter-md shadow-sm">
          <div class="flex items-start justify-between gap-2">
            <div>
              <h2 class="font-headline text-title-md text-light-on-surface dark:text-dark-on-surface">{{ $item->worker_name }}</h2>
              <p class="text-body-sm text-light-on-surface-variant">{{ $item->account_label }} • <span class="uppercase font-semibold">{{ $item->plan }}</span></p>
            </div>
            <span class="px-gutter-sm py-0.5 rounded-full text-label-md tabular-nums {{ $badgeClass }}">{{ number_format($pct, 1) }}%</span>
          </div>

          <div>
            <div class="flex items-center justify-between text-body-sm mb-1">
              <span class="text-light-on-surface-variant">Limit Mingguan Terpakai</span>
              <span class="font-semibold tabular-nums">{{ number_format($pct, 1) }}%</span>
            </div>
            <div class="w-full h-2.5 rounded-full bg-light-surface-container overflow-hidden">
              <div class="h-full rounded-full {{ $barColor }}" style="width: {{ min(100, max(0, $pct)) }}%"></div>
            </div>
          </div>

          @if($item->extra_tokens_used_percent !== null)
            @php
              $extraPct = (float) $item->extra_tokens_used_percent;
              $extraBarColor = $extraPct >= 90 ? 'bg-light-error' : ($extraPct >= 70 ? 'bg-warning' : 'bg-success');
            @endphp
            <div>
              <div class="flex items-center justify-between text-body-sm mb-1">
                <span class="text-light-on-surface-variant">Token Tambahan Terpakai</span>
                <span class="font-semibold tabular-nums">{{ number_format($extraPct, 1) }}%</span>
              </div>
              <div class="w-full h-2.5 rounded-full bg-light-surface-container overflow-hidden">
                <div class="h-full rounded-full {{ $extraBarColor }}" style="width: {{ min(100, max(0, $extraPct)) }}%"></div>
              </div>
            </div>
          @endif

          @if($isOverdue)
            <div class="px-3 py-2 rounded-lg bg-warning-container text-on-warning-container text-body-sm flex items-center gap-2">
              <span class="material-symbols-outlined text-[18px] shrink-0">warning</span>
              <span>Jadwal reset sudah lewat, belum ada laporan baru.</span>
            </div>
          @endif

          <div class="grid grid-cols-2 gap-gutter-sm pt-2 border-t border-light-outline-variant/40 text-body-sm">
            <div>
              <p class="text-light-on-surface-variant">Reset Mingguan</p>
              <p class="font-semibold tabular-nums">
                @if($item->weekly_reset_at)
                  {{ $item->weekly_reset_at->format('d M H.i') }}
                  <span class="block text-label-sm text-light-primary">{{ $item->weekly_reset_at->diffForHumans() }}</span>
                @else
                  -
                @endif
              </p>
            </div>
            <div>
              <p class="text-light-on-surface-variant">Token Tambahan</p>
              <p class="font-semibold tabular-nums">
                {{ $item->extra_tokens_used_percent !== null ? number_format($item->extra_tokens_used_percent, 1) . '%' : '-' }}
                @if($item->extra_tokens_left !== null)
                  <span class="block text-label-sm text-light-on-surface-variant">Sisa {{ number_format($item->extra_tokens_left) }}</span>
                @endif
              </p>
            </div>
          </div>

          @if($item->note)
            <p class="text-body-sm text-light-on-surface-variant bg-light-surface-container-low dark:bg-dark-surface-container-high px-3 py-2 rounded-lg">{{ $item->note }}</p>
          @endif

          <p class="text-label-sm text-light-on-surface-variant tabular-nums">Laporan terakhir: {{ $item->reported_at->format('d M Y, H.i') }} WIB</p>
        </div>
      @empty
        <div class="col-span-full p-gutter-xl rounded-xl bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant/60 text-center text-body-md text-light-on-surface-variant">
          Belum ada laporan token. Kirim melalui endpoint API atau klik "Input Laporan Manual".
        </div>
      @endforelse
    </section>

    <!-- History Table -->
    <section class="flex flex-col gap-gutter-md">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-gutter-md">
        <h2 class="font-headline text-headline-sm">Riwayat Laporan Token</h2>
        <form method="GET" action="{{ route('token-tracker.index') }}" class="flex items-center gap-2">
          <select name="worker" onchange="this.form.submit()" class="px-3 py-2 rounded-full bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant text-body-sm">
            <option value="">Semua Pekerja</option>
            @foreach($workers as $w)
              <option value="{{ $w['value'] }}" @selected($workerFilter === $w['value'])>{{ $w['label'] }}</option>
            @endforeach
          </select>
        </form>
      </div>

      <div class="w-full overflow-x-auto rounded-lg border border-light-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container">
        <table class="w-full text-left border-collapse">
          <thead class="bg-light-surface-container-low dark:bg-dark-surface-container-high border-b border-light-outline-variant">
            <tr>
              <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Waktu</th>
              <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Pekerja &amp; Akun</th>
              <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Plan</th>
              <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Mingguan</th>
              <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Extra Token</th>
              <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Catatan</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-light-outline-variant/60">
            @forelse($history as $row)
              <tr class="hover:bg-light-surface-container-low/50">
                <td class="px-gutter-lg py-gutter-md text-body-sm tabular-nums whitespace-nowrap">{{ $row->reported_at->format('d M Y H.i') }}</td>
                <td class="px-gutter-lg py-gutter-md">
                  <p class="text-body-md font-semibold">{{ $row->worker_name }}</p>
                  <p class="text-body-sm text-light-on-surface-variant">{{ $row->account_label }}</p>
                </td>
                <td class="px-gutter-lg py-gutter-md text-body-sm uppercase">{{ $row->plan }}</td>
                <td class="px-gutter-lg py-gutter-md text-body-sm font-semibold tabular-nums">{{ number_format($row->weekly_used_percent, 1) }}%</td>
                <td class="px-gutter-lg py-gutter-md text-body-sm tabular-nums">
                  {{ $row->extra_tokens_used_percent !== null ? number_format($row->extra_tokens_used_percent, 1) . '%' : '-' }}
                  @if($row->extra_tokens_left !== null)
                    <span class="text-light-on-surface-variant">({{ number_format($row->extra_tokens_left) }})</span>
                  @endif
                </td>
                <td class="px-gutter-lg py-gutter-md text-body-sm text-light-on-surface-variant">{{ $row->note ?? '-' }}</td>
              </tr>
            @empty
              <tr><td colspan="6" class="p-gutter-xl text-center text-body-md text-light-on-surface-variant">Belum ada riwayat laporan.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </section>
    <div class="text-body-sm">{{ $history->links() }}</div>
  </main>
</div>

<!-- Modal: Input Manual -->
<div id="manual-token-modal" hidden class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-gutter-lg">
  <form method="POST" action="{{ route('token-tracker.store') }}" class="w-full max-w-lg bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant shadow-xl p-gutter-xl flex flex-col gap-gutter-md max-h-[90vh] overflow-y-auto">
    @csrf
    <div class="flex items-center justify-between">
      <h2 class="font-headline text-headline-sm">Input Laporan Token Manual</h2>
      <button type="button" onclick="document.getElementById('manual-token-modal').setAttribute('hidden','')" class="cursor-pointer">
        <span class="material-symbols-outlined text-[20px]">close</span>
      </button>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-sm">
      <input type="text" name="worker_name" required placeholder="Nama pekerja (mis. Fajar)" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
      <input type="text" name="account_label" required placeholder="Label akun (mis. akun utama)" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-sm">
      <input type="text" name="plan" required value="paid" placeholder="Plan (free / paid)" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
      <input type="number" step="0.01" min="0" max="100" name="weekly_used_percent" required placeholder="% Limit mingguan terpakai" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-sm">
      <label class="flex flex-col gap-1 text-label-sm">
        <span>Tanggal Reset Mingguan</span>
        <input type="datetime-local" name="weekly_reset_at" required class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
      </label>
      <label class="flex flex-col gap-1 text-label-sm">
        <span>% Extra Token Terpakai</span>
        <input type="number" step="0.01" min="0" max="100" name="extra_tokens_used_percent" required placeholder="% Extra Token Terpakai (wajib)" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
      </label>
    </div>
    <input type="number" min="0" name="extra_tokens_left" required placeholder="Sisa extra token (wajib)" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
    <textarea name="note" rows="2" placeholder="Catatan (opsional)" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm"></textarea>
    <button type="submit" class="px-gutter-xl py-gutter-sm rounded-full bg-light-primary text-light-on-primary text-label-lg cursor-pointer">Simpan Laporan</button>
  </form>
</div>
@endsection
