<?php

test('halaman utama mengarahkan ke login', function () {
    $this->get(route('home'))->assertRedirect('/login');
});

test('halaman login menampilkan identitas OTBAN III', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Otoritas Bandar Udara Wilayah III')
        ->assertSee('Lupa password? Hubungi bagian Pengelola Inventaris');
});
