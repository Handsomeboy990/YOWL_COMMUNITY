<?php

namespace App\Console\Commands;

use App\Mail\InactivityWarning;
use App\Models\AuditLog;
use App\Models\ParentalConsent;
use App\Models\User;
use App\Support\AccountEraser;
use App\Support\MailDelivery;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class EnforceRetention extends Command
{
    protected $signature = 'yowl:enforce-retention {--batch=100}';

    protected $description = 'Erase accounts and logs kept past their retention period';

    /**
     * Les durées de conservation, appliquées une fois par jour.
     *
     * Code du numérique du Bénin, articles 383 et 433 : une donnée n'est
     * gardée que le temps nécessaire. Les durées se règlent dans
     * l'administration, groupe Conservation des données.
     *
     * - un compte de mineur sans accord parental 30 jours après la demande
     *   est effacé ;
     * - un compte inactif est prévenu 30 jours avant la fin de la durée, puis
     *   effacé avec ses publications s'il ne se reconnecte pas ;
     * - le journal d'administration est purgé au-delà de sa durée.
     *
     * Les comptes administrateurs ne sont jamais effacés pour inactivité :
     * leur suppression est une décision, pas une échéance.
     */
    public function handle(): int
    {
        $batch = max(1, (int) $this->option('batch'));

        $sansAccord = $this->expiredConsents($batch);
        [$prevenus, $inactifs] = $this->inactiveAccounts($batch);

        $mois = (int) Settings::get('retention.audit_months', 12);
        $journal = AuditLog::where('created_at', '<', now()->subMonths($mois))->delete();

        $this->info("$sansAccord compte(s) sans accord parental effacé(s).");
        $this->info("$prevenus membre(s) inactif(s) prévenu(s), $inactifs compte(s) inactif(s) effacé(s).");
        $this->info("$journal ligne(s) du journal d'administration supprimée(s).");

        return self::SUCCESS;
    }

    private function expiredConsents(int $batch): int
    {
        $limite = now()->subDays(ParentalConsent::WAIT_DAYS);
        $users = User::whereNull('anonymized_at')
            ->whereHas('parentalConsents', fn ($q) => $q->where('status', ParentalConsent::PENDING)->where('requested_at', '<', $limite))
            ->whereDoesntHave('parentalConsents', fn ($q) => $q->where('status', ParentalConsent::GRANTED))
            ->limit($batch)
            ->get();

        foreach ($users as $user) {
            AuditLog::record('parental_consent.expired', $user);
            AccountEraser::erase($user);
        }

        return $users->count();
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function inactiveAccounts(int $batch): array
    {
        $months = (int) Settings::get('retention.inactive_months', 24);
        // Prévenu quand il reste 30 jours, effacé 30 jours après l'avertissement.
        $seuil = now()->subMonths($months)->addDays(30);

        $candidats = fn () => User::whereNull('anonymized_at')
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'admin'))
            ->where('last_login_at', '<', $seuil);

        $aEffacer = $candidats()
            ->whereNotNull('inactivity_warned_at')
            ->where('inactivity_warned_at', '<=', now()->subDays(30))
            ->limit($batch)
            ->get();
        foreach ($aEffacer as $user) {
            AuditLog::record('account.erased_inactive', $user, ['months' => $months]);
            AccountEraser::erase($user);
        }

        $aPrevenir = $candidats()->whereNull('inactivity_warned_at')->limit($batch)->get();
        $community = (string) Settings::get('community.name', 'YOWL');
        $echeance = now()->addDays(30)->locale('fr')->isoFormat('D MMMM YYYY');
        $connexion = rtrim((string) config('app.frontend_url'), '/').'/login';
        foreach ($aPrevenir as $user) {
            MailDelivery::attempt(
                fn () => Mail::to($user->email)->send(new InactivityWarning($user->username, $months, $echeance, $connexion, $community)),
                ['action' => 'avertissement d inactivite', 'user' => $user->id],
            );
            // Marqué même si l'envoi échoue : la date est celle à partir de
            // laquelle les 30 jours courent, et un relais en panne ne doit
            // pas repousser l'échéance indéfiniment. Le texte de la
            // politique annonce ce délai.
            $user->forceFill(['inactivity_warned_at' => now()])->save();
        }

        return [$aPrevenir->count(), $aEffacer->count()];
    }
}
