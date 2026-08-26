<?php

namespace App\Filament\Resources;

use App\Enums\StatutPrime;
use App\Filament\Resources\PrimeResource\Pages;
use App\Models\Prime;
use App\Services\PrimeService;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Historique detaille des primes et penalites chauffeurs (3.3), validees par le gestionnaire (3.5). */
class PrimeResource extends Resource
{
    protected static ?string $model = Prime::class;

    protected static ?string $navigationIcon = 'heroicon-o-gift';

    protected static ?string $navigationGroup = 'Finances';

    protected static ?string $modelLabel = 'Prime';

    protected static ?string $pluralModelLabel = 'Primes';

    protected static ?int $navigationSort = 1;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('date_acquisition')
                    ->label('Date')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('periode')
                    ->label('Période')
                    ->badge()
                    ->sortable(),
                Tables\Columns\TextColumn::make('chauffeur.user.nom_complet')
                    ->label('Chauffeur')
                    ->searchable(['nom', 'prenom'])
                    ->description(fn (Prime $record) => $record->chauffeur?->matricule),
                Tables\Columns\TextColumn::make('type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        PrimeService::PRIME_TOUR => 'Tour',
                        PrimeService::PRIME_SECOURS => 'Secours',
                        PrimeService::PRIME_ASSIDUITE => 'Assiduité',
                        PrimeService::BONUS_REGULARITE => 'Régularité',
                        PrimeService::PENALITE => 'Pénalité',
                        default => $s,
                    })
                    ->color(fn (string $state) => $state === PrimeService::PENALITE ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('libelle')
                    ->label('Libellé')
                    ->wrap()
                    ->searchable(),
                Tables\Columns\TextColumn::make('montant_fcfa')
                    ->label('Montant')
                    ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA')
                    ->alignEnd()
                    ->weight('medium')
                    ->color(fn (Prime $record) => $record->estPenalite() ? 'danger' : 'success')
                    ->sortable()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()
                        ->label('Total')
                        ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA')),
                Tables\Columns\TextColumn::make('statut')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (StatutPrime $state) => $state->libelle())
                    ->color(fn (StatutPrime $state) => $state->couleur()),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('periode')
                    ->label('Période')
                    ->options(fn () => Prime::query()
                        ->distinct()
                        ->orderByDesc('periode')
                        ->pluck('periode', 'periode')
                        ->all()),
                Tables\Filters\SelectFilter::make('type')
                    ->label('Type')
                    ->options([
                        PrimeService::PRIME_TOUR => 'Prime de tour',
                        PrimeService::PRIME_SECOURS => 'Prime de secours',
                        PrimeService::PRIME_ASSIDUITE => 'Prime d’assiduité',
                        PrimeService::BONUS_REGULARITE => 'Bonus de régularité',
                        PrimeService::PENALITE => 'Pénalité',
                    ]),
                Tables\Filters\SelectFilter::make('statut')
                    ->label('Statut')
                    ->options(collect(StatutPrime::cases())
                        ->mapWithKeys(fn ($c) => [$c->value => $c->libelle()])),
                Tables\Filters\SelectFilter::make('chauffeur')
                    ->label('Chauffeur')
                    ->relationship('chauffeur', 'matricule')
                    ->searchable(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('valider')
                        ->label('Valider les primes')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (Collection $records) {
                            $total = 0;

                            foreach ($records as $prime) {
                                if ($prime->statut !== StatutPrime::EnAttente) {
                                    continue;
                                }

                                $prime->update([
                                    'statut' => StatutPrime::Validee,
                                    'validee_par' => auth()->id(),
                                    'validee_le' => now(),
                                ]);

                                $total++;
                            }

                            Notification::make()
                                ->title("{$total} prime(s) validée(s)")
                                ->success()
                                ->send();
                        }),
                ]),
            ])
            ->defaultSort('date_acquisition', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('chauffeur.user');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPrimes::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        // Les primes sont produites par le moteur de calcul, jamais saisies.
        return false;
    }
}
