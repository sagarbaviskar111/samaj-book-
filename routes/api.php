<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\BiodataController;
use App\Http\Controllers\Api\V1\BiodataManageController;
use App\Http\Controllers\Api\V1\BootstrapController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\InterestController;
use App\Http\Controllers\Api\V1\LookingForController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\NewsController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\ShortlistController;
use App\Http\Middleware\EnsureMobileMember;
use App\Http\Middleware\PrepareApiRequest;
use Illuminate\Support\Facades\Route;

// Documented in API.md. Keep the two in step.
Route::prefix('v1')->name('api.v1.')->middleware(PrepareApiRequest::class)->group(function (): void {
    // Public
    Route::post('auth/login', [SessionController::class, 'store'])->middleware('throttle:30,1,api-login')->name('login');
    Route::post('auth/register', [SessionController::class, 'register'])->middleware('throttle:10,1,api-register')->name('register');
    Route::get('meta/options', [MetaController::class, 'options'])->middleware('throttle:60,1,api-meta')->name('meta.options');
    Route::get('success-stories', [MetaController::class, 'successStories'])->middleware('throttle:60,1,api-meta')->name('success-stories');

    // Images have their own, higher limit: one list screen loads many of them.
    Route::get('biodata-photos/{photo}', [BiodataController::class, 'photo'])->whereNumber('photo')
        ->middleware(['auth:sanctum', 'throttle:600,1,api-photos', EnsureMobileMember::class])->name('biodata-photos.show');

    Route::middleware(['auth:sanctum', 'throttle:120,1,api-v1'])->group(function (): void {
        Route::post('auth/logout', [SessionController::class, 'destroy'])->middleware(EnsureMobileMember::class.':logout')->name('logout');

        // Open to members still waiting for approval, as on the website.
        Route::middleware(EnsureMobileMember::class.':profile')->group(function (): void {
            Route::post('auth/refresh', [SessionController::class, 'refresh'])->name('refresh');

            Route::get('me', [SessionController::class, 'profile'])->name('me');
            Route::get('bootstrap', BootstrapController::class)->name('bootstrap');
            Route::post('me', [AccountController::class, 'update'])->name('me.update');
            Route::put('me/language', [AccountController::class, 'language'])->name('me.language');
            Route::delete('me', [AccountController::class, 'destroy'])->middleware('throttle:5,1,api-delete-account')->name('me.destroy');

            Route::get('posts', [PostController::class, 'index'])->name('posts.index');
            Route::get('posts/{post}', [PostController::class, 'show'])->whereNumber('post')->name('posts.show');
            Route::get('posts/{post}/comments', [PostController::class, 'comments'])->whereNumber('post')->name('comments.index');

            Route::get('news', [NewsController::class, 'index'])->name('news.index');
            Route::get('news/{newsItem}', [NewsController::class, 'show'])->whereNumber('newsItem')->name('news.show');

            Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
            Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
            Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->whereUuid('id')->name('notifications.read');
        });

        // Approved members only
        Route::middleware(EnsureMobileMember::class)->group(function (): void {
            Route::get('me/stats', [AccountController::class, 'stats'])->name('me.stats');

            Route::get('notification-preferences', [NotificationController::class, 'preferences'])->name('notification-preferences.show');
            Route::put('notification-preferences', [NotificationController::class, 'savePreferences'])->name('notification-preferences.update');

            Route::get('biodatas', [BiodataController::class, 'index'])->name('biodatas.index');
            Route::post('biodatas', [BiodataManageController::class, 'store'])->name('biodatas.store');
            Route::get('biodatas/mine', [BiodataController::class, 'mine'])->name('biodatas.mine');

            Route::get('biodatas/{biodata}', [BiodataController::class, 'show'])->whereNumber('biodata')->name('biodatas.show');
            Route::put('biodatas/{biodata}', [BiodataManageController::class, 'update'])->whereNumber('biodata')->name('biodatas.update');
            Route::delete('biodatas/{biodata}', [BiodataManageController::class, 'destroy'])->whereNumber('biodata')->name('biodatas.destroy');
            Route::post('biodatas/{biodata}/status', [BiodataManageController::class, 'status'])->whereNumber('biodata')->name('biodatas.status');
            Route::post('biodatas/{biodata}/photos', [BiodataManageController::class, 'addPhotos'])->whereNumber('biodata')->name('biodatas.photos.store');
            Route::get('biodatas/{biodata}/pdf', [BiodataManageController::class, 'pdf'])->whereNumber('biodata')->name('biodatas.pdf');
            Route::get('biodatas/{biodata}/share', [BiodataManageController::class, 'share'])->whereNumber('biodata')->name('biodatas.share');
            Route::post('biodatas/{biodata}/share/reset', [BiodataManageController::class, 'resetShare'])->whereNumber('biodata')->name('biodatas.share.reset');
            Route::post('biodatas/{biodata}/share/toggle', [BiodataManageController::class, 'toggleShare'])->whereNumber('biodata')->name('biodatas.share.toggle');

            Route::delete('biodata-photos/{photo}', [BiodataManageController::class, 'destroyPhoto'])->whereNumber('photo')->name('biodata-photos.destroy');
            Route::post('biodata-photos/{photo}/primary', [BiodataManageController::class, 'primaryPhoto'])->whereNumber('photo')->name('biodata-photos.primary');

            Route::get('shortlist', [ShortlistController::class, 'index'])->name('shortlist.index');
            Route::put('shortlist/{biodata}', [ShortlistController::class, 'store'])->whereNumber('biodata')->name('shortlist.store');
            Route::post('shortlist/{biodata}', [ShortlistController::class, 'store'])->whereNumber('biodata')->name('shortlist.store.post');
            Route::delete('shortlist/{biodata}', [ShortlistController::class, 'destroy'])->whereNumber('biodata')->name('shortlist.destroy');

            Route::get('interests', [InterestController::class, 'index'])->name('interests.index');
            Route::post('interests', [InterestController::class, 'store'])->middleware('throttle:30,1,api-interests')->name('interests.store');
            Route::post('interests/{interest}/respond', [InterestController::class, 'respond'])->whereNumber('interest')->name('interests.respond');
            Route::post('interests/{interest}/withdraw', [InterestController::class, 'withdraw'])->whereNumber('interest')->name('interests.withdraw');
            Route::post('interests/{interest}/help', [InterestController::class, 'help'])->whereNumber('interest')->name('interests.help');
            Route::get('interests/{interest}/kundli', [InterestController::class, 'kundli'])->whereNumber('interest')->name('interests.kundli');

            Route::get('looking-for', [LookingForController::class, 'show'])->name('looking-for.show');
            Route::put('looking-for', [LookingForController::class, 'update'])->name('looking-for.update');
            Route::delete('looking-for', [LookingForController::class, 'destroy'])->name('looking-for.destroy');

            Route::post('posts', [PostController::class, 'store'])->name('posts.store');
            Route::delete('posts/{post}', [PostController::class, 'destroy'])->whereNumber('post')->name('posts.destroy');
            Route::put('posts/{post}/like', [PostController::class, 'like'])->whereNumber('post')->name('posts.like');
            Route::post('posts/{post}/like', [PostController::class, 'like'])->whereNumber('post')->name('posts.like.post');
            Route::delete('posts/{post}/like', [PostController::class, 'unlike'])->whereNumber('post')->name('posts.unlike');
            Route::post('posts/{post}/comments', [PostController::class, 'comment'])->whereNumber('post')->name('comments.store');
            Route::delete('comments/{comment}', [PostController::class, 'destroyComment'])->whereNumber('comment')->name('comments.destroy');
            Route::post('reports', [PostController::class, 'report'])->name('reports.store');

            Route::get('members/suggestions', [MemberController::class, 'suggestions'])->name('members.suggestions');
            Route::get('members/{member}', [MemberController::class, 'show'])->whereNumber('member')->name('members.show');
            Route::get('members/{member}/posts', [MemberController::class, 'posts'])->whereNumber('member')->name('members.posts');
            Route::get('members/{member}/followers', [MemberController::class, 'followers'])->whereNumber('member')->name('members.followers');
            Route::get('members/{member}/following', [MemberController::class, 'following'])->whereNumber('member')->name('members.following');
            Route::put('members/{member}/follow', [MemberController::class, 'follow'])->whereNumber('member')->middleware('throttle:60,1,api-follow')->name('members.follow');
            Route::delete('members/{member}/follow', [MemberController::class, 'unfollow'])->whereNumber('member')->middleware('throttle:60,1,api-follow')->name('members.unfollow');

            Route::get('events', [EventController::class, 'index'])->name('events.index');
            Route::get('events/reminders', [EventController::class, 'reminders'])->name('events.reminders');
            Route::get('events/{event}', [EventController::class, 'show'])->whereNumber('event')->name('events.show');
            Route::post('events/{event}/register', [EventController::class, 'register'])->whereNumber('event')->name('events.register');
            Route::delete('events/{event}/register', [EventController::class, 'unregister'])->whereNumber('event')->name('events.unregister');
            Route::post('events/{event}/join', [EventController::class, 'join'])->whereNumber('event')->name('events.join');
            Route::get('events/{event}/calendar', [EventController::class, 'calendar'])->whereNumber('event')->name('events.calendar');
        });
    });
});
