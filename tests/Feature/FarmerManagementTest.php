<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('lets admins create, edit and delete farmer accounts', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $data = [
        'name' => 'Petani Uji',
        'email' => 'petani@example.com',
        'password' => 'password-awal',
        'password_confirmation' => 'password-awal',
        'role' => 'admin',
    ];

    $this->actingAs($admin)->get(route('petani.create'))->assertOk()->assertSee('Ulangi kata sandi');
    $this->post(route('petani.store'), [...$data, 'password_confirmation' => 'salah'])->assertSessionHasErrors('password');
    $this->post(route('petani.store'), $data)->assertSessionHasNoErrors()->assertRedirect(route('petani.index'));
    $farmer = User::whereEmail($data['email'])->firstOrFail();
    expect($farmer->role)->toBe('petani')->and(Hash::check('password-awal', $farmer->password))->toBeTrue();

    $this->get(route('petani.index'))->assertOk()->assertSee('Petani Uji')->assertDontSee($admin->email);
    $this->get(route('petani.edit', $farmer))->assertOk()->assertSee('Kosongkan');
    $this->put(route('petani.update', $farmer), ['name' => 'Petani Baru', 'email' => $farmer->email])
        ->assertSessionHasNoErrors()->assertRedirect(route('petani.index'));
    expect($farmer->fresh()->password)->toBe($farmer->password);

    $this->put(route('petani.update', $farmer), [...$data, 'password' => 'password-baru', 'password_confirmation' => 'password-baru'])
        ->assertSessionHasNoErrors()->assertRedirect(route('petani.index'));
    $this->post(route('logout'));
    $this->post(route('login'), ['email' => $farmer->email, 'password' => 'password-baru'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($farmer);
    $this->get(route('identifications.index'))->assertOk()->assertSee('Pilih foto sawit');

    $this->actingAs($admin)->delete(route('petani.destroy', $farmer))->assertRedirect(route('petani.index'));
    $this->assertModelMissing($farmer);
});

it('restricts management to admins and excludes administrator accounts', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $farmer = User::factory()->create(['role' => 'petani']);
    $this->actingAs($farmer)->get(route('petani.index'))->assertForbidden();
    $this->post(route('petani.store'))->assertForbidden();
    $this->put(route('petani.update', $farmer))->assertForbidden();
    $this->delete(route('petani.destroy', $farmer))->assertForbidden();

    $this->actingAs($admin)->get(route('petani.edit', $admin))->assertNotFound();
    $this->put(route('petani.update', $admin))->assertNotFound();
    $this->delete(route('petani.destroy', $admin))->assertNotFound();
    $this->assertModelExists($admin);
});
