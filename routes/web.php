<?php

use App\Http\Controllers\DocumentController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DocumentController::class, 'index'])->name('documents.index');

Route::post('/documents', [DocumentController::class, 'store'])
    ->middleware('throttle:30,1')
    ->name('documents.store');

Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])
    ->middleware('throttle:30,1')
    ->name('documents.destroy');
