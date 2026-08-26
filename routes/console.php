<?php

use App\Console\Commands\EvaluerBonusMensuel;
use App\Console\Commands\EvaluerPrimesJournalieres;
use Illuminate\Support\Facades\Schedule;

// Fin de service : primes d'assiduite du jour et expiration des abonnements.
Schedule::command(EvaluerPrimesJournalieres::class)->dailyAt('22:00');

// Bonus mensuel de regularite, evalue sur le mois ecoule.
Schedule::command(EvaluerBonusMensuel::class)->monthlyOn(1, '02:00');
