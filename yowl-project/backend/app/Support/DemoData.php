<?php

namespace App\Support;

use App\Models\Comment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Le jeu de démonstration posé par MassCommunitySeeder, et lui seul.
 *
 * Tous ses comptes ont une adresse en @yowl.test : c'est la seule marque
 * qu'il laisse, et elle suffit à le distinguer des vrais membres. Compter et
 * retirer passent par la même définition, pour qu'on ne supprime jamais
 * autre chose que ce qu'on a compté.
 *
 * Les clés étrangères emportent en cascade les avis, commentaires,
 * réactions, votes, abonnements, enregistrements et signalements de chaque
 * compte. Restent à traiter à la main ce qu'aucune clé ne relie : les rôles,
 * les notifications, les jetons, les abonnements dont le compte est la
 * cible, les signalements et recours visant ses contenus, et les
 * suggestions, dont la clé vers l'auteur est nullable.
 */
class DemoData
{
    public const DOMAIN = 'yowl.test';

    /** Dossier du disque media où le seed range ses photos et avatars. */
    public const MEDIA_FOLDER = 'seed';

    public static function users()
    {
        return User::where('email', 'like', '%@'.self::DOMAIN);
    }

    /**
     * Ce qu'une purge retirerait, sans rien écrire.
     *
     * @return array<string, int>
     */
    public static function count(): array
    {
        $ids = self::users()->select('id');

        return [
            'comptes' => self::users()->count(),
            'avis' => Review::whereIn('user_id', $ids)->count(),
            'commentaires' => Comment::whereIn('user_id', self::users()->select('id'))->count(),
            'suggestions' => self::suggestions()->count(),
            'comptes conservés' => User::where('email', 'not like', '%@'.self::DOMAIN)->count(),
        ];
    }

    /**
     * Retire le jeu de démonstration et rien d'autre.
     *
     * @param  callable|null  $progress  appelé avec le nombre de comptes retirés à chaque lot
     */
    public static function purge(?callable $progress = null): void
    {
        self::users()->select('id')->chunkById(200, function (Collection $lot) use ($progress) {
            DB::transaction(fn () => self::purgeBatch($lot->pluck('id')->all()));
            $progress && $progress($lot->count());
        });

        self::suggestions()->delete();

        Cached::flush();
    }

    /**
     * Retire les photos du seed, une fois plus aucune ligne ne les cite.
     *
     * Les avatars viennent d'un service de portraits : ce sont des visages de
     * personnes réelles, qu'aucune raison ne justifie de garder une fois les
     * comptes partis.
     *
     * @return bool faux si une ligne restante cite encore le dossier
     */
    public static function purgeMedia(): bool
    {
        $dossier = self::MEDIA_FOLDER.'/';
        $encoreCite = User::where('picture', 'like', $dossier.'%')->exists();

        // medias est du JSON, où la barre oblique peut être échappée : le
        // décoder évite de dépendre de la façon dont chaque base traite
        // l'antislash dans un LIKE.
        if (! $encoreCite) {
            foreach (Review::whereNotNull('medias')->select('id', 'medias')->lazyById(500) as $avis) {
                $chemins = is_array($avis->medias) ? $avis->medias : (json_decode((string) $avis->medias, true) ?: []);
                foreach ($chemins as $chemin) {
                    if (is_string($chemin) && str_starts_with($chemin, $dossier)) {
                        $encoreCite = true;
                        break 2;
                    }
                }
            }
        }

        if ($encoreCite) {
            return false;
        }

        Media::disk()->deleteDirectory(self::MEDIA_FOLDER);

        return true;
    }

    /**
     * Les suggestions du seed, avec ou sans compte rattaché.
     *
     * Le seed en pose une sur cinq sans user_id, mais toujours avec l'adresse
     * de son auteur : c'est l'adresse qui les reconnaît.
     */
    private static function suggestions()
    {
        return DB::table('suggestions')->where(function ($q) {
            $q->where('email', 'like', '%@'.self::DOMAIN)
                ->orWhereIn('user_id', self::users()->select('id'));
        });
    }

