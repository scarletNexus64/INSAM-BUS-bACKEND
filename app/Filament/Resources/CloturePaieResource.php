<?php

namespace App\Filament\Resources;

use App\Exceptions\KpayException;
use App\Filament\Pages\ConfigurationKpay;
use App\Filament\Resources\CloturePaieResource\Pages;
use App\Models\CloturePaie;
use App\Services\Kpay\KpayConfig;
use App\Services\Kpay\KpayService;
use App\Services\PrimeService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Cloture de paie mensuelle (3.5) : recapitulatif fige par chauffeur,
 * puis versement des primes par Mobile Money via KPay.
 */
class CloturePaieResource extends Resource
{
    protected static ?string $model = CloturePaie::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-check';

    protected static ?string $navigationGroup = 'Finances';

    protected static ?string $modelLabel = 'Clôture de paie';

    protected static ?string $pluralModelLabel = 'Clôtures de paie';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('periode')
                    ->label('Période')
                    ->badge()
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('chauffeur.user.nom_complet')
                    ->label('Chauffeur')
                    ->searchable(['nom', 'prenom'])
                    ->description(fn (CloturePaie $record) => $record->chauffeur?->matricule),
                Tables\Columns\TextColumn::make('tours_valides')
                    ->label('Tours')
                    ->alignCenter()
                    ->sortable(),
                Tables\Columns\TextColumn::make('secours_realises')
                    ->label('Secours')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('jours_assiduite')
                    ->label('Assiduité')
                    ->suffix(' j')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('effectif_transporte')
                    ->label('Étudiants transportés')
                    ->alignCenter()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('total_primes_fcfa')
                    ->label('Primes')
                    ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA')
                    ->alignEnd()
                    ->color('success'),
                Tables\Columns\TextColumn::make('total_penalites_fcfa')
                    ->label('Pénalités')
                    ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA')
                    ->alignEnd()
                    ->color(fn ($state) => $state > 0 ? 'danger' : 'gray'),
                Tables\Columns\TextColumn::make('net_a_payer_fcfa')
                    ->label('Net à payer')
                    ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA')
                    ->alignEnd()
                    ->weight('bold')
                    ->sortable(),
                Tables\Columns\TextColumn::make('statut')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'brouillon' => 'Brouillon',
                        'cloturee' => 'Clôturée',
                        'payee' => 'Payée',
                        default => $s,
                    })
                    ->color(fn (string $state) => match ($state) {
                        'payee' => 'success',
                        'cloturee' => 'info',
                        default => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('periode')
                    ->label('Période')
                    ->options(fn () => CloturePaie::query()
                        ->distinct()
                        ->orderByDesc('periode')
                        ->pluck('periode', 'periode')
                        ->all()),
                Tables\Filters\SelectFilter::make('statut')
                    ->label('Statut')
                    ->options([
                        'brouillon' => 'Brouillon',
                        'cloturee' => 'Clôturée',
                        'payee' => 'Payée',
                    ]),
            ])
            ->headerActions([
                // Genere ou regenere le recapitulatif de tous les chauffeurs pour une periode.
                Tables\Actions\Action::make('cloturer')
                    ->label('Clôturer une période')
                    ->icon('heroicon-o-lock-closed')
                    ->form([
                        Forms\Components\TextInput::make('periode')
                            ->label('Période (AAAA-MM)')
                            ->required()
                            ->regex('/^\d{4}-\d{2}$/')
                            ->default(now()->subMonth()->format('Y-m'))
                            ->helperText('Fige les primes de la période et les marque comme payées.'),
                    ])
                    ->requiresConfirmation()
                    ->modalHeading('Clôturer la paie')
                    ->action(function (array $data) {
                        $clotures = app(PrimeService::class)
                            ->cloturerPeriode($data['periode'], auth()->user());

                        Notification::make()
                            ->title('Période clôturée')
                            ->body(count($clotures).' chauffeur(s) traité(s) pour '.$data['periode'].'.')
                            ->success()
                            ->send();
                    }),
            ])
            ->actions([
                // Versement du net par Mobile Money (payout KPay).
                Tables\Actions\Action::make('verser')
                    ->label('Verser')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->visible(fn (CloturePaie $record) => $record->statut === 'cloturee' && $record->net_a_payer_fcfa > 0)
                    ->form([
                        Forms\Components\TextInput::make('telephone')
                            ->label('Numéro Mobile Money')
                            ->tel()
                            ->helperText('Laisser vide pour utiliser le numéro du compte chauffeur.'),
                        Forms\Components\Select::make('provider')
                            ->label('Opérateur')
                            ->options(ConfigurationKpay::providers())
                            ->searchable()
                            ->helperText('Laisser vide pour l’opérateur par défaut.'),
                    ])
                    ->requiresConfirmation()
                    ->modalHeading('Verser les primes')
                    ->modalDescription(fn (CloturePaie $record) => sprintf(
                        'Un versement de %s FCFA sera envoyé à %s.',
                        number_format($r->net_a_payer_fcfa, 0, ',', ' '),
                        $r->chauffeur?->user?->nom_complet ?? 'ce chauffeur',
                    ))
                    ->action(function (CloturePaie $record, array $data) {
                        try {
                            $transaction = app(KpayService::class)->verserPrimes(
                                $record,
                                $data['telephone'] ?: null,
                                $data['provider'] ?: null,
                            );
                        } catch (KpayException $e) {
                            Notification::make()
                                ->title('Versement impossible')
                                ->body($e->getMessage())
                                ->danger()
                                ->persistent()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Versement initié')
                            ->body("Référence {$transaction->external_id}. "
                                .'Le statut définitif arrivera par notification KPay.')
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    // Campagne de versement : traite chaque cloture eligible et rapporte le bilan.
                    Tables\Actions\BulkAction::make('verser_lot')
                        ->label('Verser les primes sélectionnées')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Verser les primes en lot')
                        ->action(function (Collection $records) {
                            $kpay = app(KpayService::class);
                            $reussis = 0;
                            $echecs = [];

                            foreach ($records as $cloture) {
                                if ($cloture->statut !== 'cloturee' || $cloture->net_a_payer_fcfa <= 0) {
                                    continue;
                                }

                                try {
                                    $kpay->verserPrimes($cloture);
                                    $reussis++;
                                } catch (KpayException $e) {
                                    $echecs[] = ($cloture->chauffeur?->matricule ?? "#{$cloture->id}")
                                        .' : '.$e->getMessage();
                                }
                            }

                            Notification::make()
                                ->title("{$reussis} versement(s) initié(s)")
                                ->body($echecs
                                    ? count($echecs).' échec(s) — '.implode(' | ', array_slice($echecs, 0, 3))
                                    : 'Tous les versements sélectionnés ont été transmis.')
                                ->color($echecs ? 'warning' : 'success')
                                ->persistent(filled($echecs))
                                ->send();
                        }),
                ]),
            ])
            ->defaultSort('periode', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('chauffeur.user');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCloturePaies::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        // Les clotures sont produites par le calcul de paie, pas saisies a la main.
        return false;
    }
}
