{{-- Avatar with initials fallback. Original file is served as-is
     (animated WebP/GIF keep moving). Fixed-size round wrapper with
     inline dimensions so SPA-injected markup is round immediately,
     before Tailwind CDN generates the utility classes. Usage:
     @include('partials.avatar', ['url' => $user->avatar_url, 'initials' => $user->initials,
        'alt' => $user->name, 'class' => 'w-10 h-10 text-label-lg',
        'user_id' => $user->id, 'state' => $user->avatar_state])
     user_id tags the avatar for realtime avatar-state swaps. --}}
@php
    $avatarClass = $class ?? 'w-10 h-10 text-label-lg';
    preg_match('/\bw-(\d+(?:\.\d+)?)\b/', $avatarClass, $wm);
    preg_match('/\bh-(\d+(?:\.\d+)?)\b/', $avatarClass, $hm);
    $avatarW = isset($wm[1]) ? (float) $wm[1] * 4 : 40;
    $avatarH = isset($hm[1]) ? (float) $hm[1] * 4 : $avatarW;
@endphp
<span data-avatar @if(!empty($user_id)) data-user-avatar-id="{{ $user_id }}" data-avatar-state="{{ $state ?? 'idle' }}" @endif class="{{ $avatarClass }} rounded-full {{ $tone ?? 'bg-light-secondary-container text-light-on-secondary-container' }} flex items-center justify-center font-headline shrink-0 overflow-hidden relative"
      style="width:{{ $avatarW }}px;height:{{ $avatarH }}px;aspect-ratio:1/1;border-radius:9999px;overflow:hidden;flex:none">
  <span data-avatar-initials aria-hidden="true">{{ $initials ?? 'FL' }}</span>
  @if(!empty($url))
    <img src="{{ $url }}" alt="{{ $alt ?? '' }}" loading="lazy" decoding="async"
         class="absolute inset-0 w-full h-full object-cover"
         style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:9999px"
         onerror="this.remove()">
  @endif
</span>
