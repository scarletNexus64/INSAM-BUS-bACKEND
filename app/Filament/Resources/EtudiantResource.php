<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EtudiantResource\Pages;
use App\Models\Etudiant;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EtudiantResource extends Resource
{
    protected static ?string $model = Etudiant::class;

    protected static ?string $navigationIcon = 'heroicon-o-academic-cap';

    protected static ?string $navigationGroup = 'Réseau';

    protected static ?string $modelLabel = 'Étudiant';

    protected static ?string $pluralModelLabel = 'Étudiants';

    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Compte utilisateur')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('user.nom')
                        ->label('Nom')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\TextInput::make('user.prenom')
                        ->label('Prénom')
                        ->maxLength(255),
                    Forms\Components\TextInput::make('user.telephone')
                        ->label('Téléphone')
                        ->tel()
                        ->required()
                        ->maxLength(20),
                    Forms\Components\Toggle::make('user.actif')
                        ->label('Compte actif')
                        ->default(true),
                ]),

            Forms\Components\Section::make('Rattachement au réseau')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('matricule_insam')
                        ->label('Matricule INSAM')
                        ->required()
                        ->maxLength(50)
                        ->unique(ignoreRecord: true),
                    Forms\Components\Select::make('ligne_id')
                        ->label('Ligne habituelle')
                        ->relationship('ligne', 'nom')
                        ->searchable()
                        ->preload()
                        ->live()
                        // Changer de ligne invalide l'arret precedemment choisi.
                        ->afterStateUpdated(fn (Forms\Set $set) => $set('arret_id', null)),
                    Forms\Components\Select::make('arret_id')
                        ->label('Point de ramassage')
                        ->options(fn (Get $get) => $get('ligne_id')
                            ? \App\Models\Arret::where('ligne_id', $get('ligne_id'))
                                ->where('est_campus', false)
                                ->pluck('nom', 'id')
                            : [])
                        ->searchable()
                        ->helperText('Sélectionnez d’abord une ligne.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('matricule_insam')
                    ->label('Matricule')
                    ->badge()
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.nom_complet')
                    ->label('Étudiant')
                    ->searchable(['nom', 'prenom'])
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.telephone')
                    ->label('Téléphone')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('ligne.nom')
                    ->label('Ligne')
                    ->badge()
                    ->color('info')
                    ->sortable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('arret.nom')
                    ->label('Point de ramassage')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('abonnement')
                    ->label('Abonnement')
                    ->state(fn (Etudiant $record) => $record->abonnementActif()?->tarif?->libelle ?? 'Aucun')
                    ->badge()
                    ->color(fn ($state) => $state === 'Aucun' ? 'gray' : 'success'),
                Tables\Columns\IconColumn::make('user.actif')
                    ->label('Actif')
                    ->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('ligne_id')
                    ->label('Ligne')
                    ->relationship('ligne', 'nom')
                    ->preload(),
                Tables\Filters\Filter::make('sans_abonnement')
                    ->label('Sans abonnement actif')
                    ->query(fn (Builder $q) => $q->whereDoesntHave(
                        'abonnements',
                        fn ($sq) => $sq->where('statut', 'actif')
                            ->whereDate('date_fin', '>=', today()),
                    )),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->defaultSort('matricule_insam');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user', 'ligne', 'arret']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEtudiants::route('/'),
            'create' => Pages\CreateEtudiant::route('/create'),
            'edit' => Pages\EditEtudiant::route('/{record}/edit'),
        ];
    }
}
