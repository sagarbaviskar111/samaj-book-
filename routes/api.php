<?php

use App\Http\Controllers\Api\V1\BiodataController;
use App\Http\Controllers\Api\V1\InterestController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Middleware\EnsureMobileMember;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('auth/login', [SessionController::class, 'store'])->middleware('throttle:30,1,api-login')->name('login');

    Route::middleware(['auth:sanctum', 'throttle:120,1,api-v1'])->group(function (): void {
        Route::get('me', [SessionController::class, 'profile'])->middleware(EnsureMobileMember::class.':profile')->name('me');
        Route::post('auth/logout', [SessionController::class, 'destroy'])->middleware(EnsureMobileMember::class.':logout')->name('logout');

        Route::middleware(EnsureMobileMember::class)->group(function (): void {
            Route::get('biodatas', [BiodataController::class, 'index'])->name('biodatas.index');
            Route::get('biodatas/mine', [BiodataController::class, 'mine'])->name('biodatas.mine');
            Route::get('biodatas/{biodata}', [BiodataController::class, 'show'])->whereNumber('biodata')->name('biodatas.show');
            Route::get('biodata-photos/{photo}', [BiodataController::class, 'photo'])->whereNumber('photo')->name('biodata-photos.show');

            Route::get('interests', [InterestController::class, 'index'])->name('interests.index');
            Route::post('interests', [InterestController::class, 'store'])->name('interests.store');
            Route::post('interests/{interest}/respond', [InterestController::class, 'respond'])->whereNumber('interest')->name('interests.respond');
            Route::post('interests/{interest}/withdraw', [InterestController::class, 'withdraw'])->whereNumber('interest')->name('interests.withdraw');
        });
    });
});
