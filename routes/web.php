<?php

use App\Http\Controllers\Web\SpaController;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', [SpaController::class, 'sitemap']);
Route::get('/robots.txt', [SpaController::class, 'robots']);
Route::get('/storage/{path}', [SpaController::class, 'publicStorage'])->where('path', '.*');

Route::get('/', [SpaController::class, 'redirectToStorefront']);
Route::get('/{any}', [SpaController::class, 'redirectToStorefront'])
    ->where('any', '^(?!api/|sanctum/|storage/|assets/|build/|uploads/).*$');
