<?php

use App\Models\User;

it('redirects guests to the login page', function () {
    $response = $this->get('/');

    $response->assertRedirect('/dashboard');
});

it('renders the admin dashboard for authenticated users', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get('/dashboard');

    $response->assertOk()
        ->assertSee('Riwayat identifikasi saya')
        ->assertSee($user->name);
});
