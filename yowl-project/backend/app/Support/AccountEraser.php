<?php

namespace App\Support;

use App\Models\Appeal;
use App\Models\Comment;
use App\Models\Follow;
use App\Models\Report;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Efface un compte et ce qu'il a publié.
 *
 * Code du numérique, articles 383, 433 et 441 : une donnée qui n'a plus de
 * raison d'être gardée est effacée. Les avis et les commentaires partent avec
 * le compte, sur une demande du membre, d'un parent, ou à l'issue de la durée
 * d'inactivité. La ligne du compte reste, vidée de toute donnée personnelle,
 * pour que les journaux et les décisions de modération gardent leur sens.
 *
 * Idempotent : appelé deux fois, il n'efface rien de plus.
 */
class AccountEraser
{
    public static function erase(User $user): void
    {
        $avatar = $user->picture;
        $medias = [];

        DB::transaction(function () use ($user, &$medias) {
            $reviews = Review::where('user_id', $user->id)->get(['id', 'medias']);
            foreach ($reviews as $review) {
                if (is_array($review->medias)) {
                    $medias = array_merge($medias, $review->medias);
                }
            }
            $reviewIds = $reviews->pluck('id');
            $commentIds = Comment::where('user_id', $user->id)->pluck('id');

            // Les signalements et contestations qui visaient ces contenus
            // n'ont plus d'objet.
            foreach ([[Review::class, $reviewIds], [Comment::class, $commentIds]] as [$type, $ids]) {
                if ($ids->isNotEmpty()) {
                    Report::where('reportable_type', $type)->whereIn('reportable_id', $ids)->delete();
                    Appeal::where('appealable_type', $type)->whereIn('appealable_id', $ids)->delete();
                }
            }

            // Les commentaires laissés par d'autres sous ses avis partent avec
            // eux : la base les supprime en cascade avec l'avis.
            Comment::where('user_id', $user->id)->delete();
            Review::whereIn('id', $reviewIds)->delete();

            Follow::where('followable_type', User::class)->where('followable_id', $user->id)->delete();
            Follow::where('user_id', $user->id)->delete();

            $user->tokens()->delete();
            $user->notifications()->delete();
            $user->pushSubscriptions()->delete();
            $user->parentalConsents()->delete();
            $user->syncRoles([]);

            $user->forceFill([
                'username' => 'membre-supprime-'.$user->id,
                'fullname' => 'Membre supprimé',
                'email' => 'supprime-'.$user->id.'@yowl.invalid',
                'picture' => null,
                'birthdate' => null,
                'password' => Hash::make(Str::random(40)),
                'email_verified_at' => null,
                'email_verification_code' => null,
                'email_verification_expires_at' => null,
                'email_verification_attempts' => 0,
                'remember_token' => null,
                'is_active' => false,
                'inactivity_warned_at' => null,
                'anonymized_at' => $user->anonymized_at ?? now(),
            ])->save();
        });

        // Les fichiers en dernier : une transaction annulée ne doit pas
        // laisser des avis qui pointent vers des images effacées.
        foreach (array_filter(array_merge($medias, [$avatar])) as $path) {
            Media::delete($path);
        }
    }
}
