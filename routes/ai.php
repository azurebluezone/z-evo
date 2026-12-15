<?php

use App\Http\Controllers\Frontend\AiSearchController;
use Illuminate\Support\Facades\Route;

Route::prefix('ai')->middleware('ai')->group(function (): void {
    Route::post('query', [AiSearchController::class, 'query'])->name('ai.query');
    Route::post('text', [AiSearchController::class, 'text'])->name('ai.text');
    Route::post('voice', [AiSearchController::class, 'voice'])->name('ai.voice');
    Route::post('vision', [AiSearchController::class, 'vision'])->middleware('signed')->name('ai.vision.upload');
    Route::get('stream/{uid}', [AiSearchController::class, 'stream'])->name('ai.stream');
    Route::get('result/{uid}', [AiSearchController::class, 'result'])->name('ai.result');
});
