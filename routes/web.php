<?php

use App\Http\Controllers\Web\SpaController;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', [SpaController::class, 'sitemap']);
Route::get('/robots.txt', [SpaController::class, 'robots']);

Route::get('/', [SpaController::class, 'index']);
Route::get('/{any}', [SpaController::class, 'index'])
    ->where('any', '^(?!api/|storage/|assets/|build/|uploads/).*$');
