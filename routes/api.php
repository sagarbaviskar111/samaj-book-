<?php

use App\Http\Controllers\Api\V1\BiodataController;
use App\Http\Controllers\Api\V1\BootstrapController;
use App\Http\Controllers\Api\V1\InterestController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Events\EventController;
use App\Http\Controllers\Feed\LikeController;
use App\Http\Controllers\Feed\PostController;
use App\Http\Controllers\Notifications\NotificationController;
use App\Http\Controllers\Search\ShortlistController;
use App\Http\Middleware\EnsureMobileMember;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('auth/login', [SessionController::class, 'store'])->middleware('throttle:30,1,api-login')->name('login');
    Route::post('auth/register', [SessionController::class, 'register'])->middleware('throttle:10,1,api-register')->name('register');

    Route::middleware(['auth:sanctum', 'throttle:120,1,api-v1'])->group(function (): void {
        Route::get('me', [SessionController::class, 'profile'])->middleware(EnsureMobileMember::class.':profile')->name('me');
        Route::post('auth/logout', [SessionController::class, 'destroy'])->middleware(EnsureMobileMember::class.':logout')->name('logout');
        Route::get('bootstrap', BootstrapController::class)->middleware(EnsureMobileMember::class.':profile')->name('bootstrap');

        Route::middleware(EnsureMobileMember::class)->group(function (): void {
            Route::get('biodatas', [BiodataController::class, 'index'])->name('biodatas.index');
            Route::get('biodatas/mine', [BiodataController::class, 'mine'])->name('biodatas.mine');
            Route::get('biodatas/{biodata}', [BiodataController::class, 'show'])->whereNumber('biodata')->name('biodatas.show');
            Route::get('biodata-photos/{photo}', [BiodataController::class, 'photo'])->whereNumber('photo')->name('biodata-photos.show');

            Route::get('interests', [InterestController::class, 'index'])->name('interests.index');
            Route::post('interests', [InterestController::class, 'store'])->name('interests.store');
            Route::post('interests/{interest}/respond', [InterestController::class, 'respond'])->whereNumber('interest')->name('interests.respond');
            Route::post('interests/{interest}/withdraw', [InterestController::class, 'withdraw'])->whereNumber('interest')->name('interests.withdraw');

            Route::post('posts', [PostController::class, 'store'])->name('posts.store');
            Route::post('posts/{post}/like', [LikeController::class, 'toggle'])->whereNumber('post')->name('posts.like');
            Route::post('shortlist/{biodata}', [ShortlistController::class, 'toggle'])->whereNumber('biodata')->name('shortlist.toggle');

            Route::post('events/{event}/register', [EventController::class, 'register'])->whereNumber('event')->name('events.register');
            Route::delete('events/{event}/register', [EventController::class, 'unregister'])->whereNumber('event')->name('events.unregister');

            Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
            Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');
        });
    });
});
