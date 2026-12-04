<?php

use App\Models\Identification;
use App\Models\User;
use Database\Seeders\DisorderClassSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function predictionResponse(): array
{
    return ['predicted_class' => 'dryness', 'confidence' => 1, 'scores' => ['dryness' => 1, 'fungal-disease' => 0, 'magnesium-deficiency' => 0, 'scale-insect' => 0, 'ganoderma' => 0, 'marasmius-palmivorus' => 0], 'is_demo' => true, 'model_version' => 'dummy-test'];
}
it('stores demo results privately and restricts history to owner', function () {
    $this->seed(DisorderClassSeeder::class);
    Storage::fake('local');
    Http::fake(['*' => Http::response(predictionResponse())]);
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('identifications.store'), ['image' => UploadedFile::fake()->image('a.png')])->assertRedirect();
    $item = Identification::firstOrFail();
    expect($item->is_demo)->toBeTrue();
    $this->get(route('identifications.show', $item))->assertOk()->assertSee('Mode uji');
    $this->actingAs(User::factory()->create())->get(route('identifications.show', $item))->assertForbidden();
    $this->get(route('identifications.image', $item))->assertForbidden();
    $this->get(route('identifications.index'))->assertDontSee('dummy-test');
});
it('rejects failed or inconsistent responses without saving', function () {
    $this->seed(DisorderClassSeeder::class);
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    foreach ([Http::response([], 503), Http::response(['bad' => true]), Http::response(array_replace(predictionResponse(), ['confidence' => 0.2]))] as $response) {
        Http::fake(['*' => $response]);
        $this->post(route('identifications.store'), ['image' => UploadedFile::fake()->image('a.png')])->assertSessionHasErrors('image');
    }
    expect(Identification::count())->toBe(0);
});
it('rejects non image uploads', function () {
    Http::fake();
    $this->actingAs(User::factory()->create())->post(route('identifications.store'), ['image' => UploadedFile::fake()->create('a.txt')])->assertSessionHasErrors('image');
    Http::assertNothingSent();
});

it('runs the upload and history flow against the local dummy API', function () {
    if (! getenv('SAWIT_LIVE_DEMO_URL')) {
        $this->markTestSkipped('Opt-in local dummy API integration');
    }
    $this->seed(DisorderClassSeeder::class);
    Storage::fake('local');
    config(['prediction.url' => getenv('SAWIT_LIVE_DEMO_URL')]);
    $this->actingAs(User::factory()->create());
    $this->post(route('identifications.store'), ['image' => UploadedFile::fake()->image('live.png')])->assertSessionHasNoErrors()->assertRedirect();
    $item = Identification::firstOrFail();
    expect($item->is_demo)->toBeTrue();
    $this->get(route('identifications.show', $item))->assertOk()->assertSee('Mode uji');
    $this->get(route('identifications.image', $item))->assertOk();
});
