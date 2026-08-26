<?php

namespace App\Filament\Resources;

use App\Exceptions\KpayException;
use App\Filament\Resources\TransactionKpayResource\Pages;
use App\Models\TransactionKpay;
use App\Services\Kpay\KpayService;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Journal des encaissements et versements Mobile Money passes par KPay. */
class TransactionKpayResource extends Resource
{
    protected static ?string $model = TransactionKpay::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Finances';

    protected static ?string $modelLabel = 'Transaction';

    protected static ?string $pluralModelLabel = 'Transactions KPay';

    protected static ?int $navigationSort = 3;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'payout' ? 'Versement' : 'Encaissement')
                    ->color(fn (string $state) => $state === 'payout' ? 'warning' : 'success'),
                Tables\Columns\TextColumn::make('external_id')
                    ->label('Référence interne')
                    ->searchable()
                    ->copyable()
                    ->fontFamily('mono')
                    ->size('xs'),
                Tables\Columns\TextColumn::make('reference')
                    ->label('Référence KPay')
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('beneficiaire')
                    ->label('Objet')
                    ->state(fn (TransactionKpay $record) => $record->description)
                    ->wrap()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('telephone')
                    ->label('Téléphone')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('montant')
                    ->label('Montant')
                    ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' FCFA')
                    ->alignEnd()
                    ->sortable()
                    ->description(fn (TransactionKpay $record) => $record->frais
                        ? 'frais '.number_format($record->frais, 0, ',', ' ').' FCFA'
                        : null),
                Tables\Columns\TextColumn::make('statut')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'PENDING' => 'En attente',
                        'PROCESSING' => 'En traitement',
                        'COMPLETED' => 'Réussi',
                        'FAILED' => 'Échoué',
                        'CANCELLED' => 'Annulé',
                        'REFUNDED' => 'Remboursé',
                        default => $state,
                    })
                    ->color(fn (string $state) => match ($state) {
                        'COMPLETED' => 'success',
                        'FAILED', 'CANCELLED' => 'danger',
                        'REFUNDED' => 'gray',
                        'PROCESSING' => 'info',
                        default => 'warning',
                    }),
                Tables\Columns\IconColumn::make('est_test')
                    ->label('Test')
                    ->boolean()
                    ->trueIcon('heroicon-o-beaker')
                    ->falseIcon('heroicon-o-globe-alt')
                    ->trueColor('warning')
                    ->falseColor('success')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('motif_echec')
                    ->label('Motif d’échec')
                    ->placeholder('—')
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->label('Type')
                    ->options([
                        'deposit' => 'Encaissement',
                        'payout' => 'Versement',
                    ]),
                Tables\Filters\SelectFilter::make('statut')
                    ->label('Statut')
                    ->options([
                        'PENDING' => 'En attente',
                        'PROCESSING' => 'En traitement',
                        'COMPLETED' => 'Réussi',
                        'FAILED' => 'Échoué',
                        'CANCELLED' => 'Annulé',
                        'REFUNDED' => 'Remboursé',
                    ]),
                Tables\Filters\TernaryFilter::make('est_test')->label('Mode test'),
            ])
            ->actions([
                // Complement du webhook : force une relecture du statut chez KPay.
                Tables\Actions\Action::make('rafraichir')
                    ->label('Rafraîchir')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn (TransactionKpay $record) => ! $record->estTerminale() && filled($record->kpay_id))
                    ->action(function (TransactionKpay $record) {
                        try {
                            $record = app(KpayService::class)->rafraichir($record);
                        } catch (KpayException $e) {
                            Notification::make()->title('Échec')->body($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()
                            ->title('Statut mis à jour')
                            ->body("La transaction est au statut {$record->statut}.")
                            ->success()
                            ->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('payable');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTransactionKpays::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        // Les transactions naissent d'un paiement ou d'un versement, jamais d'une saisie.
        return false;
    }
}
