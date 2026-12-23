<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\EmailVerificationCode;
use App\Models\User;
use App\Support\MailDelivery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class EmailOtpController extends Controller
{
    public function resend(Request $request)
    {
        $data = $request->only('email');
        $validator = Validator::make($data, ['email' => ['required', 'email']]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }
        $user = User::where('email', $data['email'])->first();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Utilisateur introuvable'], 404);
        }
        if ($user->hasVerifiedEmail()) {
            return response()->json(['success' => true, 'message' => 'Email déjà vérifié']);
        }
        $code = $user->issueVerificationCode();

        // L'envoi passe par le filet, comme à l'inscription.
        //
        // Sans lui, un relais qui refuse le message faisait sortir la requête
        // en 500, et la réponse annonçait « Code envoyé » dans tous les autres
        // cas, y compris quand rien n'était parti. Le code enregistré juste
        // au-dessus donnait en plus l'impression que tout s'était bien passé.
        $remis = MailDelivery::attempt(
            fn () => Mail::to($user->email)->send(new EmailVerificationCode($code)),
            ['action' => 'renvoi du code de verification', 'user' => $user->id],
        );

        if (! $remis) {
            return response()->json([
                'success' => true,
                'delivered' => false,
                'message' => "Le code n'a pas pu être envoyé. Réessayez dans quelques minutes, "
                    .'ou vérifiez vos indésirables si un code précédent vous est parvenu.',
            ], 202);
        }

        return response()->json([
            'success' => true,
            'delivered' => true,
            'message' => 'Code envoyé.',
        ]);
    }

    public function verify(Request $request)
    {
        $data = $request->only('email', 'code');
        $validator = Validator::make($data, ['email' => ['required', 'email'], 'code' => ['required', 'digits:6']]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        // Une adresse inconnue reçoit la même réponse qu'un mauvais code : la
        // page de vérification ne sert pas à tester qui a un compte.
        $user = User::where('email', $data['email'])->first();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Code invalide.'], 422);
        }
        if ($user->hasVerifiedEmail()) {
            return response()->json(['success' => true, 'message' => 'Déjà vérifié']);
        }

        $result = $user->checkVerificationCode((string) $data['code']);

        if ($result !== 'valid') {
            $message = match ($result) {
                'none' => 'Aucun code actif. Demandez un nouveau code.',
                'expired' => 'Code expiré. Demandez un nouveau code.',
                'exhausted' => 'Trop d\'essais. Demandez un nouveau code.',
                default => 'Code invalide.',
            };

            return response()->json(['success' => false, 'message' => $message], 422);
        }

        $user->forceFill([
            'email_verified_at' => now(),
            'email_verification_code' => null,
            'email_verification_expires_at' => null,
            'email_verification_attempts' => 0,
        ])->save();

        return response()->json(['success' => true, 'message' => 'Email vérifié']);
    }
}
