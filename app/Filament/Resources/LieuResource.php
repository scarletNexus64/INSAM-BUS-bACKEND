<?php

namespace App\Filament\Resources;

use App\Enums\TypeLieu;
use App\Filament\Resources\LieuResource\Pages;
use App\Models\Lieu;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Lieux desservis : points de ramassage et campus (CDC §3.1, §3.4).
 *
 * Un lieu est décrit une seule fois, quel que soit le nombre de lignes qui
 * le desservent : corriger ses coordonnées les met toutes à jour.
 */
class LieuResource extends Resource
{
    protected static ?string $model = Lieu::class;

    protected static ?string $navigationIcon = 'heroicon-o-map-pin';

    protected static ?string $navigationGroup = 'Réseau';

    protected static ?string $modelLabel = 'Lieu';

    protected static ?string $pluralModelLabel = 'Lieux';

    protected static ?int $navigationSort = 0;

    // Sans cela, Filament derive « lieus » du nom du modele.
    protected static ?string $slug = 'lieux';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Identification')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('nom')
                        ->label('Nom du lieu')
                        ->required()
                        ->maxLength(255)
                        ->placeholder('Campus A'),

                    Forms\Components\Select::make('type')
                        ->label('Type')
                        ->options(
                            collect(TypeLieu::cases())
                                ->mapWithKeys(fn ($t) => [$t->value => $t->libelle()])
                                ->all(),
                        )
                        ->required()
                        ->default(TypeLieu::Ramassage->value)
                        ->helperText(
                            'Un campus est une destination du matin et un '
                            .'départ du soir ; un point de ramassage est un '
                            .'arrêt où montent les étudiants.',
                        ),

                    Forms\Components\TextInput::make('adresse')
                        ->label('Repère')
                        ->maxLength(255)
                        ->placeholder('Tandja en face de congelcam')
                        ->helperText('Affiché sous le nom, pour situer le lieu.')
                        ->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Position et zone de validation')
                ->description(
                    'Les boutons de pointage du chauffeur ne sont actionnables '
                    .'que dans ce rayon (règle 3.4).',
                )
                ->columns(3)
                ->schema([
                    Forms\Components\TextInput::make('latitude')
                        ->label('Latitude')
                        ->required()
                        ->numeric()
                        ->step(0.0000001)
                        ->minValue(-90)
                        ->maxValue(90)
                        ->placeholder('5.468655'),

                    Forms\Components\TextInput::make('longitude')
                        ->label('Longitude')
                        ->required()
                        ->numeric()
                        ->step(0.0000001)
                        ->minValue(-180)
                        ->maxValue(180)
                        ->placeholder('10.421566'),

                    Forms\Components\TextInput::make('rayon_validation_metres')
                        ->label('Rayon de validation')
                        ->suffix('m')
                        ->required()
                        ->numeric()
                        ->minValue(20)
                        ->maxValue(2000)
                        ->default(150),

                    Forms\Components\Toggle::make('actif')
                        ->label('Lieu actif')
                        ->helperText('Un lieu inactif disparaît des parcours et de l’inscription.')
                        ->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('nom')
                    ->label('Lieu')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Lieu $lieu) => $lieu->adresse),

                Tables\Columns\TextColumn::make('type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (TypeLieu $state) => $state->libelle())
                    ->color(fn (TypeLieu $state) => match ($state) {
                        TypeLieu::Campus => 'success',
                        TypeLieu::Ramassage => 'info',
                    }),

                Tables\Columns\TextColumn::make('etapes_count')
                    ->label('Parcours')
                    ->counts('etapes')
                    ->alignCenter()
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('latitude')
                    ->label('Latitude')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 6))
                    ->toggleable(),

                Tables\Columns\TextColumn::make('longitude')
                    ->label('Longitude')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 6))
                    ->toggleable(),

                Tables\Columns\TextColumn::make('rayon_validation_metres')
                    ->label('Zone')
                    ->suffix(' m')
                    ->alignCenter(),

                Tables\Columns\IconColumn::make('actif')
                    ->label('Actif')
                    ->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->label('Type')
                    ->options(
                        collect(TypeLieu::cases())
                            ->mapWithKeys(fn ($t) => [$t->value => $t->libelle()])
                            ->all(),
                    ),

                Tables\Filters\TernaryFilter::make('actif')->label('Actif'),
            ])
            ->defaultSort('nom')
            ->actions([Tables\Actions\EditAction::make()])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLieux::route('/'),
            'create' => Pages\CreateLieu::route('/create'),
            'edit' => Pages\EditLieu::route('/{record}/edit'),
        ];
    }
}
