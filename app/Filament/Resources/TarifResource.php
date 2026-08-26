<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TarifResource\Pages;
use App\Models\Tarif;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** Grille tarifaire des abonnements etudiants (3.1). */
class TarifResource extends Resource
{
    protected static ?string $model = Tarif::class;

    protected static ?string $navigationIcon = 'heroicon-o-currency-dollar';

    protected static ?string $navigationGroup = 'Paramètres';

    protected static ?string $modelLabel = 'Tarif';

    protected static ?string $pluralModelLabel = 'Tarifs';

    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('code')
                    ->label('Code')
                    ->required()
                    ->maxLength(30)
                    ->unique(ignoreRecord: true)
                    ->helperText('Identifiant technique, ex. « pass_semaine ».'),
                Forms\Components\TextInput::make('libelle')
                    ->label('Libellé')
                    ->required()
                    ->maxLength(255),
                Forms\Components\TextInput::make('montant_fcfa')
                    ->label('Montant')
                    ->suffix('FCFA')
                    ->required()
                    ->numeric()
                    ->minValue(0)
                    ->helperText('Prix par jour couvert.'),
                Forms\Components\TextInput::make('jours_couverts')
                    ->label('Jours couverts')
                    ->required()
                    ->numeric()
                    ->minValue(1)
                    ->default(1)
                    ->helperText('5 pour un pass du lundi au vendredi.'),
                Forms\Components\TextInput::make('trajets_par_jour')
                    ->label('Trajets par jour')
                    ->required()
                    ->numeric()
                    ->minValue(1)
                    ->default(2),
                Forms\Components\Toggle::make('actif')
                    ->label('Proposé aux étudiants')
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
                    ->searchable(),
                Tables\Columns\TextColumn::make('libelle')
                    ->label('Formule')
                    ->searchable(),
                Tables\Columns\TextColumn::make('montant_fcfa')
                    ->label('Prix / jour')
                    ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA')
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('jours_couverts')
                    ->label('Jours')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('total')
                    ->label('Total à payer')
                    ->state(fn (Tarif $record) => number_format($record->montant_fcfa * $record->jours_couverts, 0, ',', ' ').' FCFA')
                    ->alignEnd()
                    ->weight('medium'),
                Tables\Columns\TextColumn::make('trajets')
                    ->label('Trajets inclus')
                    ->state(fn (Tarif $record) => $record->trajetsTotal())
                    ->alignCenter(),
                Tables\Columns\IconColumn::make('actif')
                    ->label('Actif')
                    ->boolean(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->defaultSort('code');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTarifs::route('/'),
            'create' => Pages\CreateTarif::route('/create'),
            'edit' => Pages\EditTarif::route('/{record}/edit'),
        ];
    }
}
