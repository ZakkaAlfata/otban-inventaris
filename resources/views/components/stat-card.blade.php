@props(['value', 'label', 'color' => '#1e3a8a', 'ringkas' => false])

{{-- Kartu ringkasan sesuai Figma: gradasi lembut, aksen 4px di kiri, ornamen lingkaran di kanan atas.
     Varian "ringkas" (Figma 15 Laporan): tinggi 100px, label di atas angka. --}}
<div {{ $attributes->class(['relative overflow-hidden rounded-[12px] border border-otban-line shadow-otban-card', 'h-[116px]' => ! $ringkas, 'h-[100px]' => $ringkas]) }}
     style="background-image: linear-gradient(151.6deg, #fff 0%, #fff 39.3%, color-mix(in srgb, {{ $color }} 7%, transparent) 71.4%);">
    <span class="absolute inset-y-0 start-0 w-1" style="background-color: {{ $color }}" aria-hidden="true"></span>

    <span class="absolute end-4 top-4 flex size-9 items-center justify-center rounded-full" style="background-color: color-mix(in srgb, {{ $color }} 14%, transparent)" aria-hidden="true">
        <span class="size-3 rounded-full" style="background-color: {{ $color }}"></span>
    </span>

    @if ($ringkas)
        <div class="ps-[18px] pt-[22px] text-[13px] text-otban-text">{{ $label }}</div>
        <div class="mt-1.5 ps-[18px] text-[28px] font-bold leading-[34px] tracking-[-0.015em]" style="color: {{ $color }}">{{ $value }}</div>
    @else
        <div class="ps-5 pt-[9px] text-[30px] font-bold leading-[36px] tracking-[-0.015em]" style="color: {{ $color }}">{{ $value }}</div>
        <div class="mt-[18px] ps-5 text-[15px] text-otban-text">{{ $label }}</div>
    @endif
</div>
