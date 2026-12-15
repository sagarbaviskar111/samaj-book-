<?php

namespace Tests\Feature\Api;

use App\Models\Biodata;
use App\Models\BiodataPhoto;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Interest;
use App\Models\NewsItem;
use App\Models\Shortlist;
use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_signs_in_with_phone_and_revokes_only_that_device_token(): void
    {
        $user = $this->member(['phone' => '9123456780']);
        $otherDevice = $user->createToken('Another phone', ['mobile']);

        $login = $this->postJson('/api/v1/auth/login', [
            'phone' => '+91 91234 56780',
            'password' => 'password',
            'device_name' => 'Android test device',
        ]);
        $login->assertOk()->assertJsonPath('token_type', 'Bearer')->assertJsonPath('user.id', $user->id)
            ->assertJsonStructure(['token', 'expires_at'])->assertJsonMissingPath('user.password');

        $headers = ['Authorization' => 'Bearer '.$login->json('token')];
        $this->getJson('/api/v1/me', $headers)->assertOk()->assertJsonPath('data.phone', '9123456780');
        $this->postJson('/api/v1/auth/logout', [], $headers)->assertNoContent();
        Auth::forgetGuards();
        $this->getJson('/api/v1/me', $headers)->assertUnauthorized();

        $this->assertDatabaseMissing('personal_access_tokens', ['name' => 'Android test device']);
        $this->assertModelExists($otherDevice->accessToken);
        $this->assertDatabaseHas('login_logs', ['user_id' => $user->id, 'event' => 'logout']);
    }

    public function test_profile_returns_401_without_a_token_even_without_a_json_accept_header(): void
    {
        $this->get('/api/v1/me')->assertUnauthorized()->assertJsonStructure(['message']);
    }

    public function test_expired_token_returns_401(): void
    {
        $user = $this->member();
        $token = $user->createToken('Expired', ['mobile'], now()->subDay());

        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token->plainTextToken])->assertUnauthorized();
    }

    public function test_token_without_mobile_ability_returns_401(): void
    {
        $token = $this->member()->createToken('Limited', ['read']);

        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token->plainTextToken])->assertUnauthorized();
    }

    public function test_login_validates_json_and_rate_limits_incorrect_passwords(): void
    {
        $user = $this->member();
        $this->postJson('/api/v1/auth/login')->assertUnprocessable()
            ->assertJsonValidationErrors(['phone', 'password', 'device_name']);

        $credentials = ['phone' => $user->phone, 'password' => 'wrong password', 'device_name' => 'Android'];
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', $credentials)->assertUnprocessable()->assertJsonValidationErrors('phone');
        }

        $this->postJson('/api/v1/auth/login', $credentials)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    #[TestWith(['user', 'blocked'])]
    #[TestWith(['user', 'rejected'])]
    #[TestWith(['admin', 'active'])]
    public function test_login_returns_403_for_ineligible_accounts(string $role, string $status): void
    {
        $user = $this->member(['role' => $role, 'status' => $status]);

        $this->postJson('/api/v1/auth/login', [
            'phone' => $user->phone,
            'password' => 'password',
            'device_name' => 'Android',
        ])->assertForbidden();

        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    public function test_pending_member_can_read_approval_status_and_gets_403_for_browsing(): void
    {
        $headers = $this->tokenHeaders($this->member(['status' => 'pending']));

        $this->getJson('/api/v1/me', $headers)->assertOk()->assertJsonPath('data.status', 'pending');
        $this->getJson('/api/v1/biodatas', $headers)->assertForbidden();
        $this->getJson('/api/v1/biodatas/999999', $headers)->assertForbidden();
    }

    public function test_existing_token_loses_data_access_after_member_is_blocked(): void
    {
        $user = $this->member();
        $headers = $this->tokenHeaders($user);
        $user->forceFill(['status' => 'blocked'])->save();

        $this->getJson('/api/v1/me', $headers)->assertForbidden();
    }

    public function test_lite_search_returns_counts_and_direct_profile_and_photo_requests_return_404(): void
    {
        $viewer = $this->member();
        $headers = $this->tokenHeaders($viewer);
        $ownDraft = Biodata::factory()->forUser($viewer)->create(['status' => 'draft']);
        $candidate = Biodata::factory()->create();
        $photo = BiodataPhoto::factory()->create(['biodata_id' => $candidate->id]);

        $this->getJson('/api/v1/biodatas', $headers)->assertOk()->assertJsonPath('data', [])
            ->assertJsonPath('access', 'lite')->assertJsonPath('availability.brides', 1);
        $this->getJson('/api/v1/biodatas/mine', $headers)->assertOk()->assertJsonPath('data.0.id', $ownDraft->id);
        $this->getJson('/api/v1/biodatas/'.$candidate->id, $headers)->assertNotFound();
        $this->getJson('/api/v1/biodata-photos/'.$photo->id, $headers)->assertNotFound();
    }

    public function test_full_search_returns_matching_approved_profiles_with_paginated_safe_fields(): void
    {
        $viewer = $this->member();
        Biodata::factory()->forUser($viewer)->male()->create();
        $match = Biodata::factory()->create(['name' => 'Asha Patil', 'verified' => true, 'district' => 'Pune']);
        $photo = BiodataPhoto::factory()->create(['biodata_id' => $match->id]);
        Biodata::factory()->pending()->create(['name' => 'Asha Other', 'verified' => true, 'district' => 'Pune']);
        Biodata::factory()->create(['name' => 'Asha Desai', 'verified' => true, 'district' => 'Nashik']);
        $headers = $this->tokenHeaders($viewer);

        $this->getJson('/api/v1/biodatas?for=bride&q=Asha&district=Pune&verified=1', $headers)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $match->id)
            ->assertJsonPath('data.0.primary_photo_path', '/api/v1/biodata-photos/'.$photo->id.'?size=thumb')
            ->assertJsonPath('meta.total', 1)->assertJsonMissingPaths(['data.0.contact_phone', 'data.0.income_range', 'data.0.share_token']);
        $this->getJson('/api/v1/biodatas?for=invalid', $headers)->assertUnprocessable()->assertJsonValidationErrors('for');
        $this->getJson('/api/v1/biodatas?for=bride&q=%25', $headers)->assertOk()->assertJsonPath('data', []);
    }

    public function test_authorized_photo_route_serves_a_private_jpeg(): void
    {
        if (! function_exists('imagejpeg')) {
            $this->markTestSkipped('PHP GD JPEG support is required to exercise image rendering.');
        }

        $disk = Storage::fake('public');
        $this->app->useStoragePath($disk->path('mobile-test'));
        $viewer = $this->member();
        Biodata::factory()->forUser($viewer)->male()->create();
        $candidate = Biodata::factory()->create(['photo_privacy' => 'accepted_only']);
        $photo = BiodataPhoto::factory()->create(['biodata_id' => $candidate->id]);

        $this->get('/api/v1/biodata-photos/'.$photo->id.'?size=thumb', $this->tokenHeaders($viewer))
            ->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_authorized_photo_route_returns_503_without_jpeg_support(): void
    {
        if (function_exists('imagejpeg')) {
            $this->markTestSkipped('This check covers a runtime without GD JPEG support.');
        }

        $owner = $this->member();
        $biodata = Biodata::factory()->forUser($owner)->create();
        $photo = BiodataPhoto::factory()->create(['biodata_id' => $biodata->id]);

        $this->getJson('/api/v1/biodata-photos/'.$photo->id, $this->tokenHeaders($owner))
            ->assertStatus(503)->assertJsonPath('message', 'Biodata photos are temporarily unavailable.');
    }

    public function test_private_details_are_released_only_after_an_accepted_interest(): void
    {
        Notification::fake();
        $sender = $this->member();
        $recipient = $this->member();
        $from = Biodata::factory()->forUser($sender)->male()->create();
        $to = Biodata::factory()->forUser($recipient)->create(['contact_phone' => '9123456789', 'photo_privacy' => 'accepted_only']);
        $senderHeaders = $this->tokenHeaders($sender);

        $this->getJson('/api/v1/biodatas/'.$to->id, $senderHeaders)->assertOk()->assertJsonPaths([
            'data.contact_phone' => null, 'data.income_range' => null, 'data.photo_mode' => 'placeholder',
        ]);
        $sent = $this->postJson('/api/v1/interests', [
            'from_biodata_id' => $from->id, 'to_biodata_id' => $to->id, 'message' => 'Hello',
        ], $senderHeaders)->assertCreated()->assertJsonPath('data.direction', 'sent')->assertJsonPath('data.status', 'sent');
        $interestId = $sent->json('data.id');

        $recipientHeaders = $this->tokenHeaders($recipient);
        $this->getJson('/api/v1/interests?tab=received', $recipientHeaders)->assertOk()->assertJsonPath('data.0.id', $interestId);
        $this->postJson('/api/v1/interests/'.$interestId.'/respond', ['action' => 'accept'], $recipientHeaders)
            ->assertOk()->assertJsonPath('data.status', 'accepted');
        Auth::forgetGuards();
        $this->getJson('/api/v1/biodatas/'.$to->id, $senderHeaders)->assertOk()->assertJsonPaths([
            'data.contact_phone' => '9123456789', 'data.income_range' => '5_10', 'data.photo_mode' => 'clear',
        ]);
        $this->assertDatabaseHas('interests', ['id' => $interestId, 'status' => 'accepted']);
        Notification::assertSentTo($recipient, GeneralNotification::class);
        Notification::assertSentTo($sender, GeneralNotification::class);
    }

    public function test_interest_mutations_are_scoped_to_the_appropriate_participant(): void
    {
        $sender = $this->member();
        $recipient = $this->member();
        $outsider = $this->member();
        $from = Biodata::factory()->forUser($sender)->male()->create();
        $to = Biodata::factory()->forUser($recipient)->create();
        $interest = Interest::create([
            'from_biodata_id' => $from->id, 'to_biodata_id' => $to->id,
            'from_user_id' => $sender->id, 'to_user_id' => $recipient->id, 'status' => 'sent',
        ]);
        $path = '/api/v1/interests/'.$interest->id;
        $outsiderHeaders = $this->tokenHeaders($outsider);

        $this->getJson('/api/v1/interests', $outsiderHeaders)->assertOk()->assertJsonPath('data', []);
        $this->postJson('/api/v1/interests', ['from_biodata_id' => $from->id, 'to_biodata_id' => $to->id], $outsiderHeaders)->assertUnprocessable();
        $this->postJson($path.'/respond', ['action' => 'accept'], $outsiderHeaders)->assertNotFound();
        $this->postJson($path.'/withdraw', [], $this->tokenHeaders($recipient))->assertNotFound();
        $this->postJson($path.'/withdraw', [], $this->tokenHeaders($sender))->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->postJson($path.'/respond', ['action' => 'accept'], $this->tokenHeaders($recipient))->assertUnprocessable();
        $this->assertDatabaseHas('interests', ['id' => $interest->id, 'status' => 'withdrawn']);
    }

    public function test_bootstrap_without_a_token_returns_401_json(): void
    {
        $this->get('/api/v1/bootstrap')->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_bootstrap_returns_the_same_data_as_the_single_endpoints_for_an_approved_member(): void
    {
        $user = $this->member();
        Biodata::factory()->male()->forUser($user)->create();
        $candidate = Biodata::factory()->female()->create(['name' => 'Bootstrap Candidate']);
        Shortlist::create(['user_id' => $user->id, 'biodata_id' => $candidate->id]);

        $author = $this->member();
        $post = $author->posts()->create(['body' => 'Visible community post', 'visibility' => 'members', 'status' => 'visible']);
        $news = NewsItem::create(['type' => 'news', 'title' => 'Community update', 'body' => 'News details']);
        $event = Event::create(['title' => 'Community gathering', 'starts_at' => now()->addDay(), 'place' => 'Pune']);
        EventRegistration::create(['event_id' => $event->id, 'user_id' => $user->id]);
        $user->notify(new GeneralNotification('system', 'Welcome', 'Notice details', null));
        $headers = $this->tokenHeaders($user);

        $response = $this->getJson('/api/v1/bootstrap', $headers)->assertOk()
            ->assertJsonStructure(['user', 'is_approved', 'unread_notifications', 'options', 'stats', 'posts', 'news', 'profiles', 'events', 'notifications'])
            ->assertJsonPath('is_approved', true)
            ->assertJsonPath('unread_notifications', 1)
            ->assertJsonPath('posts.0.id', $post->id)
            ->assertJsonPath('news.0.id', $news->id)
            ->assertJsonPath('profiles.0.id', $candidate->id)
            ->assertJsonPath('profiles.0.shortlisted', true)
            ->assertJsonPath('events.0.id', $event->id)
            ->assertJsonPath('events.0.registration_open', true)
            ->assertJsonPath('events.0.registered', true)
            ->assertJsonPath('notifications.0.message', 'Notice details')
            ->assertJsonPath('notifications.0.unread', true);

        $this->assertSame($this->getJson('/api/v1/me', $headers)->json('data'), $response->json('user'));
        $this->assertSame($this->getJson('/api/v1/meta/options', $headers)->json(), $response->json('options'));
        $this->assertSame($this->getJson('/api/v1/me/stats', $headers)->json('data'), $response->json('stats'));
    }

    public function test_bootstrap_for_a_pending_member_has_read_only_feed_data_and_no_stats(): void
    {
        $pending = $this->member(['status' => 'pending']);
        $author = $this->member();
        $post = $author->posts()->create(['body' => 'Members post', 'visibility' => 'members', 'status' => 'visible']);
        $news = NewsItem::create(['type' => 'news', 'title' => 'Pending member news']);
        $headers = $this->tokenHeaders($pending);

        $this->getJson('/api/v1/bootstrap', $headers)->assertOk()
            ->assertJsonPath('is_approved', false)
            ->assertJsonPath('user.status', 'pending')
            ->assertJsonPath('stats', null)
            ->assertJsonPath('posts.0.id', $post->id)
            ->assertJsonPath('news.0.id', $news->id)
            ->assertJsonPath('profiles', [])
            ->assertJsonPath('events', []);
    }

    public function test_post_like_matches_put_like(): void
    {
        $author = $this->member();
        $post = $author->posts()->create(['body' => 'Namaskar', 'visibility' => 'members', 'status' => 'visible']);
        $headers = $this->tokenHeaders($this->member());
        $path = '/api/v1/posts/'.$post->id.'/like';

        $this->postJson($path, [], $headers)->assertOk()->assertExactJson(['liked' => true, 'count' => 1]);
        $this->postJson($path, [], $headers)->assertOk()->assertExactJson(['liked' => true, 'count' => 1]);
        $this->putJson($path, [], $headers)->assertOk()->assertExactJson(['liked' => true, 'count' => 1]);
        $this->assertDatabaseCount('likes', 1);
    }

    public function test_post_shortlist_matches_put_shortlist(): void
    {
        $viewer = $this->member();
        Biodata::factory()->forUser($viewer)->male()->create();
        $candidate = Biodata::factory()->create();
        $headers = $this->tokenHeaders($viewer);
        $path = '/api/v1/shortlist/'.$candidate->id;

        $this->postJson($path, [], $headers)->assertOk()->assertExactJson(['shortlisted' => true]);
        $this->postJson($path, [], $headers)->assertOk()->assertExactJson(['shortlisted' => true]);
        $this->putJson($path, [], $headers)->assertOk()->assertExactJson(['shortlisted' => true]);
        $this->assertDatabaseCount('shortlists', 1);
    }

    public function test_login_token_opens_me_and_bootstrap(): void
    {
        $user = $this->member();

        $token = $this->postJson('/api/v1/auth/login', ['phone' => $user->phone, 'password' => 'password', 'device_name' => 'Android'])
            ->assertOk()->json('token');
        $headers = ['Authorization' => 'Bearer '.$token];

        $this->getJson('/api/v1/me', $headers)->assertOk()->assertJsonPath('data.id', $user->id);
        $this->getJson('/api/v1/bootstrap', $headers)->assertOk()->assertJsonPath('user.id', $user->id);
    }

    private function member(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['phone' => '8'.fake()->unique()->numerify('#########'), 'status' => 'active']);
    }

    private function tokenHeaders(User $user): array
    {
        Auth::forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('Android', ['mobile'])->plainTextToken];
    }
}
