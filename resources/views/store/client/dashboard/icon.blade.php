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
        @case('arrow') <path d="M5 12h14m-6-6 6 6-6 6"/> @break
        @case('menu') <path d="M4 6h16M4 12h16M4 18h16"/> @break
        @case('list') <path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/> @break
        @case('logout') <path d="M10 4H4v16h6m-1-8h12m-4-4 4 4-4 4"/> @break
        @case('shield') <path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.4 7.5 9.5 4.3-1.1 7.5-4.9 7.5-9.5V6L12 3Z"/> @break
        @case('shield-check') <path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.4 7.5 9.5 4.3-1.1 7.5-4.9 7.5-9.5V6L12 3Z"/><path d="m8.8 12 2.2 2.2 4.3-4.4"/> @break
        @case('lock') <rect x="4.5" y="10.5" width="15" height="10" rx="2"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3M12 15v2"/> @break
        @case('mail') <rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6.5 8.5 6.5 8.5-6.5"/> @break
        @case('globe') <circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/> @break
        @case('calendar') <rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/> @break
        @case('check') <path d="m5 12.5 4.5 4.5L19 7.5"/> @break
        @case('alert') <path d="M12 3.5 2.5 20h19L12 3.5Z"/><path d="M12 10v4.5M12 17.5h.01"/> @break
        @case('code') <path d="m8 8-4 4 4 4m8-8 4 4-4 4M13.5 5l-3 14"/> @break
        @case('activity') <path d="M3 12h4l3-8 4 16 3-8h4"/> @break
        @case('chat') <path d="M20 15a2 2 0 0 1-2 2H8l-4 4V6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2z"/><path d="M9 10.5h.01M12 10.5h.01M15 10.5h.01"/> @break
        @case('external') <path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/> @break
        @case('chevron') <path d="m6 9 6 6 6-6"/> @break
        @case('megaphone') <path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1ZM15 9a3 3 0 0 1 0 6M18 6a7 7 0 0 1 0 12"/> @break
        @case('clock') <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/> @break
        @case('contacts') <circle cx="9" cy="8" r="3.5"/><path d="M2.5 20v-1.5A4.5 4.5 0 0 1 7 14h4a4.5 4.5 0 0 1 4.5 4.5V20M16 4.5a3.5 3.5 0 0 1 0 7M19 14a4.5 4.5 0 0 1 2.5 4V20"/> @break
        @case('download') <path d="M12 4v11m0 0-4-4m4 4 4-4M5 20h14"/> @break
        @case('card') <rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h3"/> @break
        @case('quote') <path d="M6 3h8l4 4v14H6zM14 3v5h4M9 13h6M9 17h4"/><path d="M9 9h2"/> @break
        @case('search') <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/> @break
        @case('camera') <path d="M4 8a2 2 0 0 1 2-2h2l1.5-2h5L16 6h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/><circle cx="12" cy="13" r="3.5"/> @break
    @endswitch
</svg>
