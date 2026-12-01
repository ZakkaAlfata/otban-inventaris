<?php

use App\Models\User;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});

test('users can authenticate using their NIP', function () {
    $user = User::factory()->create(['nip' => '198707122010121001']);

    $this->post(route('login.store'), [
        'email' => ' 198707122010121001 ',
        'password' => 'password',
    ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('inactive users can not authenticate', function () {
    $user = User::factory()->nonaktif()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors(['email' => 'Akun Anda dinonaktifkan. Hubungi Pengelola Inventaris.']);

    $this->assertGuest();

    $this->from(route('login'))->followingRedirects()->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSee('Akun Anda dinonaktifkan. Hubungi Pengelola Inventaris.');
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrorsIn('email');

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});
