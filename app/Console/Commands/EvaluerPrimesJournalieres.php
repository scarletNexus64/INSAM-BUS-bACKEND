<?php

namespace App\Console\Commands;

use App\Models\Chauffeur;
use App\Services\AbonnementService;
use App\Services\NotificationService;
use App\Services\PrimeService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Traitement de fin de journee : prime d'assiduite des chauffeurs (3.3)
 * et expiration des abonnements echus (3.1).
 */
class EvaluerPrimesJournalieres extends Command
{
    protected $signature = 'insam:cloture-journaliere {--jour= : Jour à traiter (AAAA-MM-JJ), par défaut aujourd’hui}';

    protected $description = 'Évalue les primes d’assiduité du jour et expire les abonnements échus.';

    public function handle(
        PrimeService $primes,
        AbonnementService $abonnements,
        NotificationService $notifications,
    ): int
    {
        $jour = $this->option('jour')
            ? CarbonImmutable::parse($this->option('jour'))
            : CarbonImmutable::today();

        $this->info("Clôture journalière du {$jour->format('d/m/Y')}");

        $creditees = 0;

        foreach (Chauffeur::with('user')->get() as $chauffeur) {
            if ($primes->evaluerAssiduiteJournaliere($chauffeur, $jour)) {
                $creditees++;
                $this->line("  Assiduité créditée : {$chauffeur->user?->nom_complet}");
            }
        }

        // Le rappel part AVANT l'expiration : une fois le pass echu, il
        // n'y a plus de renouvellement a sauver.
        $rappeles = $abonnements->rappelerPassBientotExpires($notifications);

        $expires = $abonnements->expirerAbonnementsEchus();

        $this->info(
            "{$creditees} prime(s) d’assiduité créditée(s), "
                ."{$rappeles} rappel(s) d’expiration envoyé(s), "
                ."{$expires} abonnement(s) expiré(s).",
        );

        return self::SUCCESS;
    }
}
