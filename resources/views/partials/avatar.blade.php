{{-- Avatar with initials fallback. Original file is served as-is
     (animated WebP/GIF keep moving). Usage:
     @include('partials.avatar', ['url' => $user->avatar_url, 'initials' => $user->initials,
        'alt' => $user->name, 'class' => 'w-10 h-10 text-label-lg']) --}}
<span data-avatar class="{{ $class ?? 'w-10 h-10 text-label-lg' }} rounded-full {{ $tone ?? 'bg-light-secondary-container text-light-on-secondary-container' }} flex items-center justify-center font-headline shrink-0 overflow-hidden relative">
  <span data-avatar-initials aria-hidden="true">{{ $initials ?? 'FL' }}</span>
  @if(!empty($url))
    <img src="{{ $url }}" alt="{{ $alt ?? '' }}" loading="lazy" decoding="async"
         class="absolute inset-0 w-full h-full object-cover"
         onerror="this.remove()">
  @endif
</span>
