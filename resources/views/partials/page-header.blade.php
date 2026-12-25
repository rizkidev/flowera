<header class="rounded-2xl bg-light-surface-container-lowest border border-light-outline-variant/70 shadow-sm px-gutter-lg py-gutter-lg flex flex-col gap-gutter-md sm:flex-row sm:items-center sm:justify-between">
 <div class="flex items-start gap-gutter-md min-w-0">
  <img src="{{ asset('images/icon.png') }}" alt="Logo FlowEra" class="w-11 h-11 shrink-0 object-contain">
  <div class="min-w-0">
   <h1 class="font-headline text-headline-lg break-words">{{ $title }}</h1>
   @if(!empty($subtitle))<p class="text-body-md text-light-on-surface-variant mt-1">{{ $subtitle }}</p>@endif
  </div>
 </div>
 <a href="{{ $backUrl ?? route('chat.index') }}" class="inline-flex shrink-0 items-center justify-center gap-1 px-4 py-2.5 rounded-full border border-light-outline-variant text-label-md hover:bg-light-surface-container transition-colors">
  <span class="material-symbols-outlined text-[18px]">arrow_back</span>{{ $backLabel ?? 'Kembali ke Chat' }}
 </a>
</header>
