@switch($icon)
    @case('patients')<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm7-8a4 4 0 0 1 0 8m6 10v-2a4 4 0 0 0-3-3.87"/></svg>@break
    @case('bed')<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4v16M3 16h18v4M6 13V8h5a3 3 0 0 1 3 3v2m0-3h4a3 3 0 0 1 3 3v3M6 16v-3h15"/></svg>@break
    @case('wallet')<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h15a2 2 0 0 1 2 2v12H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h13m-2 8h6v5h-6a2.5 2.5 0 0 1 0-5Z"/></svg>@break
    @default<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3v18h18M7 16l4-5 3 3 6-8"/></svg>
@endswitch
