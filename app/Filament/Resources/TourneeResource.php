<?php

namespace App\Filament\Resources;

use App\Enums\StatutTournee;
use App\Filament\Resources\TourneeResource\Pages;
use App\Models\Tournee;
use App\Services\PrimeService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Supervision des tours (3.5) et traitement des anomalies de cohérence temporelle (3.4).
 * Les tours sont produits par l'app chauffeur : la consultation prime sur l'edition.
 */
class TourneeResource extends Resource
{
    protected static ?string $model = Tournee::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

    protected static ?string $navigationGroup = 'Exploitation';

    protected static ?string $modelLabel = 'Tour';

    protected static ?string $pluralModelLabel = 'Tours';

    protected static ?int $navigationSort = 2;

    /** Signale en badge le nombre de tours en anomalie a arbitrer. */
    public static function getNavigationBadge(): ?string
    {
        $total = static::getModel()::where('anomalie_duree', true)->count();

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
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Date')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('affectation.ligne.nom')
                    ->label('Ligne')
                    ->badge()
                    ->color('info'),
                Tables\Columns\TextColumn::make('affectation.bus.immatriculation')
                    ->label('Bus')
                    ->searchable(),
                Tables\Columns\TextColumn::make('affectation.chauffeur.user.nom_complet')
                    ->label('Chauffeur')
                    ->searchable(['nom', 'prenom']),
                Tables\Columns\TextColumn::make('numero_tour')
                    ->label('Tour')
                    ->alignCenter()
                    ->sortable(),
                Tables\Columns\TextColumn::make('effectif_embarque')
                    ->label('Effectif')
                    ->alignCenter()
                    ->placeholder('—')
                    ->description(fn (Tournee $record) => $record->tauxOccupation() !== null
                        ? $record->tauxOccupation().' % d’occupation'
                        : null),
                Tables\Columns\TextColumn::make('duree_reelle_minutes')
                    ->label('Durée')
                    ->suffix(' min')
                    ->alignCenter()
                    ->placeholder('—')
                    ->color(fn (Tournee $record) => $record->anomalie_duree ? 'danger' : null),
                Tables\Columns\TextColumn::make('statut')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (StatutTournee $state) => $state->libelle())
                    ->color(fn (StatutTournee $state) => $state->couleur()),
                Tables\Columns\IconColumn::make('anomalie_duree')
                    ->label('Anomalie')
                    ->boolean()
                    ->trueIcon('heroicon-o-exclamation-triangle')
                    ->falseIcon('heroicon-o-check-circle')
                    ->trueColor('danger')
                    ->falseColor('success')
                    ->alignCenter(),
            ])
            ->filters([
                Tables\Filters\Filter::make('anomalies')
                    ->label('Anomalies uniquement')
                    ->query(fn (Builder $q) => $q->where('anomalie_duree', true)),
                Tables\Filters\Filter::make('aujourdhui')
                    ->label('Aujourd’hui')
                    ->query(fn (Builder $q) => $q->whereDate('created_at', today())),
                Tables\Filters\SelectFilter::make('statut')
                    ->label('Statut')
                    ->options(collect(StatutTournee::cases())
                        ->mapWithKeys(fn ($c) => [$c->value => $c->libelle()])),
                Tables\Filters\SelectFilter::make('ligne')
                    ->label('Ligne')
                    ->relationship('affectation.ligne', 'nom')
                    ->preload(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Détail'),

                // Arbitrage d'une anomalie : leve le blocage et credite la prime du tour (3.4 / 3.5).
                Tables\Actions\Action::make('regulariser')
                    ->label('Régulariser')
                    ->icon('heroicon-o-shield-check')
                    ->color('warning')
                    ->visible(fn (Tournee $record) => $record->anomalie_duree)
                    ->requiresConfirmation()
                    ->modalHeading('Régulariser ce tour')
                    ->modalDescription('Le tour redeviendra éligible à la prime après vérification.')
                    ->form([
                        Forms\Components\Textarea::make('motif')
                            ->label('Motif de la régularisation')
                            ->rows(2)
                            ->maxLength(500),
                    ])
                    ->action(function (Tournee $record, array $data) {
                        $prime = app(PrimeService::class)->regulariserTour(
                            $record,
                            auth()->user(),
                            $data['motif'] ?? null,
                        );

                        Notification::make()
                            ->title('Tour régularisé')
                            ->body($prime
                                ? "Prime de {$prime->montant_fcfa} FCFA créditée au chauffeur."
                                : 'Aucune prime n’a été créditée.')
                            ->success()
                            ->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['affectation.bus', 'affectation.ligne', 'affectation.chauffeur.user', 'arret']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTournees::route('/'),
            'view' => Pages\ViewTournee::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        // Les tours naissent du pointage chauffeur, jamais d'une saisie back-office.
        return false;
    }
}
