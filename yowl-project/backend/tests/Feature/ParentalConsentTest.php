<?php

namespace Tests\Feature;

use App\Mail\ParentalConsentConfirmed;
use App\Mail\ParentalConsentRequest;
use App\Models\ParentalConsent;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Accord parental d'un membre de moins de 18 ans (Code du numérique, art. 446).
 */
class ParentalConsentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client', 'web');
        Role::findOrCreate('admin', 'web');
    }

    private function register(array $extra = [])
    {
        return $this->postJson('/api/register', array_merge([
            'username' => 'jeune'.rand(1000, 9999),
            'fullname' => 'Jeune Membre',
            'email' => 'jeune@example.com',
            'password' => 'Password-1234',
            'password_confirmation' => 'Password-1234',
            'birthdate' => now()->subYears(12)->format('Y-m-d'),
            'guardian_email' => 'parent@example.com',
        ], $extra));
    }

    /** Le jeton en clair n'existe que dans l'email : on le reprend de là. */
    private function tokenFromMail(): string
    {
        $token = null;
        Mail::assertSent(ParentalConsentRequest::class, function ($mail) use (&$token) {
            $token = basename($mail->url);

            return $mail->hasTo('parent@example.com');
        });

        return $token;
    }

    public function test_a_child_of_any_age_can_register_with_a_parent_address(): void
    {
        Mail::fake();

        $this->register(['birthdate' => now()->subYears(8)->format('Y-m-d')])
            ->assertStatus(200)
            ->assertJsonPath('parental_consent.status', 'pending');

        $this->assertDatabaseHas('parental_consents', ['guardian_email' => 'parent@example.com', 'status' => 'pending']);
        Mail::assertSent(ParentalConsentRequest::class);
    }

    public function test_a_minor_without_a_parent_address_is_refused(): void
    {
        Mail::fake();
        $this->register(['guardian_email' => null])->assertStatus(422);
        $this->register(['guardian_email' => 'jeune@example.com'])->assertStatus(422);
    }

    public function test_an_adult_needs_no_parent(): void
    {
        Mail::fake();
        $this->register(['birthdate' => now()->subYears(19)->format('Y-m-d'), 'guardian_email' => null])
            ->assertStatus(200)
            ->assertJsonPath('parental_consent', null);
        Mail::assertNotSent(ParentalConsentRequest::class);
    }

    public function test_an_implausible_birthdate_is_refused(): void
    {
        Mail::fake();
        $this->register(['birthdate' => now()->addDay()->format('Y-m-d')])->assertStatus(422);
        $this->register(['birthdate' => now()->subYears(130)->format('Y-m-d'), 'guardian_email' => null])->assertStatus(422);
    }

    public function test_a_minor_reads_but_cannot_publish_until_the_parent_accepts(): void
    {
        Mail::fake();
        $this->register()->assertStatus(200);
        $token = $this->tokenFromMail();
        $minor = User::where('email', 'jeune@example.com')->firstOrFail();

        $this->actingAs($minor, 'sanctum')
            ->postJson('/api/comments', ['content' => 'Salut', 'review_id' => Review::factory()->create()->id])
            ->assertStatus(403)
            ->assertJsonPath('code', 'accord_parental_requis');
        $this->actingAs($minor, 'sanctum')->getJson('/api/reviews')->assertStatus(200);

        $this->getJson("/api/accord-parental/$token")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.member.username', $minor->username);

        $this->postJson("/api/accord-parental/$token/accepter")->assertStatus(200);
        Mail::assertSent(ParentalConsentConfirmed::class);

        $consent = ParentalConsent::firstOrFail();
        $this->assertSame('granted', $consent->status);
        $this->assertNotNull($consent->decided_at);
        $this->assertNotNull($consent->decided_ip);
        $this->assertSame(ParentalConsent::TEXT_VERSION, $consent->text_version);
        $this->assertFalse($minor->fresh()->awaitsParentalConsent());
    }

    public function test_a_refusal_erases_the_account(): void
    {
        Mail::fake();
        $this->register()->assertStatus(200);
        $token = $this->tokenFromMail();

        $this->postJson("/api/accord-parental/$token/refuser")->assertStatus(200);

        $minor = User::where('fullname', 'Membre supprimé')->firstOrFail();
        $this->assertNotNull($minor->anonymized_at);
        $this->assertNull($minor->birthdate);
        $this->postJson("/api/accord-parental/$token/accepter")->assertStatus(410);
    }

    public function test_a_parent_can_withdraw_and_the_account_goes_with_its_posts(): void
    {
        Mail::fake();
        $this->register()->assertStatus(200);
        $token = $this->tokenFromMail();
        $this->postJson("/api/accord-parental/$token/accepter")->assertStatus(200);
        $minor = User::where('email', 'jeune@example.com')->firstOrFail();
        $review = Review::factory()->create(['user_id' => $minor->id]);

        $this->postJson("/api/accord-parental/$token/retirer")->assertStatus(200);

        $this->assertNotNull($minor->fresh()->anonymized_at);
        $this->assertDatabaseMissing('reviews', ['id' => $review->id]);
        $this->assertDatabaseMissing('parental_consents', ['user_id' => $minor->id]);
    }

    public function test_an_expired_link_cannot_be_used(): void
    {
        Mail::fake();
        $this->register()->assertStatus(200);
        $token = $this->tokenFromMail();
        ParentalConsent::query()->update(['link_expires_at' => now()->subMinute()]);

        $this->getJson("/api/accord-parental/$token")->assertJsonPath('data.status', 'expired');
        $this->postJson("/api/accord-parental/$token/accepter")->assertStatus(410);
    }

    public function test_an_unknown_token_answers_404(): void
    {
        $this->getJson('/api/accord-parental/inconnu')->assertStatus(404);
    }

    public function test_the_minor_can_resend_the_request_without_extending_the_deadline(): void
    {
        Mail::fake();
        $this->register()->assertStatus(200);
        $minor = User::where('email', 'jeune@example.com')->firstOrFail();
        $first = ParentalConsent::firstOrFail()->requested_at;
        $this->travel(3)->days();

        $this->actingAs($minor, 'sanctum')
            ->postJson('/api/accord-parental/renvoyer', ['guardian_email' => 'autre.parent@example.com'])
            ->assertStatus(200);

        $this->assertSame(1, ParentalConsent::where('status', 'pending')->count());
        $consent = ParentalConsent::where('status', 'pending')->firstOrFail();
        $this->assertSame('autre.parent@example.com', $consent->guardian_email);
        $this->assertTrue($consent->requested_at->equalTo($first));
    }

    public function test_the_age_of_a_minor_never_reaches_the_public_profile(): void
    {
        Mail::fake();
        $this->register()->assertStatus(200);
        $minor = User::where('email', 'jeune@example.com')->firstOrFail();

        $data = $this->getJson('/api/membres/'.$minor->username)->assertStatus(200)->json('data');

        $this->assertTrue($data['noindex']);
        $this->assertArrayNotHasKey('birthdate', $data);
    }

    public function test_the_data_export_holds_the_proof_of_consent(): void
    {
        Mail::fake();
        $this->register()->assertStatus(200);
        $minor = User::where('email', 'jeune@example.com')->firstOrFail();

        $this->actingAs($minor, 'sanctum')->getJson('/api/mes-donnees/export')
            ->assertStatus(200)
            ->assertJsonPath('accord_parental.0.adresse_du_parent', 'parent@example.com');
    }
}