    /**
     * @param  array<int, int>  $ids
     */
    private static function purgeBatch(array $ids): void
    {
        $user = (new User)->getMorphClass();
        $review = (new Review)->getMorphClass();
        $comment = (new Comment)->getMorphClass();

        $avis = Review::whereIn('user_id', $ids)->pluck('id')->all();
        $commentaires = Comment::whereIn('user_id', $ids)
            ->orWhereIn('review_id', $avis)
            ->pluck('id')->all();

        // Contenus réels dont les compteurs portent des voix de la démo.
        // Les avis et commentaires de la démo elle-même en sont exclus : ils
        // partent de toute façon, et les recompter coûtait des milliers
        // d'allers-retours avec la base.
        $avisDemo = Review::whereIn('user_id', self::users()->select('id'))->select('id');
        $avisTouches = DB::table('reviews')
            ->whereNotIn('user_id', self::users()->select('id'))
            ->where(fn ($q) => $q
                ->whereIn('id', DB::table('review_reactions')->select('review_id')->whereIn('user_id', $ids))
                ->orWhereIn('id', DB::table('helpful_votes')->select('review_id')->whereIn('user_id', $ids)))
            ->pluck('id')->all();
        $commentairesTouches = DB::table('comments')
            ->whereNotIn('user_id', self::users()->select('id'))
            ->whereNotIn('review_id', $avisDemo)
            ->whereIn('id', DB::table('comment_reactions')->select('comment_id')->whereIn('user_id', $ids))
            ->pluck('id')->all();

        foreach (['reports' => 'reportable', 'appeals' => 'appealable'] as $table => $cible) {
            DB::table($table)->where(function ($q) use ($cible, $user, $review, $comment, $ids, $avis, $commentaires) {
                $q->where(fn ($w) => $w->where($cible.'_type', $user)->whereIn($cible.'_id', $ids))
                    ->orWhere(fn ($w) => $w->where($cible.'_type', $review)->whereIn($cible.'_id', $avis))
                    ->orWhere(fn ($w) => $w->where($cible.'_type', $comment)->whereIn($cible.'_id', $commentaires));
            })->delete();
        }

        DB::table('follows')->where('followable_type', $user)->whereIn('followable_id', $ids)->delete();
        DB::table('notifications')->where('notifiable_type', $user)->whereIn('notifiable_id', $ids)->delete();
        DB::table('personal_access_tokens')->where('tokenable_type', $user)->whereIn('tokenable_id', $ids)->delete();
        DB::table('model_has_roles')->where('model_type', $user)->whereIn('model_id', $ids)->delete();
        DB::table('model_has_permissions')->where('model_type', $user)->whereIn('model_id', $ids)->delete();
        DB::table('suggestions')->whereIn('user_id', $ids)->delete();

        User::whereIn('id', $ids)->delete();

        self::recount($avisTouches, $commentairesTouches);
    }

    /**
     * Recalcule les compteurs des contenus réels qui ont perdu des voix.
     *
     * Une requête par table, quel que soit le nombre de contenus : la
     * commande tourne souvent loin de la base, et chaque aller-retour compte.
     *
     * @param  array<int, int>  $avis
     * @param  array<int, int>  $commentaires
     */
    private static function recount(array $avis, array $commentaires): void
    {
        $compte = fn (string $table, string $cle, string $parent, string $condition) => DB::raw(
            '(select count(*) from '.$table.' where '.$table.'.'.$cle.' = '.$parent.'.id and '.$condition.')'
        );

        foreach (array_chunk($avis, 1000) as $lot) {
            DB::table('reviews')->whereIn('id', $lot)->update([
                'nb_like' => $compte('review_reactions', 'review_id', 'reviews', "reaction = 'like'"),
                'nb_dislike' => $compte('review_reactions', 'review_id', 'reviews', "reaction = 'dislike'"),
                'nb_helpful' => $compte('helpful_votes', 'review_id', 'reviews', 'helpful = true'),
                'nb_unhelpful' => $compte('helpful_votes', 'review_id', 'reviews', 'helpful = false'),
            ]);
        }

        foreach (array_chunk($commentaires, 1000) as $lot) {
            DB::table('comments')->whereIn('id', $lot)->update([
                'nb_like' => $compte('comment_reactions', 'comment_id', 'comments', "reaction = 'like'"),
                'nb_dislike' => $compte('comment_reactions', 'comment_id', 'comments', "reaction = 'dislike'"),
            ]);
        }
    }
}
