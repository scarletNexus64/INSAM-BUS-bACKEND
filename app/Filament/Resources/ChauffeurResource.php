<?php

namespace App\Filament\Resources;

use App\Enums\RoleUtilisateur;
use App\Filament\Resources\ChauffeurResource\Pages;
use App\Models\Chauffeur;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ChauffeurResource extends Resource
{
    protected static ?string $model = Chauffeur::class;

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationGroup = 'Flotte';

    protected static ?string $modelLabel = 'Chauffeur';

    protected static ?string $pluralModelLabel = 'Chauffeurs';

    protected static ?int $navigationSort = 2;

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
                    // Le chauffeur ouvre l'application avec ce code : il lui
                    // est communique par la regulation, et lui seul le connait
                    // ensuite — la base n'en garde qu'une empreinte.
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

            Forms\Components\Section::make('Informations professionnelles')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('matricule')
                        ->label('Matricule')
                        ->required()
                        ->maxLength(50)
                        ->unique(ignoreRecord: true),
                    Forms\Components\TextInput::make('numero_permis')
                        ->label('N° de permis')
                        ->maxLength(50),
                    Forms\Components\DatePicker::make('permis_expire_le')
                        ->label('Permis valable jusqu’au')
                        ->displayFormat('d/m/Y'),
                    Forms\Components\Toggle::make('disponible_secours')
                        ->label('Volontaire pour les missions de secours')
                        ->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('matricule')
                    ->label('Matricule')
                    ->badge()
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.nom_complet')
                    ->label('Chauffeur')
                    ->searchable(['nom', 'prenom'])
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.telephone')
                    ->label('Téléphone')
                    ->searchable()
                    ->toggleable(),
                // Cagnotte du mois en cours, telle qu'affichee au chauffeur (3.3).
                Tables\Columns\TextColumn::make('cagnotte')
                    ->label('Cagnotte du mois')
                    ->state(fn (Chauffeur $record) => $record->cagnotte())
                    ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA')
                    ->badge()
                    ->color('success')
                    ->alignEnd(),
                Tables\Columns\IconColumn::make('disponible_secours')
                    ->label('Secours')
                    ->boolean()
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('permis_expire_le')
                    ->label('Permis expire')
                    ->date('d/m/Y')
                    ->color(fn ($state) => $state && $state->isPast() ? 'danger' : null)
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\IconColumn::make('user.actif')
                    ->label('Actif')
                    ->boolean(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('disponible_secours')
                    ->label('Volontaire secours'),
                Tables\Filters\Filter::make('permis_expire')
                    ->label('Permis expiré')
                    ->query(fn (Builder $q) => $q->whereDate('permis_expire_le', '<', today())),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->defaultSort('matricule');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListChauffeurs::route('/'),
            'create' => Pages\CreateChauffeur::route('/create'),
            'edit' => Pages\EditChauffeur::route('/{record}/edit'),
        ];
    }
}
