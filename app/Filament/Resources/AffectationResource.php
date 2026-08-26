<?php

namespace App\Filament\Resources;

use App\Enums\StatutAffectation;
use App\Enums\StatutBus;
use App\Filament\Resources\AffectationResource\Pages;
use App\Models\Affectation;
use App\Models\Ligne;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Regulation de flotte (3.5) : planification quotidienne bus / chauffeur / ligne.
 */
class AffectationResource extends Resource
{
    protected static ?string $model = Affectation::class;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationGroup = 'Exploitation';

    protected static ?string $modelLabel = 'Affectation';

    protected static ?string $pluralModelLabel = 'Affectations';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Planification du service')
                ->columns(2)
                ->schema([
                    Forms\Components\DatePicker::make('date_service')
                        ->label('Date de service')
                        ->required()
                        ->default(today())
                        ->displayFormat('d/m/Y'),
                    Forms\Components\Select::make('ligne_id')
                        ->label('Ligne')
                        ->relationship('ligne', 'nom')
                        ->required()
                        ->searchable()
                        ->preload()
                        ->live()
                        // Le nombre de tours par defaut suit le parametrage de la ligne.
                        ->afterStateUpdated(function (Forms\Set $set, $state) {
                            if ($state && $ligne = Ligne::find($state)) {
                                $set('tours_prevus', $ligne->tours_prevus_par_jour);
                            }
                        }),
                    Forms\Components\Select::make('bus_id')
                        ->label('Bus')
                        ->relationship(
                            'bus',
                            'immatriculation',
                            fn (Builder $query) => $query->where('actif', true),
                        )
                        ->required()
                        ->searchable()
                        ->preload()
                        ->helperText('Un bus ne peut être affecté qu’à une seule ligne par jour.'),
                    Forms\Components\Select::make('chauffeur_id')
                        ->label('Chauffeur')
                        ->relationship('chauffeur', 'matricule')
                        ->getOptionLabelFromRecordUsing(
                            fn ($record) => "{$record->matricule} — {$record->user?->nom_complet}",
                        )
                        ->required()
                        ->searchable()
                        ->preload(),
                    Forms\Components\TextInput::make('tours_prevus')
                        ->label('Tours prévus')
                        ->required()
                        ->numeric()
                        ->minValue(1)
                        ->default(4)
                        ->helperText('Base du calcul de la prime d’assiduité journalière.'),
                    Forms\Components\Select::make('statut')
                        ->label('Statut')
                        ->options(collect(StatutAffectation::cases())
                            ->mapWithKeys(fn ($c) => [$c->value => $c->libelle()]))
                        ->required()
                        ->default(StatutAffectation::Planifiee->value),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('date_service')
                    ->label('Date')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('ligne.nom')
                    ->label('Ligne')
                    ->badge()
                    ->color('info')
                    ->sortable(),
                Tables\Columns\TextColumn::make('bus.immatriculation')
                    ->label('Bus')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('chauffeur.user.nom_complet')
                    ->label('Chauffeur')
                    ->searchable(['nom', 'prenom']),
                // Avancement des tours du jour : cœur du suivi de regulation.
                Tables\Columns\TextColumn::make('avancement')
                    ->label('Tours')
                    ->state(fn (Affectation $record) => $record->toursValides().' / '.$record->tours_prevus)
                    ->badge()
                    ->color(fn (Affectation $record) => $record->toursValides() >= $record->tours_prevus ? 'success' : 'warning')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('statut')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (StatutAffectation $state) => $state->libelle())
                    ->color(fn (StatutAffectation $state) => $state->couleur()),
            ])
            ->filters([
                Tables\Filters\Filter::make('aujourdhui')
                    ->label('Aujourd’hui')
                    ->default()
                    ->query(fn (Builder $q) => $q->whereDate('date_service', today())),
                Tables\Filters\SelectFilter::make('ligne_id')
                    ->label('Ligne')
                    ->relationship('ligne', 'nom')
                    ->preload(),
                Tables\Filters\SelectFilter::make('statut')
                    ->label('Statut')
                    ->options(collect(StatutAffectation::cases())
                        ->mapWithKeys(fn ($c) => [$c->value => $c->libelle()])),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('date_service', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['bus', 'ligne', 'chauffeur.user']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAffectations::route('/'),
            'create' => Pages\CreateAffectation::route('/create'),
            'edit' => Pages\EditAffectation::route('/{record}/edit'),
        ];
    }
}
