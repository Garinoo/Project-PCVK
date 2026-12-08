<?php

use App\Http\Controllers\EyeClassificationController;
use Illuminate\Support\Facades\Route;

Route::get('/', [EyeClassificationController::class, 'index'])->name('eye.index');
Route::post('/predict', [EyeClassificationController::class, 'predict'])->name('eye.predict');