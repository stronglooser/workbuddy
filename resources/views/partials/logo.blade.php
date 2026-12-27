@props(['size' => 34, 'draw' => false])
<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 64 64" role="img" aria-label="workbuddy" class="flex-none {{ $draw ? 'logo-draw' : '' }}">
    <rect width="64" height="64" rx="14" fill="var(--wb-logo-bg)"/>
    <path pathLength="1" d="M12 27 L20 45 L28.5 31 L36 45 L52 16" fill="none" stroke="var(--wb-logo-w)" stroke-width="6.5" stroke-linecap="round" stroke-linejoin="round"/>
    <path pathLength="1" d="M13 53 H38" stroke="var(--wb-logo-line)" stroke-width="3.5" stroke-linecap="round"/>
</svg>
