@props(['href', 'icon', 'active' => false, 'badge' => null])

{{-- Item menu sidebar sesuai Figma: aktif = latar putih 10% + indikator emas di kiri. --}}
<a
    href="{{ $href }}"
    wire:navigate
    @if ($active) aria-current="page" @endif
    @class([
        'relative flex h-[39px] items-center gap-3 rounded-[10px] px-3 text-[13px] transition-colors',
        'bg-white/10 font-semibold text-white' => $active,
        'text-otban-nav hover:bg-white/5 hover:text-white' => ! $active,
    ])
>
    @if ($active)
        <span class="absolute start-0 top-2 h-[23px] w-[3px] rounded-[2px] bg-otban-gold" aria-hidden="true"></span>
    @endif

    <flux:icon :name="$icon" variant="outline" class="size-[18px] shrink-0" />
    <span class="flex-1 truncate">{{ $slot }}</span>

    @if ($badge)
        <span class="rounded-full bg-otban-gold px-1.5 text-[11px] font-semibold leading-[18px] text-otban-ink">{{ $badge }}</span>
    @endif
</a>
