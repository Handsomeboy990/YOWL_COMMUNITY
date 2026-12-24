<?php

namespace Tests\Feature;

use App\Mail\EmailVerificationCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Le code de vérification d'adresse : haché en base, essais comptés par
 * compte, et une réponse d'échec qui ne passe plus pour une réussite.
 */
class EmailVerificationCodeTest extends TestCase
{
    use RefreshDatabase;

    private function unverified(): array
    {
        $user = User::factory()->create(['email' => 'membre@example.com', 'email_verified_at' => null]);
        $code = $user->issueVerificationCode();

        return [$user->fresh(), $code];
    }

    public function test_the_code_is_never_stored_in_clear(): void
    {
        [$user, $code] = $this->unverified();

        $this->assertNotSame($code, $user->email_verification_code);
        $this->assertGreaterThan(6, strlen($user->email_verification_code));
    }

    public function test_the_right_code_verifies_the_address(): void
    {
        [$user, $code] = $this->unverified();

        $this->postJson('/api/email/otp/verify', ['email' => $user->email, 'code' => $code])
            ->assertOk()
            ->assertJson(['success' => true]);

        $user->refresh();
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->email_verification_code);
    }

    public function test_a_wrong_code_is_answered_as_a_failure(): void
    {
        [$user] = $this->unverified();

        // Une erreur répondait 200, et l'interface annonçait une adresse
        // vérifiée alors qu'elle ne l'était pas.
        $this->postJson('/api/email/otp/verify', ['email' => $user->email, 'code' => '000000'])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_the_code_is_dropped_after_five_wrong_guesses(): void
    {
        [$user, $code] = $this->unverified();
        $wrong = $code === '111111' ? '222222' : '111111';

        foreach (range(1, User::VERIFICATION_MAX_ATTEMPTS) as $_) {
            $this->postJson('/api/email/otp/verify', ['email' => $user->email, 'code' => $wrong])
                ->assertStatus(422);
        }

        // Même le bon code ne passe plus : il faut en redemander un.
        $this->postJson('/api/email/otp/verify', ['email' => $user->email, 'code' => $code])
            ->assertStatus(422);

        $user->refresh();
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->email_verification_code);
    }

    public function test_the_limit_follows_the_account_and_not_the_address(): void
    {
        [$user, $code] = $this->unverified();
        $wrong = $code === '111111' ? '222222' : '111111';

        foreach (range(1, User::VERIFICATION_MAX_ATTEMPTS) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.$i])
                ->postJson('/api/email/otp/verify', ['email' => $user->email, 'code' => $wrong]);
        }

        $this->assertNull($user->fresh()->email_verification_code);
    }

    public function test_a_new_code_resets_the_counter(): void
    {
        Mail::fake();
        [$user, $code] = $this->unverified();
        $wrong = $code === '111111' ? '222222' : '111111';

        foreach (range(1, User::VERIFICATION_MAX_ATTEMPTS - 1) as $_) {
            $this->postJson('/api/email/otp/verify', ['email' => $user->email, 'code' => $wrong]);
        }

        $this->postJson('/api/email/otp/resend', ['email' => $user->email])->assertOk();

        $sent = null;
        Mail::assertSent(EmailVerificationCode::class, function (EmailVerificationCode $mail) use (&$sent) {
            $sent = $mail->code;

            return true;
        });

        $this->assertSame(0, $user->fresh()->email_verification_attempts);
        $this->postJson('/api/email/otp/verify', ['email' => $user->email, 'code' => $sent])->assertOk();
    }

    public function test_an_unknown_address_reads_like_a_wrong_code(): void
    {
        $this->postJson('/api/email/otp/verify', ['email' => 'personne@example.com', 'code' => '123456'])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'message' => 'Code invalide.']);
    }

    public function test_a_code_left_in_clear_before_the_change_is_refused(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $user->forceFill([
            'email_verification_code' => '123456',
            'email_verification_expires_at' => now()->addMinutes(10),
        ])->save();

        $this->postJson('/api/email/otp/verify', ['email' => $user->email, 'code' => '123456'])
            ->assertStatus(422);
    }
}
