<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LigneResource\Pages;
use App\Filament\Resources\LigneResource\RelationManagers\ParcoursRelationManager;
use App\Models\Ligne;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class LigneResource extends Resource
{
    protected static ?string $model = Ligne::class;

    protected static ?string $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationGroup = 'Réseau';

    protected static ?string $modelLabel = 'Ligne';

    protected static ?string $pluralModelLabel = 'Lignes';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Identification')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('code')
                        ->label('Code')
                        ->required()
                        ->maxLength(20)
                        ->unique(ignoreRecord: true),
                    Forms\Components\TextInput::make('nom')
                        ->label('Nom de la ligne')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\Textarea::make('description')
                        ->label('Description')
                        ->rows(2)
                        ->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Paramètres d’exploitation')
                ->description('La durée de référence sert au contrôle de cohérence temporelle des tours.')
                ->columns(3)
                ->schema([
                    Forms\Components\TextInput::make('duree_trajet_minutes')
                        ->label('Durée de référence')
                        ->suffix('min')
                        ->required()
                        ->numeric()
                        ->minValue(1)
                        ->default(30),
                    Forms\Components\TextInput::make('tours_prevus_par_jour')
                        ->label('Tours prévus / jour')
                        ->required()
                        ->numeric()
                        ->minValue(1)
                        ->default(4),
                    Forms\Components\Toggle::make('actif')
                        ->label('Ligne active')
                        ->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->label('Code')
                    ->badge()
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('nom')
                    ->label('Ligne')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('arrets_count')
                    ->label('Arrêts')
                    ->counts('arrets')
                    ->alignCenter(),
                // Effectif inscrit : donnee de base du dimensionnement de flotte (3.5).
                Tables\Columns\TextColumn::make('etudiants_count')
                    ->label('Étudiants inscrits')
                    ->counts('etudiants')
                    ->alignCenter()
                    ->badge()
                    ->color('info')
                    ->sortable(),
                Tables\Columns\TextColumn::make('duree_trajet_minutes')
                    ->label('Durée réf.')
                    ->suffix(' min')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('tours_prevus_par_jour')
                    ->label('Tours/jour')
                    ->alignCenter(),
                Tables\Columns\IconColumn::make('actif')
                    ->label('Active')
                    ->boolean(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('actif')->label('Active'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('code');
    }

    public static function getRelations(): array
    {
        return [
            ParcoursRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLignes::route('/'),
            'create' => Pages\CreateLigne::route('/create'),
            'edit' => Pages\EditLigne::route('/{record}/edit'),
        ];
    }
}
