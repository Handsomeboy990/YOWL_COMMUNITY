<?php

namespace App\Console\Commands;

use App\Support\DemoData;
use Illuminate\Console\Command;

class PurgeDemoData extends Command
{
    protected $signature = 'yowl:purge-demo
        {--force : Supprimer pour de bon. Sans cette option, la commande ne fait que compter.}
        {--media : Retirer aussi les photos et avatars du seed sur le stockage.}';

    protected $description = 'Remove the demonstration accounts (@yowl.test) and everything they posted';

    /**
     * Compter d'abord, supprimer seulement sur demande explicite.
     *
     * La commande tourne contre la base de production : une simple frappe
     * ne doit rien effacer. Sans --force elle affiche ce qu'elle retirerait
     * et s'arrête, ce qui sert aussi de vérification après coup.
     */
    public function handle(): int
    {
        $avant = DemoData::count();
        $this->table(['Élément', 'Nombre'], collect($avant)->map(fn ($n, $k) => [$k, $n])->values()->all());

        if (! $this->option('force')) {
            $this->line('Simulation : rien n\'a été supprimé. Relancez avec --force pour supprimer.');

            return self::SUCCESS;
        }

        if ($avant['comptes'] === 0 && $avant['suggestions'] === 0) {
            $this->info('Aucune donnée de démonstration en base.');
        } else {
            $barre = $this->output->createProgressBar($avant['comptes']);
            DemoData::purge(fn (int $n) => $barre->advance($n));
            $barre->finish();
            $this->newLine(2);
            $this->info('Données de démonstration supprimées.');
        }

        if ($this->option('media')) {
            DemoData::purgeMedia()
                ? $this->info('Photos et avatars du seed retirés du stockage.')
                : $this->warn('Des lignes citent encore le dossier seed/ : photos conservées.');
        }

        $this->call('yowl:refresh-scores');

        return self::SUCCESS;
    }
}
