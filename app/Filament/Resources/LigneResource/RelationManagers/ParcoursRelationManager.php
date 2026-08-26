<?php

namespace App\Filament\Resources\LigneResource\RelationManagers;

use App\Enums\SensParcours;
use App\Enums\TypeLieu;
use App\Models\Lieu;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Itinéraires de la ligne, un par sens (CDC §3.2).
 *
 * Le matin, le bus ramasse puis dépose au campus ; le soir, il repart du
 * campus. Chaque sens liste ses lieux dans l'ordre de passage.
 */
class ParcoursRelationManager extends RelationManager
{
    protected static string $relationship = 'parcours';

    protected static ?string $title = 'Parcours';

    protected static ?string $modelLabel = 'parcours';

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Sens du trajet')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('sens')
                        ->label('Sens')
                        ->options(
                            collect(SensParcours::cases())
                                ->mapWithKeys(fn ($s) => [$s->value => $s->libelle()])
                                ->all(),
                        )
                        ->required()
                        ->default(SensParcours::Aller->value)
                        ->helperText('Une ligne a au plus un parcours par sens.'),

                    Forms\Components\TextInput::make('libelle')
                        ->label('Libellé')
                        ->maxLength(255)
                        ->placeholder('Tamdja — Aller'),

                    Forms\Components\TimePicker::make('heure_depart')
                        ->label('Heure de départ')
                        ->seconds(false)
                        ->helperText('Horaire indicatif communiqué aux étudiants.'),

                    Forms\Components\TextInput::make('duree_reference_minutes')
                        ->label('Durée de référence')
                        ->suffix('min')
                        ->required()
                        ->numeric()
                        ->minValue(5)
                        ->default(30)
                        ->helperText('Sert au contrôle de cohérence temporelle (règle 3.4).'),

                    Forms\Components\Toggle::make('actif')
                        ->label('Parcours actif')
                        ->default(true),
                ]),

            Forms\Components\Section::make('Lieux desservis')
                ->description(
                    'Dans l’ordre de passage. Le dernier lieu clôt le tour '
                    .'et incrémente le compteur du chauffeur.',
                )
                ->schema([
                    Forms\Components\Repeater::make('etapes')
                        ->relationship()
                        ->label('')
                        ->addActionLabel('Ajouter un lieu')
                        ->orderColumn('ordre')
                        ->reorderable()
                        ->reorderableWithButtons()
                        ->columns(3)
                        ->minItems(2)
                        ->schema([
                            Forms\Components\Select::make('lieu_id')
                                ->label('Lieu')
                                ->options(
                                    fn () => Lieu::where('actif', true)
                                        ->orderBy('type')
                                        ->orderBy('nom')
                                        ->get()
                                        ->mapWithKeys(fn (Lieu $lieu) => [
                                            $lieu->id => $lieu->type === TypeLieu::Campus
                                                ? "🎓 {$lieu->nom}"
                                                : "📍 {$lieu->nom}",
                                        ])
                                        ->all(),
                                )
                                ->searchable()
                                ->required()
                                ->columnSpan(2),

                            Forms\Components\TextInput::make('minutes_depuis_depart')
                                ->label('Minutes depuis le départ')
                                ->suffix('min')
                                ->numeric()
                                ->minValue(0),

                            Forms\Components\Toggle::make('est_terminus')
                                ->label('Terminus — clôt le tour')
                                ->columnSpanFull(),
                        ])
                        ->itemLabel(
                            fn (array $state): ?string => filled($state['lieu_id'] ?? null)
                                ? Lieu::find($state['lieu_id'])?->nom
                                : null,
                        ),
                ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('libelle')
            ->columns([
                Tables\Columns\TextColumn::make('sens')
                    ->label('Sens')
                    ->badge()
                    ->formatStateUsing(fn (SensParcours $state) => $state->libelleCourt())
                    ->color(fn (SensParcours $state) => match ($state) {
                        SensParcours::Aller => 'info',
                        SensParcours::Retour => 'warning',
                    }),

                Tables\Columns\TextColumn::make('heure_depart')
                    ->label('Départ')
                    ->time('H:i')
                    ->alignCenter(),

                // L'itinéraire complet en une ligne : c'est ce que
                // l'exploitant vérifie d'un coup d'œil.
                Tables\Columns\TextColumn::make('etapes')
                    ->label('Itinéraire')
                    ->getStateUsing(
                        fn ($record) => $record->etapes
                            ->map(fn ($etape) => $etape->lieu?->nom)
                            ->filter()
                            ->implode(' → '),
                    )
                    ->wrap(),

                Tables\Columns\TextColumn::make('duree_reference_minutes')
                    ->label('Durée')
                    ->suffix(' min')
                    ->alignCenter(),

                Tables\Columns\IconColumn::make('actif')
                    ->label('Actif')
                    ->boolean(),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()->label('Ajouter un parcours'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->defaultSort('sens');
    }
}
