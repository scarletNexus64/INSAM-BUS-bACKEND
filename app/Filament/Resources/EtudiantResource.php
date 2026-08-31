<?php

namespace App\Filament\Resources;

use App\Enums\TypeLieu;
use App\Filament\Resources\EtudiantResource\Pages;
use App\Models\Etudiant;
use App\Models\Lieu;
use Filament\Forms;
use Filament\Forms\Form;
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
                    // L'adresse identifie le compte dans l'application :
                    // c'est elle que l'etudiant saisit avec son code.
                    Forms\Components\TextInput::make('user.email')
                        ->label('Adresse email')
                        ->email()
                        ->required()
                        ->maxLength(255),
                    // Aucun code ne circule plus par email : un etudiant qui
                    // oublie le sien le fait reinitialiser ici.
                    Forms\Components\TextInput::make('user.pin')
                        ->label('Code à 4 chiffres')
                        ->password()
                        ->revealable()
                        ->length(4)
                        ->rule('regex:/^\d{4}$/')
                        ->required(fn (string $operation) => $operation === 'create')
                        ->helperText('Laisser vide pour conserver le code actuel.')
                        ->dehydrated(fn (?string $state) => filled($state)),
                    Forms\Components\Toggle::make('user.actif')
                        ->label('Compte actif')
                        ->default(true),
                ]),

            Forms\Components\Section::make('Rattachement au réseau')
                ->description(
                    'L’étudiant déclare son point de ramassage, stable d’un '
                    .'jour à l’autre. Son campus, lui, change selon l’emploi '
                    .'du temps et n’est donc pas enregistré ici.',
                )
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('matricule_insam')
                        ->label('Matricule INSAM')
                        ->maxLength(50)
                        ->unique(ignoreRecord: true)
                        ->helperText(
                            'Peut rester vide : l’étudiant le complète depuis '
                            .'son profil (US-10).',
                        ),

                    Forms\Components\Select::make('lieu_ramassage_id')
                        ->label('Point de ramassage')
                        ->options(
                            fn () => Lieu::where('actif', true)
                                ->where('type', TypeLieu::Ramassage)
                                ->orderBy('nom')
                                ->get()
                                ->mapWithKeys(fn (Lieu $lieu) => [
                                    $lieu->id => $lieu->adresse
                                        ? "{$lieu->nom} — {$lieu->adresse}"
                                        : $lieu->nom,
                                ])
                                ->all(),
                        )
                        ->searchable()
                        ->preload(),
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
                    ->color('gray')
                    ->searchable()
                    ->sortable()
                    ->placeholder('À compléter'),
                Tables\Columns\TextColumn::make('user.nom_complet')
                    ->label('Étudiant')
                    ->searchable(['nom', 'prenom'])
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.telephone')
                    ->label('Téléphone')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('lieuRamassage.nom')
                    ->label('Point de ramassage')
                    ->badge()
                    ->color('info')
                    ->sortable()
                    ->searchable()
                    ->placeholder('Non renseigné'),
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
                Tables\Filters\SelectFilter::make('lieu_ramassage_id')
                    ->label('Point de ramassage')
                    ->relationship('lieuRamassage', 'nom')
                    ->searchable()
                    ->preload(),

                Tables\Filters\Filter::make('profil_incomplet')
                    ->label('Profil à compléter')
                    ->query(fn (Builder $q) => $q->where(
                        fn ($sq) => $sq->whereNull('lieu_ramassage_id')
                            ->orWhereNull('matricule_insam'),
                    )),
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
        // Le compte est supprime en douceur : sans cette jointure, une
        // fiche orpheline ferait echouer le rendu de la liste.
        return parent::getEloquentQuery()
            ->whereHas('user')
            ->with(['user', 'lieuRamassage']);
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
