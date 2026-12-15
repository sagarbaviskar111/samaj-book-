<?php

namespace Tests\Feature\Api;

use App\Models\Biodata;
use App\Models\Event;
use App\Models\Interest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MemberApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_pending_member_with_read_only_access(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Asha Patil', 'phone' => '+91 98765 43210', 'password' => 'secret123', 'password_confirmation' => 'secret123',
            'state' => 'Maharashtra', 'district' => 'Pune', 'city' => 'Pune', 'ref1_name' => 'Ref One', 'ref1_phone' => '9000000001', 'ref2_name' => 'Ref Two', 'ref2_phone' => '9000000002', 'consent' => true, 'device_name' => 'Pixel',
        ]);

        $response->assertCreated()->assertJsonPath('user.status', 'pending')->assertJsonPath('user.phone', '9876543210');
        $headers = ['Authorization' => 'Bearer '.$response->json('token')];
        $this->getJson('/api/v1/posts', $headers)->assertOk();
        $this->postJson('/api/v1/posts', ['body' => 'Hi', 'visibility' => 'members'], $headers)->assertForbidden();
        $this->getJson('/api/v1/biodatas', $headers)->assertForbidden();
    }

    public function test_dropdown_options_are_public_and_translated(): void
    {
        $this->getJson('/api/v1/meta/options', ['Accept-Language' => 'en'])->assertOk()
            ->assertJsonPath('data.genders.0.value', 'male')
            ->assertJsonPath('limits.max_biodatas', 5);
        $this->getJson('/api/v1/success-stories')->assertOk()->assertJsonPath('data', []);
    }

    public function test_changing_the_password_signs_out_other_devices_and_refresh_rotates_the_token(): void
    {
        $user = $this->member();
        $other = $user->createToken('Old phone', ['mobile'])->accessToken;
        $token = $user->createToken('This phone', ['mobile'])->plainTextToken;

        $this->postJson('/api/v1/me', [
            'name' => 'New Name', 'state' => 'Maharashtra', 'district' => 'Pune', 'city' => 'Pune',
            'current_password' => 'password', 'password' => 'another-secret', 'password_confirmation' => 'another-secret',
        ], ['Authorization' => 'Bearer '.$token])->assertOk()->assertJsonPath('data.name', 'New Name');
        $this->assertModelMissing($other);

        $fresh = $this->postJson('/api/v1/auth/refresh', [], ['Authorization' => 'Bearer '.$token])->assertOk()->json('token');
        Auth::forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
        Auth::forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$fresh])->assertOk();
    }

    public function test_account_deletion_needs_the_password_and_removes_tokens(): void
    {
        $user = $this->member();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('Phone', ['mobile'])->plainTextToken];

        $this->deleteJson('/api/v1/me', ['password' => 'wrong'], $headers)->assertJsonValidationErrors('password');
        $this->deleteJson('/api/v1/me', ['password' => 'password'], $headers)->assertNoContent();

        $this->assertModelMissing($user);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_owner_creates_edits_and_changes_the_status_of_a_biodata(): void
    {
        $this->signIn($this->member());
        $payload = [
            'added_by' => 'self', 'name' => 'Ravi', 'gender' => 'male', 'dob' => now()->subYears(28)->toDateString(),
            'marital_status' => 'never_married', 'photo_privacy' => 'members', 'contact_phone' => '9876543210', 'manglik' => false,
        ];

        $id = $this->postJson('/api/v1/biodatas', $payload)->assertCreated()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.manglik', false)->json('data.id');
        $this->putJson("/api/v1/biodatas/{$id}", ['name' => 'Ravi K'] + $payload)->assertOk()->assertJsonPath('data.name', 'Ravi K');
        $this->postJson("/api/v1/biodatas/{$id}/status", ['action' => 'pause'])->assertUnprocessable();

        Biodata::whereKey($id)->update(['status' => 'approved']);
        $this->postJson("/api/v1/biodatas/{$id}/status", ['action' => 'pause'])->assertOk()->assertJsonPath('data.status', 'paused');
        $this->deleteJson("/api/v1/biodatas/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('biodatas', ['id' => $id]);
    }

    public function test_members_cannot_change_or_share_someone_elses_biodata(): void
    {
        $biodata = Biodata::factory()->create();
        $this->signIn($this->member());

        $this->postJson("/api/v1/biodatas/{$biodata->id}/status", ['action' => 'married'])->assertForbidden();
        $this->deleteJson("/api/v1/biodatas/{$biodata->id}")->assertForbidden();
        $this->getJson("/api/v1/biodatas/{$biodata->id}/share")->assertForbidden();
        $this->getJson("/api/v1/biodatas/{$biodata->id}/pdf")->assertForbidden();
    }

    public function test_owner_manages_photos_and_the_share_link(): void
    {
        if (! function_exists('imagejpeg')) {
            $this->markTestSkipped('PHP GD JPEG support is required to exercise image uploads.');
        }

        Storage::fake('public');
        $user = $this->member();
        $biodata = Biodata::factory()->forUser($user)->create();
        $this->signIn($user);

        $this->getJson("/api/v1/biodatas/{$biodata->id}/share")->assertOk()
            ->assertJsonPath('enabled', true)->assertJsonPath('pdf_path', "/api/v1/biodatas/{$biodata->id}/pdf");

        $photos = $this->post("/api/v1/biodatas/{$biodata->id}/photos", [
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.photos');

        $this->postJson("/api/v1/biodata-photos/{$photos[1]['id']}/primary")->assertOk()->assertJsonPath('data.photos.0.id', $photos[1]['id']);
        $this->deleteJson("/api/v1/biodata-photos/{$photos[1]['id']}")->assertOk()->assertJsonCount(1, 'data.photos');
    }

    public function test_search_filters_shortlists_and_accepted_interest_opens_the_kundli(): void
    {
        $user = $this->member();
        $mine = Biodata::factory()->male()->forUser($user)->create();
        $match = Biodata::factory()->female()->create(['height_cm' => 165]);
        Biodata::factory()->female()->create(['height_cm' => 150]);
        $this->signIn($user);

        $this->getJson('/api/v1/biodatas?height_min=160&sort=match')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $match->id)->assertJsonPath('data.0.is_shortlisted', false);

        $this->putJson("/api/v1/shortlist/{$match->id}")->assertOk()->assertJsonPath('shortlisted', true);
        $this->putJson("/api/v1/shortlist/{$match->id}")->assertOk()->assertJsonPath('shortlisted', true);
        $this->getJson('/api/v1/shortlist')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("/api/v1/shortlist/{$match->id}")->assertOk()->assertJsonPath('shortlisted', false);

        $interest = Interest::create([
            'from_biodata_id' => $mine->id, 'to_biodata_id' => $match->id,
            'from_user_id' => $user->id, 'to_user_id' => $match->user_id, 'status' => 'sent',
        ]);
        $this->getJson("/api/v1/interests/{$interest->id}/kundli")->assertForbidden();
        $interest->update(['status' => 'accepted']);
        $this->getJson("/api/v1/interests/{$interest->id}/kundli")->assertOk()->assertJsonPath('data.boy.biodata_id', $mine->id);
        $this->getJson('/api/v1/interests')->assertOk()
            ->assertJsonPath('data.0.contact_phone', $match->contact_phone)->assertJsonPath('counts.accepted', 1);
        $this->postJson("/api/v1/interests/{$interest->id}/help")->assertOk();
    }

    public function test_looking_for_profile_is_saved_and_removed(): void
    {
        $this->signIn($this->member());

        $this->putJson('/api/v1/looking-for', ['for_whom' => 'son', 'looking_for' => 'bride'])->assertOk()->assertJsonPath('data.for_whom', 'son');
        $this->deleteJson('/api/v1/looking-for')->assertNoContent();
        $this->getJson('/api/v1/looking-for')->assertOk()->assertJsonPath('data', null);
    }

    public function test_feed_post_like_comment_report_and_notification_flow(): void
    {
        $author = $this->member();
        $reader = $this->member();
        $this->signIn($author);
        $post = $this->postJson('/api/v1/posts', ['body' => 'Namaskar', 'visibility' => 'members'])->assertCreated()->json('data.id');

        $this->signIn($reader);
        $this->putJson("/api/v1/posts/{$post}/like")->assertOk()->assertJsonPath('count', 1);
        $this->putJson("/api/v1/posts/{$post}/like")->assertOk()->assertJsonPath('count', 1);
        $comment = $this->postJson("/api/v1/posts/{$post}/comments", ['body' => 'Welcome'])->assertCreated()->json('data.id');
        $this->getJson("/api/v1/posts/{$post}/comments")->assertOk()->assertJsonPath('data.0.can_delete', true);
        $this->getJson('/api/v1/posts')->assertOk()->assertJsonPath('data.0.liked_by_me', true);
        $this->postJson('/api/v1/reports', ['target_type' => 'post', 'target_id' => $post])->assertOk()->assertJsonPath('duplicate', false);
        $this->deleteJson("/api/v1/posts/{$post}")->assertForbidden();
        $this->deleteJson("/api/v1/comments/{$comment}")->assertNoContent();
        $this->deleteJson("/api/v1/posts/{$post}/like")->assertOk()->assertJsonPath('count', 0);

        $this->signIn($author);
        $list = $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('unread_count', 2)
            ->assertJsonPath('data.0.target.screen', 'post')->assertJsonPath('data.0.target.id', $post);
        $this->postJson('/api/v1/notifications/'.$list->json('data.0.id').'/read')->assertOk();
        $this->postJson('/api/v1/notifications/read-all')->assertNoContent();
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('unread_count', 0);
        $this->putJson('/api/v1/notification-preferences', ['preferences' => ['like' => false]])->assertOk()
            ->assertJsonPath('data.like', false)->assertJsonPath('data.comment', true);
        $this->getJson('/api/v1/me/stats')->assertOk()->assertJsonPath('data.posts', 1);
        $this->deleteJson("/api/v1/posts/{$post}")->assertNoContent();
        $this->assertDatabaseCount('posts', 0);
    }

    public function test_city_only_posts_are_hidden_from_other_cities(): void
    {
        $author = $this->member(['city' => 'Nagpur']);
        $post = $author->posts()->create(['body' => 'Local', 'visibility' => 'city', 'status' => 'visible']);
        $this->signIn($this->member(['city' => 'Pune']));

        $this->getJson('/api/v1/posts')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/posts/{$post->id}")->assertNotFound();
        $this->putJson("/api/v1/posts/{$post->id}/like")->assertNotFound();
        $this->getJson("/api/v1/posts/{$post->id}/comments")->assertNotFound();
    }

    public function test_follow_and_member_profile_never_expose_contact_details(): void
    {
        $other = $this->member();
        $me = $this->member();
        $this->signIn($me);

        $this->getJson('/api/v1/members/suggestions')->assertOk()->assertJsonPath('data.0.id', $other->id);
        $this->putJson("/api/v1/members/{$other->id}/follow")->assertOk()->assertJsonPath('followers', 1);
        $this->signIn($me); // a real request loads the member afresh
        $this->getJson("/api/v1/members/{$other->id}")->assertOk()->assertJsonPath('data.is_following', true)
            ->assertJsonMissingPath('data.phone')->assertJsonMissingPath('data.email');
        $this->getJson("/api/v1/members/{$other->id}/followers")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/members/{$other->id}/following")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/members/{$other->id}/posts")->assertOk();
        $this->deleteJson("/api/v1/members/{$other->id}/follow")->assertOk()->assertJsonPath('following', false);
    }

    public function test_event_join_link_is_given_only_after_registration(): void
    {
        $event = Event::create(['title' => 'Melava', 'starts_at' => now()->addHour(), 'join_url' => 'https://example.com/join']);
        Event::create(['title' => 'Elsewhere', 'starts_at' => now()->addDay(), 'area' => 'Nagpur']);
        $this->signIn($this->member());

        $this->getJson('/api/v1/events')->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.join_url');
        $this->getJson('/api/v1/events/reminders')->assertOk()->assertJsonPath('register.id', $event->id);
        $this->postJson("/api/v1/events/{$event->id}/join")->assertUnprocessable();
        $this->postJson("/api/v1/events/{$event->id}/register")->assertOk()
            ->assertJsonPath('data.is_registered', true)->assertJsonPath('registered', true);
        $this->postJson("/api/v1/events/{$event->id}/join")->assertOk()->assertJsonPath('join_url', 'https://example.com/join');
        $this->get("/api/v1/events/{$event->id}/calendar")->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $this->deleteJson("/api/v1/events/{$event->id}/register")->assertOk()
            ->assertJsonPath('data.is_registered', false)->assertJsonPath('registered', false);
    }

    /** @param array<string, mixed> $attributes */
    private function member(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'phone' => '9'.fake()->unique()->numerify('#########'),
            'role' => 'user',
            'status' => 'active',
            'city' => 'Pune',
            'district' => 'Pune',
        ])->refresh();
    }

    private function signIn(User $user): void
    {
        Sanctum::actingAs($user->fresh(), ['mobile']);
    }
}
