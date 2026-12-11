<?php

use App\Http\Controllers\BlogController;
use App\Http\Controllers\ComputerController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FilterController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\UserController;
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

// Register static administration/create URLs before the public resource bindings.
Route::middleware('auth')->group(function () {
    Route::get('/blog/admin', [BlogController::class, 'admin'])->name('blog.admin');
    Route::get('/blog/{blog}/tags', [BlogController::class, 'tags'])->name('blog.tags');
    Route::post('/blog/{blog}/tags', [BlogController::class, 'tagsStore'])->name('blog.tags.store');

    Route::resource('blog', BlogController::class)->except(['index', 'show']);
    Route::resource('computers', ComputerController::class)->except(['index', 'show'])->middleware('role:admin');
    Route::resource('country', CountryController::class)->except(['index', 'show'])->middleware('role:admin');
    Route::resource('filters', FilterController::class)->except(['show'])->middleware('role:admin');

    Route::get('/stats', [StatsController::class, 'pages'])->middleware('can:viewStats')->name('stats.pages');
    Route::get('/stats/detail', [StatsController::class, 'detail'])->middleware('can:viewStats')->name('stats.detail');
    Route::get('/stats/filters', [StatsController::class, 'filters'])->middleware('can:viewStats')->name('stats.filters');

    Route::middleware('role:admin')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });
});

Route::resource('blog', BlogController::class)->only(['index', 'show']);
Route::resource('computers', ComputerController::class)->only(['index', 'show']);
Route::resource('country', CountryController::class)->only(['index', 'show']);

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])->name('dashboard');

Route::get('/cabinet', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])->name('cabinet');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
