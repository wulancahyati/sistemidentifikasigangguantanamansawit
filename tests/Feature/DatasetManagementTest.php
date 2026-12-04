<?php

use App\Models\DatasetImage;
use App\Models\DisorderClass;
use App\Models\User;
use Database\Seeders\DisorderClassSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(DisorderClassSeeder::class);
});
it('seeds exactly six stable classes without replacing edited content', function () {
    $c = DisorderClass::first();
    $c->update(['description' => 'Diverifikasi']);
    $this->seed(DisorderClassSeeder::class);
    expect(DisorderClass::count())->toBe(6);
    expect($c->fresh()->description)->toBe('Diverifikasi');
});
it('restricts management and private previews to admins', function () {
    $this->get('/dataset')->assertRedirect('/login');
    $this->actingAs(User::factory()->create())->get('/dataset')->assertForbidden();
    $this->get('/disorders')->assertForbidden();
    $this->get('/dataset/create')->assertForbidden();
    $class = DisorderClass::firstOrFail();
    $image = DatasetImage::create([
        'disorder_class_id' => $class->id,
        'file_path' => 'dataset/private.png',
        'original_filename' => 'private.png',
        'checksum_sha256' => hash('sha256', 'private fixture'),
    ]);
    $this->get(route('dataset.edit', $image))->assertForbidden();
    $this->get(route('disorders.edit', $class))->assertForbidden();
});
it('imports images counts filters updates previews and deletes', function () {
    Storage::fake('local');
    $u = User::factory()->create();
    $u->role = 'admin';
    $u->save();
    $this->actingAs($u);
    $class = DisorderClass::first();
    $this->post('/dataset', ['disorder_class_id' => $class->id, 'images' => [UploadedFile::fake()->image('leaf.jpg')], 'source' => 'field'])->assertSessionHasNoErrors();
    $image = DatasetImage::firstOrFail();
    Storage::disk('local')->assertExists($image->file_path);
    expect($class->datasetImages()->count())->toBe(1);
    $this->get('/dataset')->assertOk()->assertSee('leaf.jpg')->assertSee('Tambah Foto')->assertDontSee('Simpan');
    $this->get('/dataset?q=leaf')->assertOk()->assertSee('leaf.jpg');
    $this->get('/dataset?q=missing')->assertOk()->assertDontSee('leaf.jpg')->assertSee('Tidak ada foto yang cocok');
    $this->get('/dataset/create')->assertOk()->assertSee('Pilih foto dataset')->assertSee('Unggah foto');
    $this->get('/dataset/'.$image->id.'/edit')->assertOk()->assertSee('leaf.jpg')->assertSee('Simpan')->assertDontSee('Pilih foto dataset');
    $this->get('/disorders')->assertOk()->assertDontSee('Simpan');
    $this->get('/disorders/'.$class->id.'/edit')->assertOk()->assertSee('Simpan');
    $this->put('/disorders/'.$class->id, ['description' => 'Penanganan terverifikasi'])
        ->assertRedirect(route('disorders.index'));
    expect($class->fresh()->description)->toBe('Penanganan terverifikasi');
    $this->get('/dataset/'.$image->id)->assertOk();
    $other = DisorderClass::whereKeyNot($class->id)->first();
    $this->put('/dataset/'.$image->id, ['disorder_class_id' => $other->id])->assertSessionHasNoErrors();
    $this->get('/dataset?class='.$class->id)->assertDontSee('leaf.jpg');
    $this->delete('/dataset/'.$image->id)->assertRedirect();
    Storage::disk('local')->assertMissing($image->file_path);
    expect(DatasetImage::count())->toBe(0);
});
it('rejects invalid uploads and duplicate images', function () {
    Storage::fake('local');
    $u = User::factory()->create();
    $u->role = 'admin';
    $u->save();
    $this->actingAs($u);
    $id = DisorderClass::first()->id;
    $this->post('/dataset', ['disorder_class_id' => $id, 'images' => [UploadedFile::fake()->create('bad.txt', 1, 'text/plain')]])->assertSessionHasErrors('images.0');
    $file = UploadedFile::fake()->image('same.png');
    $this->post('/dataset', ['disorder_class_id' => $id, 'images' => [$file]])->assertSessionHasNoErrors();
    $this->post('/dataset', ['disorder_class_id' => $id, 'images' => [$file]])->assertSessionHasErrors('images');
    expect(DatasetImage::count())->toBe(1);
});
