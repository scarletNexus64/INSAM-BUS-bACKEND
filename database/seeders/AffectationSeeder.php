<?php

namespace Database\Seeders;

use App\Enums\StatutAffectation;
use App\Models\Affectation;
use App\Models\Bus;
use App\Models\Chauffeur;
use App\Models\Ligne;
use Illuminate\Database\Seeder;

/**
 * Service du jour pour les chauffeurs de demonstration (3.2).
 *
 * Sans affectation datee d'aujourd'hui, l'espace chauffeur n'a rien a
 * pointer : `service-du-jour` repond « aucun service » et tout le cycle
 * reste inaccessible. Le seeder est rejouable — il repositionne
 * l'affectation sur la date du jour a chaque passage.
 */
class AffectationSeeder extends Seeder
{
    public function run(): void
    {
        $chauffeurs = Chauffeur::with('user')->get();

        if ($chauffeurs->isEmpty()) {
            $this->command?->warn('Aucun chauffeur : affectations ignorées.');

            return;
        }

        $lignes = Ligne::where('actif', true)->get();
        $bus = Bus::where('actif', true)->get();

        if ($lignes->isEmpty() || $bus->isEmpty()) {
            $this->command?->warn('Aucune ligne ou aucun bus actif : affectations ignorées.');

            return;
        }

        // Un bus ne sert qu'une fois par jour (contrainte d'unicite) : au-dela,
        // les chauffeurs excedentaires restent sans service, comme dans la
        // realite d'une flotte plus petite que l'effectif.
        $affectables = min($chauffeurs->count(), $bus->count());
        $posees = 0;

        foreach ($chauffeurs->take($affectables)->values() as $index => $chauffeur) {
            // Chaque chauffeur garde la meme ligne et le meme bus d'un jour
            // a l'autre : un jeu d'essai stable se relit plus facilement.
            $ligne = $lignes[$index % $lignes->count()];
            $vehicule = $bus[$index];

            // Le bus a pu etre pris par une affectation posee a la main :
            // on la reprend plutot que de buter sur la contrainte.
            $existante = Affectation::where('bus_id', $vehicule->id)
                ->whereDate('date_service', today())
                ->first();

            if ($existante && $existante->chauffeur_id !== $chauffeur->id) {
                continue;
            }

            Affectation::updateOrCreate(
                [
                    'chauffeur_id' => $chauffeur->id,
                    'date_service' => today(),
                ],
                [
                    'bus_id' => $vehicule->id,
                    'ligne_id' => $ligne->id,
                    'tours_prevus' => $ligne->tours_prevus_par_jour ?: 4,
                    'statut' => StatutAffectation::Planifiee,
                ],
            );

            $posees++;
        }

        $ignores = $chauffeurs->count() - $posees;

        $this->command?->info(
            "{$posees} affectation(s) positionnée(s) au ".today()->toDateString()
                .($ignores > 0 ? " ({$ignores} chauffeur(s) sans bus disponible)." : '.'),
        );
    }
}
