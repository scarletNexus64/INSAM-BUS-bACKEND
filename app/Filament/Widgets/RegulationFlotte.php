<?php

namespace App\Filament\Widgets;

use App\Enums\StatutTournee;
use App\Models\Ligne;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Regulation de flotte (3.5) : effectif inscrit par ligne face aux moyens engages,
 * pour ajuster le nombre de bus mobilises.
 */
class RegulationFlotte extends BaseWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Régulation de flotte — dimensionnement par ligne';

    protected static ?string $pollingInterval = '60s';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Ligne::query()
                    ->where('actif', true)
                    ->withCount('etudiants')
                    ->withCount([
                        'affectations as bus_engages' => fn (Builder $q) => $q
                            ->whereDate('date_service', today())
                            ->where('statut', '!=', 'annulee'),
                    ]),
            )
            ->columns([
                Tables\Columns\TextColumn::make('nom')
                    ->label('Ligne')
                    ->description(fn (Ligne $record) => $record->code),

                Tables\Columns\TextColumn::make('etudiants_count')
                    ->label('Étudiants inscrits')
                    ->alignCenter()
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('bus_engages')
                    ->label('Bus engagés')
                    ->alignCenter()
                    ->badge()
                    ->color(fn ($state) => $state > 0 ? 'success' : 'danger'),

                // Capacite offerte = bus engages x capacite moyenne x tours prevus.
                Tables\Columns\TextColumn::make('capacite_offerte')
                    ->label('Places offertes / jour')
                    ->alignCenter()
                    ->state(function (Ligne $r) {
                        $capacite = (int) $r->affectations()
                            ->whereDate('date_service', today())
                            ->where('statut', '!=', 'annulee')
                            ->with('bus')
                            ->get()
                            ->sum(fn ($a) => ($a->bus?->capacite ?? 0) * $a->tours_prevus);

                        return $capacite ?: '—';
                    }),

                Tables\Columns\TextColumn::make('couverture')
                    ->label('Couverture')
                    ->alignCenter()
                    ->badge()
                    ->state(function (Ligne $r) {
                        $inscrits = $r->etudiants_count;

                        if ($inscrits === 0) {
                            return 'Sans inscrit';
                        }

                        $capacite = (int) $r->affectations()
                            ->whereDate('date_service', today())
                            ->where('statut', '!=', 'annulee')
                            ->with('bus')
                            ->get()
                            ->sum(fn ($a) => ($a->bus?->capacite ?? 0) * $a->tours_prevus);

                        if ($capacite === 0) {
                            return 'Non desservie';
                        }

                        return round($capacite / $inscrits * 100).' %';
                    })
                    ->color(function (Ligne $r) {
                        $inscrits = $r->etudiants_count;

                        if ($inscrits === 0) {
                            return 'gray';
                        }

                        $capacite = (int) $r->affectations()
                            ->whereDate('date_service', today())
                            ->where('statut', '!=', 'annulee')
                            ->with('bus')
                            ->get()
                            ->sum(fn ($a) => ($a->bus?->capacite ?? 0) * $a->tours_prevus);

                        return match (true) {
                            $capacite === 0 => 'danger',
                            $capacite < $inscrits => 'warning',
                            default => 'success',
                        };
                    }),

                Tables\Columns\TextColumn::make('tours_du_jour')
                    ->label('Tours réalisés')
                    ->alignCenter()
                    ->state(fn (Ligne $record) => $record->affectations()
                        ->whereDate('date_service', today())
                        ->withCount([
                            'tournees as termines' => fn ($q) => $q->where('statut', StatutTournee::Termine),
                        ])
                        ->get()
                        ->sum('termines')),

                Tables\Columns\TextColumn::make('effectif_transporte')
                    ->label('Transportés aujourd’hui')
                    ->alignCenter()
                    ->state(fn (Ligne $record) => (int) $record->affectations()
                        ->whereDate('date_service', today())
                        ->with('tournees')
                        ->get()
                        ->flatMap->tournees
                        ->where('statut', StatutTournee::Termine)
                        ->sum('effectif_embarque')),
            ])
            ->paginated(false);
    }
}
