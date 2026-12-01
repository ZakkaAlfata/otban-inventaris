@props(['warna' => 'hijau'])

{{-- Badge pil umum (kondisi, status inventaris, status akun). Warna dari Figma. --}}
<span {{ $attributes->class([
    'inline-flex h-[23px] items-center whitespace-nowrap rounded-full px-2.5 text-xs font-semibold',
    match ($warna) {
        'hijau' => 'bg-[#dcfce7] text-[#15803d]',
        'merah' => 'bg-[#fee2e2] text-[#b91c1c]',
        'kuning' => 'bg-[#fef3c7] text-[#b45309]',
        'biru' => 'bg-[#dbeafe] text-[#1d4ed8]',
        'ungu' => 'bg-[#ede9fe] text-[#6d28d9]',
        default => 'bg-[#f1f5f9] text-[#475569]',
    },
]) }}>{{ $slot }}</span>
