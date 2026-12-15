<?php

use App\Models\User;
use App\Support\DemoData;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * Notifikasi — Figma MOCKUP "08_notifikasi", SKPL Tabel 4.9 & storyboard 5.8.
 */
new #[Title('Notifikasi')] class extends Component {
    public bool $hanyaBelumDibaca = false;

    #[Computed]
    public function daftar(): Collection
    {
        return DemoData::notifikasi()
            ->when($this->hanyaBelumDibaca, fn ($c) => $c->where('dibaca', false))
            ->values();
    }

    public function tandaiSemuaDibaca(): void
    {
        $pengguna = auth()->user();
        abort_unless($pengguna instanceof User, 403);

        $pengguna->unreadNotifications()->get()->each(
            fn ($notifikasi) => $notifikasi->markAsRead(),
        );
        unset($this->daftar);
    }

    public function buka(string $id): void
    {
        $pengguna = auth()->user();
        abort_unless($pengguna instanceof User, 403);

        $notifikasi = $pengguna->notifications()->whereKey($id)->firstOrFail();
        $notifikasi->markAsRead();

        $url = $notifikasi->data['url'] ?? route('peminjaman.index');
        $this->redirect($url);
    }
}; ?>

<div>
    <x-page-heading title="Notifikasi" breadcrumb="Notifikasi" subtitle="Pemberitahuan terkait pengajuan, persetujuan, dan jadwal peminjaman." />

    <div class="-mt-2 mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex rounded-[8px] border border-[#cbd5e1] bg-white p-0.5 text-[13px]">
            <button type="button" wire:click="$set('hanyaBelumDibaca', false)"
                    @class(['rounded-[6px] px-3 py-1.5', 'bg-otban-link font-semibold text-white' => ! $hanyaBelumDibaca, 'text-otban-text' => $hanyaBelumDibaca])>Semua</button>
            <button type="button" wire:click="$set('hanyaBelumDibaca', true)"
                    @class(['rounded-[6px] px-3 py-1.5', 'bg-otban-link font-semibold text-white' => $hanyaBelumDibaca, 'text-otban-text' => ! $hanyaBelumDibaca])>Belum dibaca</button>
        </div>
        <button type="button" wire:click="tandaiSemuaDibaca" class="link-otban text-[13px]">Tandai semua dibaca</button>
    </div>

    <div class="space-y-[22px]">
        @forelse ($this->daftar as $n)
            <button type="button" wire:key="notif-{{ $n['id'] }}" wire:click="buka('{{ $n['id'] }}')"
                    class="card-otban flex min-h-[98px] w-full items-center gap-4 px-[18px] py-4 text-start transition hover:border-[#c7d2fe]">
                <span class="flex size-[42px] shrink-0 items-center justify-center rounded-full bg-[#e8edfb] text-base font-semibold text-otban-navy">!</span>

                <span class="min-w-0 flex-1">
                    <span class="flex items-center gap-2 text-[15px] font-semibold text-otban-text">
                        {{ $n['judul'] }}
                        @unless ($n['dibaca'])
                            <span class="size-2 rounded-full bg-[#dc2626]" aria-label="Belum dibaca"></span>
                        @endunless
                    </span>
                    <span class="mt-1.5 block text-[13px] text-otban-text">{{ $n['pesan'] }}</span>
                </span>

                <span class="shrink-0 text-xs text-otban-text sm:w-[180px]">
                    {{ $n['waktu']->isToday() ? 'Hari ini, '.$n['waktu']->format('H.i') : $n['waktu']->translatedFormat('d M Y, H.i') }}
                </span>
            </button>
        @empty
            <div class="card-otban px-6 py-10 text-center text-[13px] text-otban-muted">Tidak ada notifikasi.</div>
        @endforelse
    </div>
</div>
