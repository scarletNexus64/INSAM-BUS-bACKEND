<?php

namespace App\Filament\Resources\LigneResource\RelationManagers;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

/** Points de ramassage de la ligne, avec leur zone de validation geographique (3.4). */
class ArretsRelationManager extends RelationManager
{
    protected static string $relationship = 'arrets';

    protected static ?string $title = 'Points de ramassage';

    protected static ?string $modelLabel = 'arrêt';

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('nom')
                ->label('Nom de l’arrêt')
                ->required()
                ->maxLength(255),
            Forms\Components\TextInput::make('ordre')
                ->label('Ordre de passage')
                ->required()
                ->numeric()
                ->minValue(1)
                ->default(1),
            Forms\Components\TextInput::make('latitude')
                ->label('Latitude')
                ->required()
                ->numeric()
                ->step(0.0000001)
                ->minValue(-90)
                ->maxValue(90),
            Forms\Components\TextInput::make('longitude')
                ->label('Longitude')
                ->required()
                ->numeric()
                ->step(0.0000001)
                ->minValue(-180)
                ->maxValue(180),
            Forms\Components\TextInput::make('rayon_validation_metres')
                ->label('Rayon de validation')
                ->helperText('Distance maximale autorisée pour valider une étape de pointage.')
                ->suffix('m')
                ->required()
                ->numeric()
                ->minValue(20)
                ->default(150),
            Forms\Components\Toggle::make('est_campus')
                ->label('Arrêt campus (terminus)')
                ->helperText('Marque la fin de tour et incrémente le compteur de tours.'),
            Forms\Components\Toggle::make('actif')
                ->label('Actif')
                ->default(true),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nom')
            ->columns([
                Tables\Columns\TextColumn::make('ordre')
                    ->label('#')
                    ->alignCenter()
                    ->sortable(),
                Tables\Columns\TextColumn::make('nom')
                    ->label('Arrêt')
                    ->searchable(),
                Tables\Columns\TextColumn::make('latitude')
                    ->label('Latitude')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 5)),
                Tables\Columns\TextColumn::make('longitude')
                    ->label('Longitude')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 5)),
                Tables\Columns\TextColumn::make('rayon_validation_metres')
                    ->label('Zone')
                    ->suffix(' m')
                    ->alignCenter(),
                Tables\Columns\IconColumn::make('est_campus')
                    ->label('Campus')
                    ->boolean(),
                Tables\Columns\IconColumn::make('actif')
                    ->label('Actif')
                    ->boolean(),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()->label('Ajouter un arrêt'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->defaultSort('ordre');
    }
}
