<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WebhookKpayResource\Pages;
use App\Models\WebhookKpay;
use App\Services\Kpay\KpayService;
use App\Models\TransactionKpay;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Journal des notifications recues de KPay.
 *
 * C'est le poste de surveillance de la chaine de paiement : une signature
 * refusee ou un traitement en echec s'y lisent immediatement, alors qu'ils
 * resteraient invisibles depuis les transactions seules.
 */
class WebhookKpayResource extends Resource
{
    protected static ?string $model = WebhookKpay::class;

    protected static ?string $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?string $navigationGroup = 'Finances';

    protected static ?string $modelLabel = 'Notification';

    protected static ?string $pluralModelLabel = 'Webhooks KPay';

    protected static ?int $navigationSort = 4;

    /** Attire l'oeil sur les notifications restees en echec. */
    public static function getNavigationBadge(): ?string
    {
        $enEchec = static::getModel()::query()
            ->where(fn ($q) => $q->where('signature_valide', false)->orWhereNotNull('erreur_traitement'))
            ->whereDate('recu_le', '>=', now()->subDay())
            ->count();

        return $enEchec > 0 ? (string) $enEchec : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('recu_le')
                    ->label('Reçu le')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable()
                    ->description(fn (WebhookKpay $record) => $record->recu_le?->diffForHumans()),

                Tables\Columns\TextColumn::make('evenement')
                    ->label('Événement')
                    ->badge()
                    ->searchable()
                    ->color(fn (string $state) => match (true) {
                        str_ends_with($state, '.completed') => 'success',
                        str_ends_with($state, '.failed'),
                        str_ends_with($state, '.cancelled') => 'danger',
                        str_starts_with($state, 'refund.') => 'gray',
                        default => 'info',
                    }),

                Tables\Columns\TextColumn::make('external_id')
                    ->label('Référence interne')
                    ->placeholder('—')
                    ->searchable()
                    ->copyable()
                    ->fontFamily('mono')
                    ->size('xs'),

                Tables\Columns\TextColumn::make('kpay_id')
                    ->label('Identifiant KPay')
                    ->placeholder('—')
                    ->searchable()
                    ->fontFamily('mono')
                    ->size('xs')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('statut')
                    ->label('Statut annoncé')
                    ->badge()
                    ->placeholder('—')
                    ->color(fn (?string $state) => match ($state) {
                        'COMPLETED' => 'success',
                        'FAILED', 'CANCELLED' => 'danger',
                        'PROCESSING' => 'info',
                        default => 'warning',
                    }),

                Tables\Columns\IconColumn::make('signature_valide')
                    ->label('Signature')
                    ->boolean()
                    ->trueIcon('heroicon-o-lock-closed')
                    ->falseIcon('heroicon-o-lock-open')
                    ->trueColor('success')
                    ->falseColor('danger')
                    ->alignCenter(),

                Tables\Columns\IconColumn::make('traite')
                    ->label('Traité')
                    ->boolean()
                    ->alignCenter(),

                Tables\Columns\TextColumn::make('erreur_traitement')
                    ->label('Anomalie')
                    ->placeholder('—')
                    ->color('danger')
                    ->wrap(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('evenement')
                    ->label('Événement')
                    ->options(fn () => WebhookKpay::query()
                        ->distinct()
                        ->orderBy('evenement')
                        ->pluck('evenement', 'evenement')
                        ->all()),

                Tables\Filters\TernaryFilter::make('signature_valide')
                    ->label('Signature valide'),

                Tables\Filters\TernaryFilter::make('traite')
                    ->label('Traité'),

                Tables\Filters\Filter::make('en_anomalie')
                    ->label('En anomalie seulement')
                    ->query(fn ($query) => $query->where(
                        fn ($q) => $q->where('signature_valide', false)->orWhereNotNull('erreur_traitement'),
                    )),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->label('Charge utile')
                    ->modalHeading('Contenu reçu de KPay')
                    ->infolist([
                        \Filament\Infolists\Components\TextEntry::make('evenement')->label('Événement'),
                        \Filament\Infolists\Components\TextEntry::make('charge_utile')
                            ->label('')
                            ->formatStateUsing(fn ($state) => json_encode(
                                $state,
                                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                            ))
                            ->fontFamily('mono')
                            ->size('xs')
                            ->columnSpanFull(),
                    ]),

                // Un webhook perdu ne doit pas laisser une transaction en suspens :
                // on retombe sur la consultation directe, qui fait autorite a defaut.
                Tables\Actions\Action::make('rejouer')
                    ->label('Relire le statut')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn (WebhookKpay $record) => filled($record->external_id) || filled($record->kpay_id))
                    ->action(function (WebhookKpay $record) {
                        $transaction = TransactionKpay::query()
                            ->when($record->external_id, fn ($q) => $q->where('external_id', $record->external_id))
                            ->when(
                                ! $record->external_id && $record->kpay_id,
                                fn ($q) => $q->where('kpay_id', $record->kpay_id),
                            )
                            ->first();

                        if (! $transaction) {
                            Notification::make()
                                ->title('Transaction introuvable')
                                ->body('Aucune transaction locale ne correspond à cette notification.')
                                ->warning()
                                ->send();

                            return;
                        }

                        try {
                            $transaction = app(KpayService::class)->rafraichir($transaction);
                        } catch (\App\Exceptions\KpayException $e) {
                            Notification::make()->title('Échec')->body($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()
                            ->title('Statut relu')
                            ->body("La transaction est au statut {$transaction->statut}.")
                            ->success()
                            ->send();
                    }),
            ])
            ->defaultSort('recu_le', 'desc')
            ->poll('30s');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWebhookKpays::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        // Un webhook naît d'un appel de KPay, jamais d'une saisie.
        return false;
    }
}
