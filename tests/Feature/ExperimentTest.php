<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('restricts all experiment routes to admins', function () {
    Http::fake();
    $this->get('/experiments')->assertRedirect('/login');
    $this->actingAs(User::factory()->create(['role' => 'petani']));
    $this->get('/experiments')->assertForbidden();
    $this->post('/experiments/snapshot')->assertForbidden();
    $this->post('/experiments')->assertForbidden();
    $this->post('/experiments/baseline/activate')->assertForbidden();
    $this->get('/experiments/example/log')->assertForbidden();
    $this->get('/experiments/example')->assertForbidden();
    Http::assertNothingSent();
});

it('requires explicit dataset confirmations', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->post('/experiments', ['snapshot' => (string) Str::uuid(), 'epochs' => 1])
        ->assertSessionHasErrors(['labels', 'provenance', 'groups']);
});

it('renders a completed run in the training table', function () {
    Http::fake(['*' => Http::response(['model_loaded' => false])]);
    $storage = \Illuminate\Support\Facades\Storage::fake('local');
    config(['experiments.root' => $storage->path('experiments')]);
    $run = '45e90150-1f94-45d6-a2a1-3887940ac06e';
    $snapshot = '7b4a2e4b-f331-48ea-ad22-434e3917adfe';
    $storage->put("experiments/runs/$run/request.json", json_encode([
        'created' => '2026-11-06T10:33:32+00:00',
        'snapshot' => $snapshot,
        'test_sha256' => 'fixture',
        'demo' => false,
        'epochs' => 1,
    ]));
    $storage->put("experiments/snapshots/$snapshot/audit.json", json_encode([
        'created_at' => '2026-11-06T10:30:00+00:00',
        'counts' => ['dryness' => 54],
    ]));
    $storage->put("experiments/runs/$run/status.json", '{"stage":"done"}');

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->get(route('experiments.index'))
        ->assertOk()
        ->assertSee('Training (maks. 1 epoch)')
        ->assertSee('Snapshot 06/11/2026 17:30:00 WIB (54 foto)')
        ->assertSee('06/11/2026 17:33')
        ->assertSee('Selesai')
        ->assertSee(route('experiments.show', $run));

    $this->get(route('experiments.show', $run))->assertOk()->assertSee($run)->assertSee($snapshot);
});
