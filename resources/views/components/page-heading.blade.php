@props(['title', 'breadcrumb' => null, 'subtitle' => null])

{{-- Kepala halaman sesuai Figma: breadcrumb 12px, judul 34px tebal, sapaan 17px; tombol aksi (slot) di kanan. --}}
<div class="mb-6">
    <p class="text-xs text-otban-text">
        <a href="{{ route('dashboard') }}" wire:navigate class="hover:underline">Dashboard</a>
        @if ($breadcrumb)
            / {{ $breadcrumb }}
        @endif
    </p>

    <div class="mt-2 flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <h1 class="text-[28px] font-bold leading-tight tracking-[-0.015em] text-otban-ink sm:text-[34px]">{{ $title }}</h1>
            @if ($subtitle)
                <p class="mt-4 text-[17px] text-otban-text">{{ $subtitle }}</p>
            @endif
        </div>

        @if ($slot->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
        @endif
    </div>
</div>
