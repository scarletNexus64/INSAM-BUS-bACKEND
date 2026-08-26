<?php

namespace App\Filament\Resources;

use App\Enums\StatutBus;
use App\Filament\Resources\BusResource\Pages;
use App\Models\Bus;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class BusResource extends Resource
{
    protected static ?string $model = Bus::class;

    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationGroup = 'Flotte';

    protected static ?string $modelLabel = 'Bus';

    protected static ?string $pluralModelLabel = 'Bus';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('immatriculation')
                    ->label('Immatriculation')
                    ->required()
                    ->maxLength(30)
                    ->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('modele')
                    ->label('Modèle')
                    ->maxLength(255),
                Forms\Components\TextInput::make('capacite')
                    ->label('Capacité')
                    ->suffix('places')
                    ->required()
                    ->numeric()
                    ->minValue(1)
                    ->default(30),
                Forms\Components\Select::make('statut')
                    ->label('Statut')
                    ->options(collect(StatutBus::cases())
                        ->mapWithKeys(fn ($c) => [$c->value => $c->libelle()]))
                    ->required()
                    ->default(StatutBus::Disponible->value),
                Forms\Components\Toggle::make('actif')
                    ->label('En parc')
                    ->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('immatriculation')
                    ->label('Immatriculation')
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),
                Tables\Columns\TextColumn::make('modele')
                    ->label('Modèle')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('capacite')
                    ->label('Capacité')
                    ->suffix(' pl.')
                    ->alignCenter()
                    ->sortable(),
                Tables\Columns\TextColumn::make('statut')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (StatutBus $state) => $state->libelle())
                    ->color(fn (StatutBus $state) => $state->couleur()),
                Tables\Columns\TextColumn::make('dernierePosition.releve_le')
                    ->label('Dernier signal')
                    ->since()
                    ->placeholder('Aucun signal')
                    ->toggleable(),
                Tables\Columns\IconColumn::make('actif')
                    ->label('En parc')
                    ->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('statut')
                    ->label('Statut')
                    ->options(collect(StatutBus::cases())
                        ->mapWithKeys(fn ($c) => [$c->value => $c->libelle()])),
                Tables\Filters\TernaryFilter::make('actif')->label('En parc'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('immatriculation');
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->with('dernierePosition');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBuses::route('/'),
            'create' => Pages\CreateBus::route('/create'),
            'edit' => Pages\EditBus::route('/{record}/edit'),
        ];
    }
}
