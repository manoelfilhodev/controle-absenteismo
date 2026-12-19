@props(['name'])
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" {{ $attributes->class(['icon']) }}>
@switch($name)
    @case('dashboard') <rect x="3" y="3" width="7" height="7" rx="1.25"/><rect x="14" y="3" width="7" height="7" rx="1.25"/><rect x="3" y="14" width="7" height="7" rx="1.25"/><rect x="14" y="14" width="7" height="7" rx="1.25"/> @break
    @case('clipboard') <rect x="5" y="5" width="14" height="16" rx="2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/> @break
    @case('settings') <path d="M4 7h16M4 17h16"/><circle cx="9" cy="7" r="2.5" class="icon-knob"/><circle cx="15" cy="17" r="2.5" class="icon-knob"/> @break
    @case('logout') <path d="M10 5H5v14h5m5-3 4-4-4-4m4 4H9"/> @break
    @case('sheet') <path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6m-6 4h6"/> @break
    @case('users') <circle cx="9" cy="8" r="3"/><path d="M3 20v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2m3-6a4 4 0 0 1 3 4v2M16 5a3 3 0 0 1 0 6"/> @break
    @case('mail') <rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/> @break
    @case('upload') <path d="M12 15V3m-4 4 4-4 4 4M4 15v5h16v-5"/> @break
    @case('download') <path d="M12 3v12m-4-4 4 4 4-4M4 16v4h16v-4"/> @break
    @case('search') <circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 4 4"/> @break
    @case('save') <path d="m5 12 4 4L19 6"/> @break
    @case('alert') <circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 4h.01"/> @break
    @case('medical') <path d="M9 4h6v5h5v6h-5v5H9v-5H4V9h5z"/> @break
    @case('calendar') <rect x="4" y="6" width="16" height="15" rx="2"/><path d="M8 3v6m8-6v6M4 11h16"/> @break
@endswitch
</svg>
