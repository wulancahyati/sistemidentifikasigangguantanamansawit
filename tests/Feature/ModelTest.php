<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('restricts model information to admins', function () {
    $this->actingAs(User::factory()->create(['role' => 'petani']))->get('/model')->assertForbidden();
});

it('shows an explicit empty research state for demo', function () {
    Http::fake(['*' => Http::response(['model_loaded' => true, 'is_demo' => true, 'model_version' => 'demo'])]);
    $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/model')->assertOk()->assertSee('model dummy')->assertSee('Belum ada hasil penelitian');
});

it('restricts feature extraction to admins and validates upload', function () {
    Http::fake();
    $this->actingAs(User::factory()->create(['role' => 'petani']))->post('/model/preprocess')->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'admin']))->post('/model/preprocess')->assertSessionHasErrors('image');
    Http::assertNothingSent();
});

it('renders actual feature extraction without saving dataset', function () {
    $preview = UploadedFile::fake()->image('preview.png');
    $png = base64_encode(file_get_contents($preview->getRealPath()));
    Http::fake(['*' => Http::response(['features' => array_fill(0, 24, 1.25), 'feature_names' => array_map(fn ($i) => 'feature_'.$i, range(1, 24)), 'rgb_png' => $png, 'gray_png' => $png])]);
    $this->actingAs(User::factory()->create(['role' => 'admin']))->post('/model/preprocess', ['image' => UploadedFile::fake()->image('photo.png')])->assertOk()->assertSee('1.250000')->assertSee('feature_24');
    $this->assertDatabaseCount('dataset_images', 0);
    $this->assertDatabaseCount('identifications', 0);
});

it('rejects inconsistent feature extraction responses', function () {
    Http::fake(['*' => Http::response(['features' => [1]])]);
    $this->actingAs(User::factory()->create(['role' => 'admin']))->post('/model/preprocess', ['image' => UploadedFile::fake()->image('photo.png')])->assertSessionHasErrors('image');
});

it('shows the test metrics and training history for a research model', function () {
    Http::fake(['*' => Http::response([
        'model_loaded' => true,
        'is_demo' => false,
        'class_names' => ['dryness'],
        'evaluation' => [
            'accuracy' => 0.75,
            'confusion_matrix' => [[3]],
            'report' => ['dryness' => ['precision' => 0.75, 'recall' => 0.75, 'f1-score' => 0.75, 'support' => 4]],
            'history' => ['loss' => [0.1234], 'accuracy' => [0.75], 'val_loss' => [0.4], 'val_accuracy' => [0.7]],
        ],
    ])]);

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->get('/model')
        ->assertOk()
        ->assertSee('75.00%')
        ->assertSee('Confusion matrix')
        ->assertSee('0.1234')
        ->assertDontSee('Belum ada hasil penelitian');
});
