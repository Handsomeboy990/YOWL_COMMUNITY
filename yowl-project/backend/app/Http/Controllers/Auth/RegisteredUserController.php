<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Api\ParentalConsentController;
use App\Http\Controllers\Controller;
use App\Mail\EmailVerificationCode;
use App\Models\User;
use App\Support\MailDelivery;
use App\Support\Settings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

class RegisteredUserController extends Controller
{
    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request)
    {
        if (! Settings::get('registration.open')) {
            return response()->json([
                'success' => false,
                'message' => 'Les inscriptions sont momentanément fermées.',
            ], 403);
        }

        try {
            $request->validate([
                'username' => ['required', 'string', 'max:255', 'min:3', 'unique:users,username'],
                'fullname' => ['required', 'string', 'max:255', 'min:5'],
                'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
                'password' => ['required', 'confirmed', Rules\Password::defaults()],
                'birthdate' => $this->birthdateRules(),
                // Un mineur donne l'adresse d'un parent, qui doit accepter le
                // compte (Code du numérique, article 446).
                'guardian_email' => [
                    Rule::requiredIf(fn () => $this->isMinorBirthdate($request->input('birthdate'))),
                    'nullable', 'string', 'lowercase', 'email', 'max:255', 'different:email',
                ],
            ], [
                'guardian_email.required' => "Comme tu as moins de 18 ans, indique l'adresse email d'un parent : il devra accepter ton compte.",
                'guardian_email.different' => "L'adresse du parent doit être différente de la tienne.",
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first(),
                'error' => $e->errors(),
            ], 422);
        }

        $user = User::create([
            'username' => $request->username,
            'fullname' => $request->fullname,
            'email' => $request->email,
            'password' => Hash::make($request->string('password')),
            'birthdate' => $request->birthdate,
        ]);

        // assigner le role
        $user->assignRole('client');

        // Compte d'un mineur : lecture seule jusqu'à l'accord d'un parent.
        $parentalConsent = null;
        if ($user->isMinor()) {
            $parentalConsent = ParentalConsentController::sendRequest($user, (string) $request->input('guardian_email'));
        }

        // Génération OTP (6 chiffres)
        $code = $user->issueVerificationCode();

        // Envoi de l'email de vérification. Le compte est déjà enregistré :
        // un relais SMTP injoignable ne doit pas faire perdre l'inscription,
        // seulement le code, qui se redemande.
        $remis = MailDelivery::attempt(
            fn () => Mail::to($user->email)->send(new EmailVerificationCode($code)),
            ['action' => 'verification a l inscription', 'user' => $user->id],
        );

        event(new Registered($user));

        if (! $remis) {
            return response()->json([
                'success' => true,
                'delivered' => false,
                'parental_consent' => $parentalConsent,
                'message' => "Ton compte est créé, mais le code de vérification n'a pas pu partir. "
                    .'Demande un nouveau code dans quelques minutes.',
            ], 202);
        }

        return response()->json([
            'success' => true,
            'delivered' => true,
            'parental_consent' => $parentalConsent,
            'message' => $parentalConsent
                ? "Code de vérification envoyé à ton email. Une demande d'accord est partie à ton parent : tant qu'il n'a pas accepté, ton compte reste en lecture seule."
                : 'Code de vérification envoyé à votre email.',
        ]);
    }

    /**
     * Birthdate rules.
     *
     * No minimum or maximum age any more: a member under 18 registers with
     * the agreement of a parent instead. The date only has to be plausible.
     *
     * @return array<int, string>
     */
    private function birthdateRules(): array
    {
        return ['required', 'date', 'before:today', 'after:'.now()->subYears(120)->format('Y-m-d')];
    }

    private function isMinorBirthdate(mixed $birthdate): bool
    {
        if (! is_string($birthdate) || $birthdate === '') {
            return false;
        }

        try {
            return Carbon::parse($birthdate)->addYears(User::MAJORITY_AGE)->isFuture();
        } catch (\Throwable) {
            return false;
        }
    }
}
