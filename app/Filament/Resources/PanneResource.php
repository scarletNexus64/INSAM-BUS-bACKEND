<?php

namespace App\Filament\Resources;

use App\Enums\StatutPanne;
use App\Filament\Resources\PanneResource\Pages;
use App\Models\Chauffeur;
use App\Models\Panne;
use App\Services\SecoursService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Gestion des incidents (3.5) : pannes declarees et affectation des missions de secours. */
class PanneResource extends Resource
{
    protected static ?string $model = Panne::class;

    protected static ?string $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $navigationGroup = 'Exploitation';

    protected static ?string $modelLabel = 'Panne';

    protected static ?string $pluralModelLabel = 'Pannes';

    protected static ?int $navigationSort = 3;

    /** Compte les pannes non resolues, pour alerter dans la navigation. */
    public static function getNavigationBadge(): ?string
    {
        $total = static::getModel()::whereIn('statut', [
            StatutPanne::Declaree,
            StatutPanne::PriseEnCharge,
        ])->count();

        return $total > 0 ? (string) $total : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('declaree_le')
                    ->label('Déclarée')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn (Panne $record) => $record->declaree_le?->diffForHumans())
                    ->sortable(),
                Tables\Columns\TextColumn::make('bus.immatriculation')
                    ->label('Bus')
                    ->searchable(),
                Tables\Columns\TextColumn::make('chauffeur.user.nom_complet')
                    ->label('Chauffeur')
                    ->searchable(['nom', 'prenom']),
                Tables\Columns\TextColumn::make('type_panne')
                    ->label('Type')
                    ->badge()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('passagers_immobilises')
                    ->label('Passagers')
                    ->alignCenter()
                    ->badge()
                    ->color(fn ($state) => $state > 0 ? 'danger' : 'gray')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('statut')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (StatutPanne $state) => $state->libelle())
                    ->color(fn (StatutPanne $state) => $state->couleur()),
                Tables\Columns\TextColumn::make('missionSecours.chauffeur.user.nom_complet')
                    ->label('Secours affecté')
                    ->placeholder('Aucun')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('description')
                    ->label('Description')
                    ->wrap()
                    ->limit(60)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('statut')
                    ->label('Statut')
                    ->options(collect(StatutPanne::cases())
                        ->mapWithKeys(fn ($c) => [$c->value => $c->libelle()])),
                Tables\Filters\Filter::make('non_resolues')
                    ->label('Non résolues')
                    ->query(fn (Builder $q) => $q->whereIn('statut', [
                        StatutPanne::Declaree,
                        StatutPanne::PriseEnCharge,
                    ])),
            ])
            ->actions([
                // Affectation d'une mission : manuelle si un chauffeur est choisi,
                // sinon semi-automatique sur le chauffeur disponible le plus proche (3.5).
                Tables\Actions\Action::make('affecter_secours')
                    ->label('Affecter un secours')
                    ->icon('heroicon-o-lifebuoy')
                    ->color('warning')
                    ->visible(fn (Panne $record) => $record->statut === StatutPanne::Declaree && ! $record->missionSecours)
                    ->form([
                        Forms\Components\Select::make('chauffeur_id')
                            ->label('Chauffeur de secours')
                            ->options(fn () => Chauffeur::with('user')
                                ->where('disponible_secours', true)
                                ->get()
                                ->mapWithKeys(fn ($c) => [
                                    $c->id => "{$c->matricule} — {$c->user?->nom_complet}",
                                ]))
                            ->searchable()
                            ->helperText('Laisser vide pour désigner automatiquement le plus proche.'),
                    ])
                    ->action(function (Panne $record, array $data) {
                        try {
                            $mission = app(SecoursService::class)->affecterSecours(
                                $record,
                                $data['chauffeur_id'] ? Chauffeur::find($data['chauffeur_id']) : null,
                                auth()->user(),
                            );
                        } catch (\RuntimeException $e) {
                            Notification::make()
                                ->title('Affectation impossible')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Mission de secours affectée')
                            ->body("Chauffeur : {$mission->chauffeur->user?->nom_complet} "
                                ."(affectation {$mission->mode_affectation}).")
                            ->success()
                            ->send();
                    }),
            ])
            ->defaultSort('declaree_le', 'desc')
            // La supervision des incidents doit refleter l'etat courant sans rechargement.
            ->poll('30s');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['bus', 'chauffeur.user', 'missionSecours.chauffeur.user']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPannes::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        // Une panne est declaree par le chauffeur depuis l'application mobile.
        return false;
    }
}
