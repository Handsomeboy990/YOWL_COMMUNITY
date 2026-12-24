<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\ParentalConsentConfirmed;
use App\Mail\ParentalConsentRequest;
use App\Models\AuditLog;
use App\Models\ParentalConsent;
use App\Models\User;
use App\Support\AccountEraser;
use App\Support\MailDelivery;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * L'accord d'un parent pour le compte d'un membre de moins de 18 ans.
 *
 * Code du numérique du Bénin, article 446. Le parent reçoit un lien, voit ce
 * que fait la communauté et ce qu'elle garde, puis accepte ou refuse. Un
 * refus, un retrait ou l'absence de réponse effacent le compte.
 */
class ParentalConsentController extends Controller
{
    /**
     * Crée la demande et l'envoie au parent.
     *
     * @return array{status: string, guardian_email: string, delivered: bool}
     */
    public static function sendRequest(User $user, string $guardianEmail): array
    {
        // Une seule demande ouverte à la fois : un nouvel envoi remplace la
        // précédente, dont le lien cesse de marcher.
        $user->parentalConsents()->where('status', ParentalConsent::PENDING)->delete();

        [$consent, $token] = ParentalConsent::request($user, $guardianEmail);
        $community = (string) Settings::get('community.name', 'YOWL');

        $delivered = MailDelivery::attempt(
            fn () => Mail::to($consent->guardian_email)->send(new ParentalConsentRequest(
                $user->username,
                $user->fullname,
                self::url($token),
                ParentalConsent::LINK_DAYS,
                $community,
            )),
            ['action' => 'demande d accord parental', 'user' => $user->id],
        );

        return ['status' => ParentalConsent::PENDING, 'guardian_email' => self::mask($consent->guardian_email), 'delivered' => $delivered];
    }

    /**
     * Où en est la demande, pour le membre mineur.
     */
    public function state(Request $request)
    {
        $user = $request->user();
        $consent = $user->latestParentalConsent();

        return response()->json([
            'success' => true,
            'data' => [
                'minor' => $user->isMinor(),
                'required' => $user->awaitsParentalConsent(),
                'status' => $consent?->status,
                'guardian_email' => $consent ? self::mask($consent->guardian_email) : null,
                'requested_at' => $consent?->requested_at,
                'deadline' => $consent && $consent->isPending() ? $consent->requested_at->copy()->addDays(ParentalConsent::WAIT_DAYS) : null,
            ],
        ]);
    }

    /**
     * Renvoie la demande, au même parent ou à une autre adresse.
     */
    public function resend(Request $request)
    {
        $user = $request->user();
        if (! $user->awaitsParentalConsent()) {
            return response()->json(['success' => false, 'message' => "Ton compte n'attend aucun accord."], 422);
        }

        $latest = $user->latestParentalConsent();
        $data = $request->validate([
            'guardian_email' => ['nullable', 'string', 'lowercase', 'email', 'max:255', 'not_in:'.$user->email],
        ], [
            'guardian_email.not_in' => "L'adresse du parent doit être différente de la tienne.",
        ]);
        $email = $data['guardian_email'] ?? $latest?->guardian_email;
        if (! $email) {
            return response()->json(['success' => false, 'message' => "Indique l'adresse email d'un parent."], 422);
        }

        // Le délai de 30 jours court depuis la première demande : renvoyer
        // ne le prolonge pas.
        $first = $user->parentalConsents()->oldest('requested_at')->value('requested_at');
        $result = self::sendRequest($user, $email);
        if ($first) {
            $user->parentalConsents()->where('status', ParentalConsent::PENDING)->update(['requested_at' => $first]);
        }

        return response()->json(['success' => true, 'data' => $result, 'message' => 'Demande renvoyée à '.$result['guardian_email'].'.']);
    }

    /**
     * Ce que le parent lit avant de répondre. Ouvert sans connexion : le
     * parent n'a pas de compte.
     */
    public function show(string $token)
    {
        $consent = ParentalConsent::findByToken($token);
        if (! $consent || ! $consent->user || $consent->user->isAnonymized()) {
            return response()->json(['success' => false, 'message' => "Ce lien n'est pas valable, ou le compte a déjà été supprimé."], 404);
        }

        $status = $consent->status;
        if ($consent->isPending() && $consent->link_expires_at->isPast()) {
            $status = 'expired';
        }

        return response()->json([
            'success' => true,
            'data' => [
                'status' => $status,
                'community' => (string) Settings::get('community.name', 'YOWL'),
                'member' => ['username' => $consent->user->username, 'fullname' => $consent->user->fullname],
                'requested_at' => $consent->requested_at,
                'decided_at' => $consent->decided_at,
                'text_version' => $consent->text_version,
            ],
        ]);
    }

    public function accept(Request $request, string $token)
    {
        $consent = $this->pending($token);
        if (! $consent) {
            return $this->unavailable();
        }

        $consent->forceFill($this->decision($request, ParentalConsent::GRANTED))->save();
        $this->journal('parental_consent.granted', $consent);

        $community = (string) Settings::get('community.name', 'YOWL');
        MailDelivery::attempt(
            fn () => Mail::to($consent->guardian_email)->send(new ParentalConsentConfirmed($consent->user->fullname, self::url($token), $community)),
            ['action' => 'confirmation d accord parental', 'user' => $consent->user_id],
        );

        return response()->json(['success' => true, 'message' => 'Merci. Votre accord est enregistré, et un email de confirmation vous a été envoyé.']);
    }

    public function refuse(Request $request, string $token)
    {
        $consent = $this->pending($token);
        if (! $consent) {
            return $this->unavailable();
        }

        $consent->forceFill($this->decision($request, ParentalConsent::REFUSED))->save();
        $this->journal('parental_consent.refused', $consent);
        AccountEraser::erase($consent->user);

        return response()->json(['success' => true, 'message' => 'Votre refus est enregistré. Le compte et ses données ont été supprimés.']);
    }

    public function revoke(Request $request, string $token)
    {
        $consent = ParentalConsent::findByToken($token);
        if (! $consent || ! $consent->isGranted() || ! $consent->user || $consent->user->isAnonymized()) {
            return $this->unavailable();
        }

        $consent->forceFill($this->decision($request, ParentalConsent::REVOKED))->save();
        $this->journal('parental_consent.revoked', $consent);
        AccountEraser::erase($consent->user);

        return response()->json(['success' => true, 'message' => 'Votre accord est retiré. Le compte et ses publications ont été supprimés.']);
    }

    private function pending(string $token): ?ParentalConsent
    {
        $consent = ParentalConsent::findByToken($token);
        if (! $consent || ! $consent->isPending() || $consent->link_expires_at->isPast() || ! $consent->user || $consent->user->isAnonymized()) {
            return null;
        }

        return $consent;
    }

    private function unavailable()
    {
        return response()->json(['success' => false, 'message' => "Ce lien n'est plus valable : il a expiré, la réponse a déjà été donnée, ou le compte a été supprimé."], 410);
    }

    /**
     * @return array<string, mixed>
     */
    private function decision(Request $request, string $status): array
    {
        return [
            'status' => $status,
            'decided_at' => now(),
            'decided_ip' => $request->ip(),
            'decided_user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ];
    }

    private function journal(string $action, ParentalConsent $consent): void
    {
        AuditLog::record($action, $consent->user, ['text_version' => $consent->text_version]);
    }

    public static function url(string $token): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/accord-parental/'.$token;
    }

    // "pa****@exemple.bj" : assez pour reconnaître l'adresse, pas pour la lire.
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2).str_repeat('*', max(1, mb_strlen($local) - 2)).'@'.$domain;
    }
}
