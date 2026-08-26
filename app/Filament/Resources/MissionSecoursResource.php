<?php

namespace App\Filament\Resources;

use App\Enums\StatutMissionSecours;
use App\Filament\Resources\MissionSecoursResource\Pages;
use App\Models\MissionSecours;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Suivi des missions de secours et de leur eligibilite a la prime (3.3 / 3.4). */
class MissionSecoursResource extends Resource
{
    protected static ?string $model = MissionSecours::class;

    protected static ?string $navigationIcon = 'heroicon-o-lifebuoy';

    protected static ?string $navigationGroup = 'Exploitation';

    protected static ?string $modelLabel = 'Mission de secours';

    protected static ?string $pluralModelLabel = 'Missions de secours';

    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('affectee_le')
                    ->label('Affectée')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('chauffeur.user.nom_complet')
                    ->label('Chauffeur de secours')
                    ->searchable(['nom', 'prenom'])
                    ->description(fn (MissionSecours $record) => $record->chauffeur?->matricule),
                Tables\Columns\TextColumn::make('panne.bus.immatriculation')
                    ->label('Bus en panne'),
                Tables\Columns\TextColumn::make('bus.immatriculation')
                    ->label('Bus de secours')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('mode_affectation')
                    ->label('Mode')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'manuelle' ? 'Manuelle' : 'Semi-auto')
                    ->color('gray'),
                Tables\Columns\TextColumn::make('passagers_recuperes')
                    ->label('Passagers récupérés')
                    ->alignCenter()
                    ->placeholder('—'),
                // Controle croise : les deux confirmations conditionnent la prime.
                Tables\Columns\IconColumn::make('panne_confirmee')
                    ->label('Panne confirmée')
                    ->boolean()
                    ->alignCenter(),
                Tables\Columns\IconColumn::make('prise_en_charge_confirmee')
                    ->label('Prise en charge')
                    ->boolean()
                    ->alignCenter(),
                Tables\Columns\IconColumn::make('prime')
                    ->label('Prime due')
                    ->state(fn (MissionSecours $record) => $record->ouvreDroitAPrime())
                    ->boolean()
                    ->trueColor('success')
                    ->falseColor('gray')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('statut')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (StatutMissionSecours $state) => $state->libelle())
                    ->color(fn (StatutMissionSecours $state) => $state->couleur()),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('statut')
                    ->label('Statut')
                    ->options(collect(StatutMissionSecours::cases())
                        ->mapWithKeys(fn ($c) => [$c->value => $c->libelle()])),
                Tables\Filters\SelectFilter::make('mode_affectation')
                    ->label('Mode d’affectation')
                    ->options([
                        'manuelle' => 'Manuelle',
                        'semi_automatique' => 'Semi-automatique',
                    ]),
            ])
            ->defaultSort('affectee_le', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['chauffeur.user', 'panne.bus', 'bus']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMissionSecours::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        // Une mission naît de l'affectation depuis une panne declaree.
        return false;
    }
}
