<?php

namespace Tests\Feature\Feed;

use App\Models\Biodata;
use App\Models\Event;
use App\Models\Interest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HomeAndSamajTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_lists_what_needs_the_member_now(): void
    {
        $user = $this->member();
        $mine = Biodata::factory()->male()->forUser($user)->create();
        $other = Biodata::factory()->female()->create();
        Interest::create([
            'from_biodata_id' => $other->id, 'to_biodata_id' => $mine->id,
            'from_user_id' => $other->user_id, 'to_user_id' => $user->id, 'status' => 'sent', 'expires_at' => now()->addDays(3),
        ]);

        $this->actingAs($user)->withSession(['locale' => 'en'])->get('/home')->assertOk()
            ->assertSee('1 requests are waiting for your reply')
            ->assertSee('Approved and visible')
            ->assertSee('1 new matches in your district');
    }

    public function test_samaj_page_shows_upcoming_events(): void
    {
        Event::create(['title' => 'Vadhu var melava', 'starts_at' => now()->addDay()]);

        $this->actingAs($this->member())->get('/samaj')->assertOk()->assertSee('Vadhu var melava');
    }

    public function test_signup_requires_two_different_references(): void
    {
        $this->post('/register', ['phone' => '9876543210', 'ref1_phone' => '9000000001', 'ref2_phone' => '9000000001'])
            ->assertSessionHasErrors(['ref1_name', 'ref2_name', 'ref2_phone']);
    }

    public function test_a_photo_chosen_in_the_first_step_is_saved_with_the_new_biodata(): void
    {
        Storage::fake('public');
        $user = $this->member();

        $this->actingAs($user)->post('/biodata', [
            'added_by' => 'self', 'name' => 'Ravi', 'gender' => 'male', 'dob' => now()->subYears(28)->toDateString(),
            'marital_status' => 'never_married', 'photo_privacy' => 'members', 'contact_phone' => '9876543210',
            'photo' => UploadedFile::fake()->image('me.jpg'),
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, $user->biodatas()->firstOrFail()->photos()->count());
    }

    private function member(): User
    {
        return User::factory()->create([
            'phone' => '9'.fake()->unique()->numerify('#########'), 'role' => 'user', 'status' => 'active', 'district' => 'Pune',
        ])->refresh();
    }
}
