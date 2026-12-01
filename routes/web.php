<?php

use App\Http\Controllers\BlogController;
use App\Http\Controllers\ComputerController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\FilterController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\StatsController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::get('/say/{message?}', [SiteController::class, 'say'])
    ->name('site.say');

Route::get('/entry', [SiteController::class, 'entry'])
    ->name('entry.form');

Route::post('/entry', [SiteController::class, 'entryStore'])
    ->name('entry.store');

Route::view('/about', 'site.about')->name('site.about');

Route::get('/contact', [ContactController::class, 'index'])
    ->name('contact.index');

Route::post('/contact', [ContactController::class, 'store'])
    ->name('contact.store');

Route::resource('country', CountryController::class);

Route::resource('computers', ComputerController::class);

Route::get('/blog/admin', [BlogController::class, 'admin'])->name('blog.admin');

Route::get('/blog/{blog}/tags', [BlogController::class, 'tags'])->name('blog.tags');
Route::post('/blog/{blog}/tags', [BlogController::class, 'tagsStore'])->name('blog.tags.store');

Route::resource('blog', BlogController::class);

Route::resource('filters', FilterController::class)->except(['show']);

Route::get('/stats', [StatsController::class, 'pages'])
    ->name('stats.pages');

Route::get('/stats/detail', [StatsController::class, 'detail'])
    ->name('stats.detail');

Route::get('/stats/filters', [StatsController::class, 'filters'])
    ->name('stats.filters');
