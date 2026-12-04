<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('role', 20)->default('petani'));
        Schema::create('disorder_classes', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 100)->unique();
            $t->string('name', 150);
            $t->string('scientific_name', 150)->nullable();
            $t->text('description')->nullable();
            $t->string('risk_level', 30)->nullable();
            $t->text('initial_treatment')->nullable();
            $t->timestamps();
        });
        Schema::create('dataset_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('disorder_class_id')->constrained()->restrictOnDelete();
            $t->string('disk', 30)->default('local');
            $t->string('file_path', 500);
            $t->string('original_filename');
            $t->string('mime_type', 100)->nullable();
            $t->unsignedBigInteger('file_size')->nullable();
            $t->char('checksum_sha256', 64)->unique();
            $t->string('source', 30)->nullable();
            $t->string('source_note')->nullable();
            $t->string('split', 10)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['disorder_class_id', 'split']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dataset_images');
        Schema::dropIfExists('disorder_classes');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
    }
};
