<?php

namespace App\Console\Commands;

use App\Models\Chauffeur;
use App\Services\PrimeService;
use Illuminate\Console\Command;

/** Bonus mensuel de regularite des chauffeurs (3.3). */
class EvaluerBonusMensuel extends Command
{
    protected $signature = 'insam:bonus-mensuel {--periode= : Période AAAA-MM, par défaut le mois écoulé}';

    protected $description = 'Évalue le bonus mensuel de régularité des chauffeurs.';

    public function handle(PrimeService $primes): int
    {
        $periode = $this->option('periode') ?? now()->subMonth()->format('Y-m');

        $this->info("Évaluation du bonus de régularité — {$periode}");

        $credites = 0;

        foreach (Chauffeur::with('user')->get() as $chauffeur) {
            if ($primes->evaluerBonusRegularite($chauffeur, $periode)) {
                $credites++;
                $this->line("  Bonus crédité : {$chauffeur->user?->nom_complet}");
            }
        }

        $this->info("{$credites} bonus de régularité crédité(s).");

        return self::SUCCESS;
    }
}
