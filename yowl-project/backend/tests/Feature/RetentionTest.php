<?php

namespace Tests\Feature;

use App\Mail\InactivityWarning;
use App\Models\AuditLog;
use App\Models\ParentalConsent;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Durées de conservation (Code du numérique, articles 383 et 433).
 */
class RetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_inactive_member_is_warned_then_erased_with_their_posts(): void
    {
        Mail::fake();
        $member = User::factory()->create(['last_login_at' => now()->subMonths(24)->addDays(10)]);
        $review = Review::factory()->create(['user_id' => $member->id]);

        $this->artisan('yowl:enforce-retention')->assertExitCode(0);
        Mail::assertSent(InactivityWarning::class, fn ($m) => $m->hasTo($member->email));
        $this->assertNotNull($member->fresh()->inactivity_warned_at);
        $this->assertNull($member->fresh()->anonymized_at);

        // Trente jours plus tard, toujours sans connexion.
        $this->travel(31)->days();
        $this->artisan('yowl:enforce-retention')->assertExitCode(0);

        $this->assertNotNull($member->fresh()->anonymized_at);
        $this->assertDatabaseMissing('reviews', ['id' => $review->id]);
    }

    public function test_a_recent_member_and_an_admin_are_left_alone(): void
    {
        Mail::fake();
        Role::findOrCreate('admin', 'web');
        $recent = User::factory()->create(['last_login_at' => now()->subMonths(3)]);
        $admin = User::factory()->create(['last_login_at' => now()->subYears(5)]);
        $admin->assignRole('admin');

        $this->artisan('yowl:enforce-retention')->assertExitCode(0);
        $this->travel(40)->days();
        $this->artisan('yowl:enforce-retention')->assertExitCode(0);

        Mail::assertNothingSent();
        $this->assertNull($recent->fresh()->anonymized_at);
        $this->assertNull($admin->fresh()->anonymized_at);
    }

    public function test_signing_in_cancels_the_warning(): void
    {
        Mail::fake();
        $member = User::factory()->create(['last_login_at' => now()->subMonths(24)->addDays(10)]);
        $this->artisan('yowl:enforce-retention');
        $this->assertNotNull($member->fresh()->inactivity_warned_at);

        $this->postJson('/api/login', ['email' => $member->email, 'password' => 'password'])->assertStatus(200);

        $member->refresh();
        $this->assertNull($member->inactivity_warned_at);
        $this->assertTrue($member->last_login_at->isToday());
    }

    public function test_a_minor_without_consent_after_30_days_is_erased(): void
    {
        $minor = User::factory()->create(['birthdate' => now()->subYears(14)->format('Y-m-d')]);
        ParentalConsent::request($minor, 'parent@example.com');
        $this->travel(31)->days();

        $this->artisan('yowl:enforce-retention')->assertExitCode(0);

        $this->assertNotNull($minor->fresh()->anonymized_at);
    }

    public function test_the_admin_log_is_pruned_after_its_period(): void
    {
        (new AuditLog)->forceFill(['action' => 'ancien', 'created_at' => now()->subMonths(13)])->save();
        (new AuditLog)->forceFill(['action' => 'recent', 'created_at' => now()->subMonths(2)])->save();

        $this->artisan('yowl:enforce-retention')->assertExitCode(0);

        $this->assertDatabaseMissing('audit_logs', ['action' => 'ancien']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'recent']);
    }
}
