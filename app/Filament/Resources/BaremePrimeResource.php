<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BaremePrimeResource\Pages;
use App\Models\BaremePrime;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** Bareme parametrable des primes chauffeurs (3.3). */
class BaremePrimeResource extends Resource
{
    protected static ?string $model = BaremePrime::class;

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $navigationGroup = 'Paramètres';

    protected static ?string $modelLabel = 'Barème de prime';

    protected static ?string $pluralModelLabel = 'Barèmes de primes';

    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('code')
                    ->label('Code')
                    ->required()
                    ->maxLength(40)
                    ->unique(ignoreRecord: true)
                    ->helperText('Le moteur de calcul s’appuie sur ce code : ne le modifiez pas sans raison.'),
                Forms\Components\TextInput::make('libelle')
                    ->label('Libellé')
                    ->required()
                    ->maxLength(255),
                Forms\Components\TextInput::make('montant_fcfa')
                    ->label('Montant')
                    ->suffix('FCFA')
                    ->required()
                    ->numeric()
                    ->minValue(0),
                Forms\Components\Select::make('periodicite')
                    ->label('Périodicité')
                    ->options([
                        'par_tour' => 'Par tour validé',
                        'par_intervention' => 'Par intervention',
                        'par_jour' => 'Par jour',
                        'par_mois' => 'Par mois',
                    ])
                    ->required(),
                Forms\Components\Textarea::make('conditions')
                    ->label('Conditions d’attribution')
                    ->rows(2)
                    ->columnSpanFull(),
                Forms\Components\Toggle::make('actif')
                    ->label('Barème appliqué')
                    ->default(true)
                    ->helperText('Désactivé, aucune prime de ce type n’est créditée.'),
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
                    ->label('Prime')
                    ->searchable(),
                Tables\Columns\TextColumn::make('montant_fcfa')
                    ->label('Montant')
                    ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA')
                    ->alignEnd()
                    ->weight('medium'),
                Tables\Columns\TextColumn::make('periodicite')
                    ->label('Périodicité')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'par_tour' => 'Par tour',
                        'par_intervention' => 'Par intervention',
                        'par_jour' => 'Par jour',
                        'par_mois' => 'Par mois',
                        default => $s,
                    })
                    ->color('gray'),
                Tables\Columns\TextColumn::make('conditions')
                    ->label('Conditions')
                    ->wrap()
                    ->limit(80)
                    ->toggleable(),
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
            'index' => Pages\ListBaremePrimes::route('/'),
            'create' => Pages\CreateBaremePrime::route('/create'),
            'edit' => Pages\EditBaremePrime::route('/{record}/edit'),
        ];
    }
}
