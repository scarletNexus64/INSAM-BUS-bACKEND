<?php

namespace App\Filament\Resources\TourneeResource\Pages;

use App\Enums\StatutTournee;
use App\Filament\Resources\TourneeResource;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewTournee extends ViewRecord
{
    protected static string $resource = TourneeResource::class;

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Service')
                ->columns(4)
                ->schema([
                    Infolists\Components\TextEntry::make('affectation.ligne.nom')->label('Ligne'),
                    Infolists\Components\TextEntry::make('affectation.bus.immatriculation')->label('Bus'),
                    Infolists\Components\TextEntry::make('affectation.chauffeur.user.nom_complet')->label('Chauffeur'),
                    Infolists\Components\TextEntry::make('arret.nom')->label('Point de ramassage'),
                ]),

            Infolists\Components\Section::make('Déroulement du tour')
                ->columns(4)
                ->schema([
                    Infolists\Components\TextEntry::make('numero_tour')->label('N° de tour'),
                    Infolists\Components\TextEntry::make('statut')
                        ->label('Statut')
                        ->badge()
                        ->formatStateUsing(fn (StatutTournee $state) => $state->libelle())
                        ->color(fn (StatutTournee $state) => $state->couleur()),
                    Infolists\Components\TextEntry::make('effectif_embarque')
                        ->label('Effectif embarqué')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('taux')
                        ->label('Taux d’occupation')
                        ->state(fn ($record) => $record->tauxOccupation() !== null
                            ? $record->tauxOccupation().' %'
                            : '—'),

                    Infolists\Components\TextEntry::make('demarre_le')
                        ->label('Démarrage service')
                        ->dateTime('d/m/Y H:i')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('arrive_point_le')
                        ->label('Arrivé au point')
                        ->dateTime('d/m/Y H:i')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('depart_le')
                        ->label('Départ vers campus')
                        ->dateTime('d/m/Y H:i')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('termine_le')
                        ->label('Arrivée campus')
                        ->dateTime('d/m/Y H:i')
                        ->placeholder('—'),
                ]),

            Infolists\Components\Section::make('Contrôle de cohérence')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('duree_reelle_minutes')
                        ->label('Durée réelle')
                        ->suffix(' min')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('affectation.ligne.duree_trajet_minutes')
                        ->label('Durée de référence')
                        ->suffix(' min'),
                    Infolists\Components\IconEntry::make('anomalie_duree')
                        ->label('Anomalie détectée')
                        ->boolean()
                        ->trueColor('danger')
                        ->falseColor('success'),
                    Infolists\Components\TextEntry::make('note_anomalie')
                        ->label('Note')
                        ->placeholder('—')
                        ->columnSpanFull(),
                ]),

            // Journal d'audit des appuis sur les boutons d'etape, avec le controle de zone.
            Infolists\Components\Section::make('Journal des pointages')
                ->schema([
                    Infolists\Components\RepeatableEntry::make('pointages')
                        ->label('')
                        ->columns(4)
                        ->schema([
                            Infolists\Components\TextEntry::make('etape')
                                ->label('Étape')
                                ->formatStateUsing(fn ($state) => $state->libelle()),
                            Infolists\Components\TextEntry::make('pointe_le')
                                ->label('Horodatage')
                                ->dateTime('d/m/Y H:i:s'),
                            Infolists\Components\TextEntry::make('distance_metres')
                                ->label('Distance à l’arrêt')
                                ->suffix(' m')
                                ->placeholder('—'),
                            Infolists\Components\IconEntry::make('dans_zone')
                                ->label('Dans la zone')
                                ->boolean(),
                        ]),
                ]),
        ]);
    }
}
