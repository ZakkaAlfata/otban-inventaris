@props(['status', 'singkat' => false])

{{-- Badge pil status peminjaman. Warna mengikuti Figma (Menunggu, Disetujui, Selesai, Ditolak, Dipinjam). --}}
@php
    $warna = match ($status) {
        \App\Enums\StatusPeminjaman::Menunggu => 'bg-[#fef3c7] text-[#b45309]',
        \App\Enums\StatusPeminjaman::Disetujui => 'bg-[#dbeafe] text-[#1d4ed8]',
        \App\Enums\StatusPeminjaman::Selesai => 'bg-[#dcfce7] text-[#15803d]',
        \App\Enums\StatusPeminjaman::Ditolak => 'bg-[#fee2e2] text-[#b91c1c]',
        \App\Enums\StatusPeminjaman::SedangDipinjam => 'bg-[#ede9fe] text-[#6d28d9]',
        \App\Enums\StatusPeminjaman::Terlambat => 'bg-[#fee2e2] text-[#b91c1c]',
        \App\Enums\StatusPeminjaman::Dibatalkan => 'bg-[#f1f5f9] text-[#475569]',
    };
@endphp

<span {{ $attributes->class(['inline-flex h-[23px] items-center whitespace-nowrap rounded-full px-2.5 text-xs font-semibold', $warna]) }}>
    {{ $singkat ? $status->labelSingkat() : $status->label() }}
</span>
