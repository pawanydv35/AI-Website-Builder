<?php
use App\Http\Controllers\ProjectController as P;
use Illuminate\Support\Facades\Route;

Route::get('/', [P::class, 'home']);
Route::post('/projects', [P::class, 'store'])->name('projects.store');
Route::get('/p/{project}', [P::class, 'show'])->name('projects.show');
Route::get('/p/{project}/preview', [P::class, 'preview'])->name('projects.preview');
Route::post('/p/{project}/rerun', [P::class, 'rerun'])->name('projects.rerun');
Route::post('/p/{project}/questions/{question}', [P::class, 'answer'])->name('projects.answer');
Route::post('/p/{project}/search', [P::class, 'search'])->name('projects.search');
Route::post('/p/{project}/generate', [P::class, 'generate'])->name('projects.generate');
Route::post('/p/{project}/sections/{section}', [P::class, 'updateSection'])->name('sections.update');
Route::post('/p/{project}/sections/{section}/regenerate', [P::class, 'regenerate'])->name('sections.regenerate');
Route::post('/p/{project}/publish', [P::class, 'publish'])->name('projects.publish');
Route::get('/s/{slug}', [P::class, 'site'])->name('site');
