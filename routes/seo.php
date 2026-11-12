<?php

use App\Http\Controllers\Public\SitemapController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SEO routes (sitemaps). Owned by the public content module.
|--------------------------------------------------------------------------
*/

Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
