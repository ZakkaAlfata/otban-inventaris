@use('App\Enums\Peran')
@php
    $notifikasiBelumDibaca = auth()->user()?->unreadNotifications()->count() ?? 0;
    $peran = Peran::aktif();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-otban-page font-sans text-otban-text antialiased" x-data="{ menu: false }">
        {{-- Header (Figma: bar putih 64px, logo + judul + ikon pesan + userPill) --}}
        <header class="fixed inset-x-0 top-0 z-30 flex h-16 items-center gap-3 bg-white px-3.5 shadow-otban-header">
            <button type="button" class="-ms-1 rounded-md p-1.5 text-otban-ink hover:bg-zinc-100 lg:hidden" x-on:click="menu = ! menu" aria-label="Buka menu">
                <flux:icon.bars-3 class="size-6" />
            </button>

            <a href="{{ route('dashboard') }}" wire:navigate class="flex min-w-0 items-center gap-3">
                <img src="{{ asset('images/logo-otban.png') }}" alt="Logo OTBAN III" class="size-[34px] shrink-0 rounded-[8px] object-cover">
                <span class="truncate text-lg font-bold tracking-[-0.015em] text-otban-ink sm:text-2xl lg:text-[30px] lg:leading-9">
                    Sistem Peminjaman Inventaris OTBAN III
                </span>
            </a>

            <div class="ms-auto flex shrink-0 items-center gap-4 lg:me-[34px]">
                <a href="{{ route('notifikasi.index') }}" wire:navigate class="relative p-1 text-otban-text hover:text-otban-link" aria-label="Notifikasi">
                    <flux:icon.envelope variant="outline" class="size-5" />
                    @if ($notifikasiBelumDibaca)
                        <span class="absolute -end-1 -top-1 flex size-4 items-center justify-center rounded-full bg-red-600 text-[10px] font-semibold text-white">{{ $notifikasiBelumDibaca }}</span>
                    @endif
                </a>

                <flux:dropdown position="bottom" align="end">
                    <button type="button" data-test="sidebar-menu-button"
                            class="flex h-9 items-center justify-center gap-2 rounded-[18px] border border-[#e2e8f0] bg-[#f1f5f9] px-4 text-[13px] font-semibold text-otban-text hover:bg-[#e8edf4] sm:w-[270px]">
                        <span class="truncate">{{ $peran->label() }}</span>
                        <flux:icon.chevron-down variant="micro" class="text-otban-muted" />
                    </button>

                    <flux:menu class="min-w-64">
                        <div class="px-2 py-1.5">
                            <div class="truncate text-sm font-semibold text-otban-text">{{ auth()->user()->name }}</div>
                            <div class="truncate text-xs text-otban-muted">{{ auth()->user()->email }}</div>
                        </div>
                        <flux:menu.separator />

                        {{-- Reset data contoh hanya tersedia untuk Pengelola di lingkungan lokal/testing. --}}
                        @if (app()->environment(['local', 'testing']) && $peran === Peran::Pengelola)
                            <form method="POST" action="{{ route('data-contoh.reset') }}" class="w-full"
                                  x-on:submit="if (! confirm('Kembalikan data contoh ke kondisi awal? Data peminjaman dan inventaris operasional akan dipertahankan.')) $event.preventDefault()">
                                @csrf
                                <flux:menu.item as="button" type="submit" icon="arrow-path" class="w-full cursor-pointer">Reset data contoh</flux:menu.item>
                            </form>
                        @endif

                        <flux:menu.separator />
                        <flux:menu.item :href="route('profil')" icon="user" wire:navigate>Profil</flux:menu.item>
                        <form method="POST" action="{{ route('logout') }}" class="w-full">
                            @csrf
                            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer" data-test="logout-button">
                                Keluar
                            </flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>
            </div>
        </header>

        {{-- Latar gelap saat menu terbuka di layar kecil --}}
        <div x-cloak x-show="menu" x-transition.opacity x-on:click="menu = false" class="fixed inset-0 top-16 z-20 bg-black/40 lg:hidden"></div>

        {{-- Sidebar (Figma: lebar 200px, gradasi #0B1A4A → #132F7C) --}}
        <aside
            class="fixed bottom-0 start-0 top-16 z-20 flex w-[200px] flex-col bg-linear-to-b from-otban-sidebar-from to-otban-sidebar-to px-2.5 pb-4 pt-[18px] transition-transform max-lg:-translate-x-full"
            x-bind:class="{ 'max-lg:translate-x-0!': menu }"
        >
            <nav class="flex flex-col gap-[9px]" aria-label="Menu utama">
                {{-- Menu mengikuti peran (Figma 02, 09, 11). --}}
                <x-nav-item :href="route('dashboard')" icon="squares-2x2" :active="request()->routeIs('dashboard')">Dashboard</x-nav-item>
                @if ($peran === Peran::Pengelola)
                    <x-nav-item :href="route('inventaris.kelola')" icon="cube" :active="request()->routeIs('inventaris.*')">Inventaris</x-nav-item>
                @else
                    <x-nav-item :href="route('inventaris.index')" icon="cube" :active="request()->routeIs('inventaris.*')">Inventaris</x-nav-item>
                @endif
                <x-nav-item :href="route('jadwal.index')" icon="calendar" :active="request()->routeIs('jadwal.*')">Jadwal Peminjaman</x-nav-item>
                <x-nav-item :href="route('peminjaman.create')" icon="plus-circle" :active="request()->routeIs('peminjaman.create')">Pengajuan</x-nav-item>
                <x-nav-item :href="route('peminjaman.index')" icon="clock" :active="request()->routeIs('peminjaman.index', 'peminjaman.show')">Status &amp; Riwayat</x-nav-item>
                <x-nav-item :href="route('notifikasi.index')" icon="bell" :active="request()->routeIs('notifikasi.*')" :badge="$notifikasiBelumDibaca ?: null">Notifikasi</x-nav-item>
                @if ($peran === Peran::Atasan)
                    <x-nav-item :href="route('persetujuan.index')" icon="check-badge" :active="request()->routeIs('persetujuan.*')">Persetujuan</x-nav-item>
                @endif
                @if ($peran === Peran::Pengelola)
                    <x-nav-item :href="route('penyerahan.index')" icon="arrows-right-left" :active="request()->routeIs('penyerahan.*')">Penyerahan</x-nav-item>
                    <x-nav-item :href="route('pengembalian.index')" icon="arrow-uturn-left" :active="request()->routeIs('pengembalian.*')">Pengembalian</x-nav-item>
                    <x-nav-item :href="route('keterlambatan.index')" icon="exclamation-triangle" :active="request()->routeIs('keterlambatan.*')">Keterlambatan</x-nav-item>
                    <x-nav-item :href="route('laporan.index')" icon="chart-bar" :active="request()->routeIs('laporan.*')">Laporan</x-nav-item>
                    <x-nav-item :href="route('pengguna.index')" icon="users" :active="request()->routeIs('pengguna.*')">Data Pengguna</x-nav-item>
                @endif
                <x-nav-item :href="route('profil')" icon="user" :active="request()->routeIs('profil', 'profile.*', 'security.*', 'appearance.*')">Profil</x-nav-item>
            </nav>

            <div class="mt-auto border-t border-white/15 pt-3">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="flex h-[39px] w-full items-center gap-3 rounded-[10px] px-3.5 text-[13px] text-otban-nav hover:bg-white/5 hover:text-white">
                        <flux:icon.arrow-right-start-on-rectangle variant="outline" class="size-[18px]" />
                        Logout
                    </button>
                </form>
            </div>
        </aside>

        {{-- Konten --}}
        <main class="flex min-h-screen flex-col pt-16 lg:ps-[200px]">
            <div class="flex-1 px-5 pb-10 pt-[19px] lg:pe-[30px]">
                {{ $slot }}
            </div>

            <footer class="border-t border-otban-line px-5 py-3.5 text-[11px] text-otban-text">
                &copy; OTBAN III &bull; Sistem Peminjaman Inventaris dan Fasilitas Kantor
            </footer>
        </main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
