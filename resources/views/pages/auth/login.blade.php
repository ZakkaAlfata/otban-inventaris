{{-- Halaman Login — Figma MOCKUP "01_login", SKPL storyboard 5.1 & wireframe 5.2.1. --}}
@php
    $pesanGagal = null;
    if ($errors->has('email')) {
        $pesanGagal = match (true) {
            str_contains($errors->first('email'), 'Too many') => 'Terlalu banyak percobaan masuk. Silakan coba lagi dalam beberapa saat.',
            str_contains($errors->first('email'), 'dinonaktifkan') => $errors->first('email'),
            default => 'NIP/Email atau password salah.',
        };
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['title' => 'Masuk'])
    </head>
    <body class="relative min-h-screen overflow-x-hidden bg-[#0f2366] bg-cover bg-center font-sans antialiased"
          style="background-image: url('{{ asset('images/login/bg.svg') }}')">
        {{-- Ornamen latar --}}
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 overflow-hidden">
            <img src="{{ asset('images/login/bg-glow.svg') }}" alt="" class="absolute left-1/2 top-[50px] size-[900px] max-w-none -translate-x-1/2">
            <img src="{{ asset('images/login/bg-deco-kanan-atas.svg') }}" alt="" class="absolute -right-[80px] -top-[160px] size-[560px] max-w-none">
            <img src="{{ asset('images/login/bg-deco-kanan-bawah.svg') }}" alt="" class="absolute -right-[40px] top-[700px] size-[300px] max-w-none">
            <img src="{{ asset('images/login/bg-deco-kiri-bawah.svg') }}" alt="" class="absolute -left-[180px] top-[560px] size-[620px] max-w-none">
        </div>

        <div class="relative flex min-h-screen flex-col" x-data="{ info: null }">
            {{-- Bar atas --}}
            <header class="flex h-[78px] items-center gap-3 border-b border-white/15 px-7">
                <img src="{{ asset('images/logo-otban.png') }}" alt="Logo OTBAN III" class="size-[38px] rounded-[8px] object-cover">
                <span class="text-[22px] font-semibold text-white/92">Portal Login</span>
                <nav class="ms-auto flex items-center gap-12 text-[13px] text-white/92">
                    <button type="button" class="hover:underline" x-on:click="info = 'bantuan'">Bantuan</button>
                    <button type="button" class="hover:underline" x-on:click="info = 'kontak'">Hubungi Kami</button>
                </nav>
            </header>

            {{-- Kartu login --}}
            <main class="flex flex-1 items-center justify-center px-4 py-10">
                <div class="relative w-full max-w-[995px] rounded-[28px] border border-white/60 bg-white px-6 pt-8 pb-14 shadow-[0px_8px_24px_0px_rgba(5,12,40,0.12),0px_30px_80px_0px_rgba(5,12,40,0.25)] sm:px-10">
                    <span aria-hidden="true" class="absolute left-1/2 top-0 h-[3px] w-[120px] -translate-x-1/2 rounded-b-[3px] bg-otban-gold"></span>

                    {{-- Identitas instansi --}}
                    <div class="flex flex-col items-center justify-center gap-4 sm:flex-row sm:gap-6">
                        <img src="{{ asset('images/login/logo-otban-besar.png') }}" alt="Logo Kantor Otoritas Bandar Udara Wilayah III" class="size-[120px] object-cover sm:size-[157px]">
                        <div class="text-center">
                            <p class="text-[34px] font-extrabold leading-[30px] tracking-[5px] text-otban-link sm:text-[50px] sm:leading-[52px]">OTBAN III</p>
                            <p class="mt-3 text-lg font-medium tracking-[2px] text-[#64748b] sm:text-[30px] sm:leading-[30px] sm:tracking-[3px]">Otoritas Bandar Udara Wilayah III</p>
                        </div>
                    </div>

                    <div class="mx-auto mt-6 flex max-w-[620px] flex-col items-center gap-6">
                        <h1 class="text-center text-[28px] font-bold leading-[1.2] tracking-[-0.02em] text-otban-ink sm:text-[40px] sm:leading-[48px]">
                            Sistem Peminjaman Inventaris &amp; Fasilitas Kantor
                        </h1>
                        <p class="max-w-[520px] text-center text-base text-[#64748b]">Silakan masukkan NIP dan password Anda untuk mengakses akun.</p>

                        @if (session('status'))
                            <p class="w-full max-w-[520px] rounded-[10px] bg-[#dcfce7] px-4 py-2 text-center text-sm font-medium text-[#15803d]">{{ session('status') }}</p>
                        @endif

                        @if ($pesanGagal)
                            <p role="alert" class="w-full max-w-[520px] rounded-[10px] bg-[#fef2f2] px-4 py-2 text-center text-sm font-semibold text-[#b91c1c]">{{ $pesanGagal }}</p>
                        @endif

                        <form method="POST" action="{{ route('login.store') }}" class="flex w-full max-w-[520px] flex-col items-center gap-6">
                            @csrf

                            <div class="w-full">
                                <label for="email" class="mb-1 block text-sm font-semibold leading-5 text-[#334155]">NIP / Email</label>
                                <input id="email" name="email" type="text" value="{{ old('email') }}" required autofocus autocomplete="username"
                                       placeholder="Masukkan NIP atau email"
                                       @class([
                                           'w-full rounded-[10px] border bg-[#f8fafc] px-3 py-2 text-sm leading-5 text-otban-text placeholder:text-[#94a3b8] focus:border-otban-link focus:outline-2 focus:outline-otban-link/30',
                                           'border-[#dce2ec]' => ! $pesanGagal,
                                           'border-[#dc2626]' => $pesanGagal,
                                       ])>
                            </div>

                            <div class="w-full" x-data="{ lihat: false }">
                                <label for="password" class="mb-1 block text-sm font-semibold leading-5 text-[#334155]">Password</label>
                                <div class="relative">
                                    <input id="password" name="password" x-bind:type="lihat ? 'text' : 'password'" type="password" required autocomplete="current-password"
                                           placeholder="Masukkan Password"
                                           class="w-full rounded-[10px] border border-[#dce2ec] bg-[#f8fafc] px-3 py-2 pe-10 text-sm leading-5 text-otban-text placeholder:text-[#94a3b8] focus:border-otban-link focus:outline-2 focus:outline-otban-link/30">
                                    <button type="button" x-on:click="lihat = ! lihat" class="absolute inset-y-0 end-0 flex items-center px-3 text-[#94a3b8] hover:text-otban-link"
                                            x-bind:aria-label="lihat ? 'Sembunyikan password' : 'Tampilkan password'">
                                        <flux:icon.eye variant="micro" x-show="! lihat" />
                                        <flux:icon.eye-slash variant="micro" x-show="lihat" x-cloak />
                                    </button>
                                </div>
                            </div>

                            <button type="submit" data-test="login-button"
                                    class="w-[200px] rounded-[10px] p-3 text-base font-semibold leading-6 text-white drop-shadow-[0px_6px_8px_rgba(16,42,131,0.3)] transition hover:brightness-110"
                                    style="background-image: linear-gradient(162deg, #1f3b99 0%, #0b1f63 71%)">
                                Masuk
                            </button>
                        </form>

                        <p class="text-center text-base text-[#64748b]">Lupa password? Hubungi bagian Pengelola Inventaris</p>
                    </div>
                </div>
            </main>

            <footer class="border-t border-white/15 px-10 py-2.5 text-[11px] text-white/60">
                OTBAN III &bull; Sistem Peminjaman Inventaris dan Fasilitas Kantor
            </footer>

            {{-- Info Bantuan / Hubungi Kami --}}
            <div x-cloak x-show="info" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" x-on:click.self="info = null" x-on:keydown.escape.window="info = null">
                <div class="w-full max-w-md rounded-[16px] bg-white p-6 shadow-xl" role="dialog" aria-modal="true">
                    <template x-if="info === 'bantuan'">
                        <div class="space-y-3 text-sm text-otban-text">
                            <h2 class="text-lg font-bold text-otban-ink">Bantuan Masuk</h2>
                            <p>Gunakan akun yang dibuat oleh Pengelola Inventaris. Masukkan NIP (atau email terdaftar) dan password Anda, lalu tekan <strong>Masuk</strong>.</p>
                            <p>Jika lupa password, Pengelola Inventaris dapat mengatur ulang password Anda melalui menu Kelola Pengguna.</p>
                        </div>
                    </template>
                    <template x-if="info === 'kontak'">
                        <div class="space-y-3 text-sm text-otban-text">
                            <h2 class="text-lg font-bold text-otban-ink">Hubungi Kami</h2>
                            <p>Subbagian Umum dan Kepegawaian (Pengelola Inventaris)<br>Kantor Otoritas Bandar Udara Wilayah III<br>Kawasan Bandar Udara Internasional Juanda, Sidoarjo, Jawa Timur</p>
                        </div>
                    </template>
                    <button type="button" x-on:click="info = null" class="mt-5 w-full rounded-[10px] bg-[#f1f5f9] py-2 text-sm font-semibold text-[#334155] hover:bg-[#e8edf4]">Tutup</button>
                </div>
            </div>
        </div>

        {{-- Halaman ini bukan komponen Livewire, jadi Alpine (bagian dari Livewire) dimuat secara eksplisit. --}}
        @livewireScripts
        @fluxScripts
    </body>
</html>
