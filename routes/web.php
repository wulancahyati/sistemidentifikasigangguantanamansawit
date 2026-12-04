<?php

use App\Http\Controllers\DatasetImageController;
use App\Http\Controllers\ExperimentController;
use App\Http\Controllers\DisorderClassController;
use App\Http\Controllers\IdentificationController;
use App\Http\Controllers\ModelController;
use App\Http\Controllers\FarmerController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::view('/dashboard', 'dashboard')
    ->middleware('auth')
    ->name('dashboard');

require __DIR__.'/auth.php';

Route::middleware(['auth', EnsureAdmin::class])->group(function () {
    Route::resource('petani', FarmerController::class)->except('show')->parameters(['petani' => 'farmer']);
    Route::get('/experiments', [ExperimentController::class, 'index'])->name('experiments.index');
    Route::post('/experiments/snapshot', [ExperimentController::class, 'snapshot'])->name('experiments.snapshot');
    Route::post('/experiments', [ExperimentController::class, 'store'])->name('experiments.store');
    Route::get('/experiments/{id}', [ExperimentController::class, 'show'])->name('experiments.show');
    Route::get('/experiments/{id}/log', [ExperimentController::class, 'log'])->name('experiments.log');
    Route::post('/experiments/{id}/activate', [ExperimentController::class, 'activate'])->name('experiments.activate');
    Route::post('/model/preprocess', [ModelController::class, 'preprocess'])->middleware('throttle:10,1')->name('model.preprocess');
    Route::get('/model', [ModelController::class, 'index'])->name('model.index');
    Route::get('/disorders', [DisorderClassController::class, 'index'])->name('disorders.index');
    Route::get('/disorders/{disorder}/edit', [DisorderClassController::class, 'edit'])->name('disorders.edit');
    Route::put('/disorders/{disorder}', [DisorderClassController::class, 'update'])->name('disorders.update');
    Route::resource('dataset', DatasetImageController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);
});

Route::middleware('auth')->group(function () {
    Route::get('/identifications/{identification}/image', [IdentificationController::class, 'image'])->name('identifications.image');
    Route::resource('identifications', IdentificationController::class)->only(['index', 'store', 'show']);
});
