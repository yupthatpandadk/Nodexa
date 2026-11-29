<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($icon)
        @case('overview') <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/> @break
        @case('server') <rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6.5h.01M7 17.5h.01M15 6.5h3M15 17.5h3"/> @break
        @case('cloud') <path d="M7 18a4 4 0 0 1-.8-7.9A6 6 0 0 1 18 11a3.5 3.5 0 0 1-.5 7H7Z"/> @break
        @case('key') <path d="m14 10 7 7-2 2-2-2-2 2-4-4a6 6 0 1 1 3-5Z"/><path d="M8 9h.01"/> @break
        @case('invoice') <path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6M9 16h6"/> @break
        @case('wallet') <path d="M20 8V6a2 2 0 0 0-2-2H6a3 3 0 0 0 0 6h14M3 7v11a2 2 0 0 0 2 2h15v-4"/><path d="M22 10v6h-5a3 3 0 0 1 0-6zM17 13h.01"/> @break
        @case('support') <path d="M3 14v-2a9 9 0 0 1 18 0v2M21 16v1a4 4 0 0 1-4 4h-3"/><rect x="3" y="12" width="4" height="6" rx="1.5"/><rect x="17" y="12" width="4" height="6" rx="1.5"/> @break
        @case('profile') <circle cx="12" cy="8" r="3.5"/><path d="M5 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2"/> @break
        @case('hub') <path d="M12 3 3 8l9 5 9-5-9-5ZM3 12l9 5 9-5M3 16l9 5 9-5"/> @break
        @case('panel') <rect x="3" y="4" width="18" height="16" rx="2"/><path d="m7 9 3 3-3 3m6 0h4"/> @break
        @case('plus') <path d="M12 5v14M5 12h14"/> @break
        @case('cart') <path d="M3 4h2l2 11h12l2-8H6"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/> @break
        @case('arrow') <path d="M5 12h14m-6-6 6 6-6 6"/> @break
        @case('menu') <path d="M4 6h16M4 12h16M4 18h16"/> @break
        @case('list') <path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/> @break
        @case('logout') <path d="M10 4H4v16h6m-1-8h12m-4-4 4 4-4 4"/> @break
    @endswitch
</svg>
