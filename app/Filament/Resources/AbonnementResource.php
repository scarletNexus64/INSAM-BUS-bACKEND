<?php

namespace App\Filament\Resources;

use App\Enums\StatutAbonnement;
use App\Filament\Resources\AbonnementResource\Pages;
use App\Models\Abonnement;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Abonnements etudiants et encaissements associes (3.1). */
class AbonnementResource extends Resource
{
    protected static ?string $model = Abonnement::class;

    protected static ?string $navigationIcon = 'heroicon-o-ticket';

    protected static ?string $navigationGroup = 'Finances';

    protected static ?string $modelLabel = 'Abonnement';

    protected static ?string $pluralModelLabel = 'Abonnements';

    protected static ?int $navigationSort = 4;

    public static function form(Forms\Form $form): Forms\Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\Select::make('etudiant_id')
                    ->label('Étudiant')
                    ->relationship('etudiant', 'matricule_insam')
                    ->getOptionLabelFromRecordUsing(
                        fn ($record) => "{$record->matricule_insam} — {$record->user?->nom_complet}",
                    )
                    ->searchable()
                    ->required(),
                Forms\Components\Select::make('tarif_id')
                    ->label('Tarif')
                    ->relationship('tarif', 'libelle')
                    ->required(),
                Forms\Components\DatePicker::make('date_debut')
                    ->label('Début')
                    ->required()
                    ->displayFormat('d/m/Y'),
                Forms\Components\DatePicker::make('date_fin')
                    ->label('Fin')
                    ->required()
                    ->displayFormat('d/m/Y')
                    ->afterOrEqual('date_debut'),
                Forms\Components\TextInput::make('montant_paye_fcfa')
                    ->label('Montant')
                    ->suffix('FCFA')
                    ->numeric()
                    ->required(),
                Forms\Components\Select::make('statut')
                    ->label('Statut')
                    ->options(collect(StatutAbonnement::cases())
                        ->mapWithKeys(fn ($c) => [$c->value => $c->libelle()]))
                    ->required(),
                Forms\Components\Select::make('moyen_paiement')
                    ->label('Moyen de paiement')
                    ->options([
                        'especes' => 'Espèces',
                        'mobile_money' => 'Mobile Money',
                        'carte' => 'Carte bancaire',
                    ]),
                Forms\Components\TextInput::make('reference_paiement')
                    ->label('Référence de paiement')
                    ->maxLength(255),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('etudiant.user.nom_complet')
                    ->label('Étudiant')
                    ->searchable(['nom', 'prenom'])
                    ->description(fn (Abonnement $record) => $record->etudiant?->matricule_insam),
                Tables\Columns\TextColumn::make('tarif.libelle')
                    ->label('Formule')
                    ->badge()
                    ->color('info'),
                Tables\Columns\TextColumn::make('date_debut')
                    ->label('Du')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('date_fin')
                    ->label('Au')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('montant_paye_fcfa')
                    ->label('Montant')
                    ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA')
                    ->alignEnd()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()
                        ->label('Recettes')
                        ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA')),
                Tables\Columns\TextColumn::make('trajets_restants')
                    ->label('Trajets restants')
                    ->alignCenter()
                    ->placeholder('illimité'),
                Tables\Columns\TextColumn::make('statut')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (StatutAbonnement $state) => $state->libelle())
                    ->color(fn (StatutAbonnement $state) => $state->couleur()),
                Tables\Columns\TextColumn::make('moyen_paiement')
                    ->label('Paiement')
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('statut')
                    ->label('Statut')
                    ->options(collect(StatutAbonnement::cases())
                        ->mapWithKeys(fn ($c) => [$c->value => $c->libelle()])),
                Tables\Filters\SelectFilter::make('tarif')
                    ->label('Formule')
                    ->relationship('tarif', 'libelle'),
                Tables\Filters\Filter::make('en_cours')
                    ->label('En cours de validité')
                    ->query(fn (Builder $q) => $q
                        ->whereDate('date_debut', '<=', today())
                        ->whereDate('date_fin', '>=', today())),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),

                // Encaissement manuel (especes au guichet) sans passer par Mobile Money.
                Tables\Actions\Action::make('encaisser')
                    ->label('Marquer payé')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Abonnement $record) => $record->statut === StatutAbonnement::EnAttente)
                    ->form([
                        Forms\Components\Select::make('moyen_paiement')
                            ->label('Moyen de paiement')
                            ->options([
                                'especes' => 'Espèces',
                                'mobile_money' => 'Mobile Money',
                                'carte' => 'Carte bancaire',
                            ])
                            ->default('especes')
                            ->required(),
                        Forms\Components\TextInput::make('reference_paiement')
                            ->label('Référence / reçu')
                            ->maxLength(255),
                    ])
                    ->requiresConfirmation()
                    ->action(function (Abonnement $record, array $data) {
                        $record->update([
                            'statut' => StatutAbonnement::Actif,
                            'moyen_paiement' => $data['moyen_paiement'],
                            'reference_paiement' => $data['reference_paiement'] ?? null,
                            'paye_le' => now(),
                        ]);

                        Notification::make()
                            ->title('Abonnement activé')
                            ->success()
                            ->send();
                    }),
            ])
            ->defaultSort('date_debut', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['etudiant.user', 'tarif']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAbonnements::route('/'),
            'create' => Pages\CreateAbonnement::route('/create'),
            'edit' => Pages\EditAbonnement::route('/{record}/edit'),
        ];
    }
}
