<?php

namespace App\Filament\Pages;

use App\Exceptions\KpayException;
use App\Models\Parametre;
use App\Services\Kpay\KpayClient;
use App\Services\Kpay\KpayConfig;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Configuration de la passerelle de paiement KPay.
 *
 * Les cles sont saisies ici et stockees chiffrees en base : rien n'est place
 * dans le .env, ce qui permet de les faire tourner sans redeploiement.
 */
class ConfigurationKpay extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $navigationGroup = 'Paramètres';

    protected static ?string $navigationLabel = 'Configuration KPay';

    protected static ?string $title = 'Configuration KPay';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pages.configuration-kpay';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** Seuls les administrateurs manipulent les clés de paiement. */
    public static function canAccess(): bool
    {
        return auth()->user()?->role === \App\Enums\RoleUtilisateur::Admin;
    }

    public function mount(): void
    {
        $config = app(KpayConfig::class);

        $this->form->fill([
            'url_base' => $config->urlBase(),
            'cle_api' => $config->cleApi(),
            'cle_secrete' => $config->cleSecrete(),
            'secret_webhook' => $config->secretWebhook(),
            'provider_defaut' => $config->providerDefaut(),
            'devise' => $config->devise(),
            'actif' => $config->estActif(),
            'payout_auto' => $config->payoutAutomatique(),
            'montant_min_payout' => $config->montantMinimumPayout(),
            'url_publique' => $config->urlPublique(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identifiants d’API')
                    ->description('L’environnement est déterminé par le préfixe de la clé publique : '
                        .'« kpay_test_ » pour le bac à sable, « kpay_live_ » pour la production. '
                        .'La clé secrète a la même forme dans les deux environnements. '
                        .'Les clés sont chiffrées en base.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('url_base')
                            ->label('URL de base')
                            ->required()
                            ->url()
                            ->default('https://admin.kpay.site')
                            ->helperText('Identique en test et en production.')
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('cle_api')
                            ->label('Clé publique (X-API-Key)')
                            ->password()
                            ->revealable()
                            ->autocomplete(false)
                            ->placeholder('kpay_test_… ou kpay_live_…')
                            ->helperText('Détermine l’environnement utilisé.'),

                        Forms\Components\TextInput::make('cle_secrete')
                            ->label('Clé secrète (X-Secret-Key)')
                            ->password()
                            ->revealable()
                            ->autocomplete(false)
                            ->placeholder('64 caractères hexadécimaux')
                            // La clé secrète ne porte aucun marqueur d'environnement :
                            // seule la clé publique distingue le sandbox de la production.
                            ->helperText('64 caractères hexadécimaux, sans préfixe.'),

                        Forms\Components\TextInput::make('secret_webhook')
                            ->label('Secret de signature des webhooks')
                            ->password()
                            ->revealable()
                            ->autocomplete(false)
                            ->helperText('Sert à vérifier le HMAC-SHA256 des notifications reçues.')
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Paramètres des transactions')
                    ->columns(3)
                    ->schema([
                        Forms\Components\Select::make('provider_defaut')
                            ->label('Opérateur par défaut')
                            ->options(self::providers())
                            ->searchable()
                            ->required()
                            ->helperText('Utilisé si l’opérateur n’est pas précisé.'),

                        Forms\Components\TextInput::make('devise')
                            ->label('Devise')
                            ->required()
                            ->maxLength(5)
                            ->default('XAF')
                            ->helperText('Déduite du pays de l’opérateur.'),

                        Forms\Components\TextInput::make('montant_min_payout')
                            ->label('Minimum de versement')
                            ->suffix('FCFA')
                            ->numeric()
                            ->minValue(100)
                            ->default(100)
                            ->helperText('Minimum KPay : 100 XAF en zone Cameroun.'),
                    ]),

                Forms\Components\Section::make('Activation')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Toggle::make('actif')
                            ->label('Activer les paiements KPay')
                            ->helperText('Désactivé, aucun encaissement ni versement n’est émis.'),

                        Forms\Components\Toggle::make('payout_auto')
                            ->label('Verser les primes automatiquement à la clôture')
                            ->helperText('Sinon, le versement se déclenche manuellement depuis les clôtures de paie.'),
                    ]),

                Forms\Components\Section::make('URLs de notification (webhooks)')
                    ->description('KPay accepte quatre URLs : une par famille d’événements, '
                        .'plus une générique en repli. Recopiez-les dans le tableau de bord KPay. '
                        .'En développement, le serveur n’est joignable que par un tunnel : '
                        .'indiquez alors l’adresse publique ci-dessous.')
                    ->schema([
                        Forms\Components\TextInput::make('url_publique')
                            ->label('Adresse publique de l’application')
                            ->url()
                            ->placeholder('https://mon-tunnel.ngrok-free.dev')
                            ->helperText('Laissez vide pour utiliser l’URL de l’application. '
                                .'KPay exige HTTPS avec un certificat valide.')
                            ->live(onBlur: true)
                            ->columnSpanFull(),

                        Forms\Components\Placeholder::make('url_generique')
                            ->label('Générique (repli)')
                            ->content(fn () => $this->urlWebhook('generique'))
                            ->helperText('Reçoit tout événement dont l’URL dédiée n’est pas définie.'),

                        Forms\Components\Placeholder::make('url_depots')
                            ->label('Dépôts — payment.*')
                            ->content(fn () => $this->urlWebhook('depots'))
                            ->helperText('Encaissement des abonnements étudiants.'),

                        Forms\Components\Placeholder::make('url_retraits')
                            ->label('Retraits — payout.*')
                            ->content(fn () => $this->urlWebhook('retraits'))
                            ->helperText('Versement des primes aux chauffeurs.'),

                        Forms\Components\Placeholder::make('url_remboursements')
                            ->label('Remboursements — refund.*')
                            ->content(fn () => $this->urlWebhook('remboursements'))
                            ->helperText('Un remboursement abouti annule le pass correspondant.'),
                    ])
                    ->columns(2),
            ])
            ->statePath('data');
    }

    /**
     * URL de callback d'une famille, batie sur l'adresse saisie a l'instant.
     *
     * Le champ est « live » : l'URL affichee suit la saisie sans qu'il faille
     * enregistrer d'abord pour verifier ce qu'on va recopier chez KPay.
     */
    protected function urlWebhook(string $famille): string
    {
        $racine = rtrim($this->data['url_publique'] ?? '', '/');

        if (blank($racine)) {
            return app(KpayConfig::class)->urlsWebhook()[$famille];
        }

        return $racine.match ($famille) {
            'depots' => '/api/webhook/deposit',
            'retraits' => '/api/webhook/payout',
            'remboursements' => '/api/webhook/refunds',
            default => '/api/webhook/kpay',
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tester')
                ->label('Tester la connexion')
                ->icon('heroicon-o-signal')
                ->color('gray')
                ->action('testerConnexion'),

            Action::make('enregistrer')
                ->label('Enregistrer')
                ->icon('heroicon-o-check')
                ->action('enregistrer'),
        ];
    }

    public function enregistrer(): void
    {
        $donnees = $this->form->getState();

        Parametre::ecrire(KpayConfig::URL_BASE, $donnees['url_base'], KpayConfig::GROUPE);
        Parametre::ecrire(KpayConfig::PROVIDER_DEFAUT, $donnees['provider_defaut'], KpayConfig::GROUPE);
        Parametre::ecrire(KpayConfig::DEVISE, $donnees['devise'], KpayConfig::GROUPE);
        Parametre::ecrire(KpayConfig::ACTIF, $donnees['actif'] ? '1' : '0', KpayConfig::GROUPE);
        Parametre::ecrire(KpayConfig::PAYOUT_AUTO, $donnees['payout_auto'] ? '1' : '0', KpayConfig::GROUPE);
        Parametre::ecrire(KpayConfig::MONTANT_MIN_PAYOUT, (string) $donnees['montant_min_payout'], KpayConfig::GROUPE);
        Parametre::ecrire(KpayConfig::URL_PUBLIQUE, $donnees['url_publique'] ?? '', KpayConfig::GROUPE);

        // Les secrets ne sont reecrits que s'ils ont ete saisis, et toujours chiffres.
        foreach ([
            KpayConfig::CLE_API => 'cle_api',
            KpayConfig::CLE_SECRETE => 'cle_secrete',
            KpayConfig::SECRET_WEBHOOK => 'secret_webhook',
        ] as $cle => $champ) {
            if (filled($donnees[$champ] ?? null)) {
                Parametre::ecrire($cle, $donnees[$champ], KpayConfig::GROUPE, chiffre: true);
            }
        }

        Notification::make()
            ->title('Configuration enregistrée')
            ->body('Environnement actif : '.app(KpayConfig::class)->environnement())
            ->success()
            ->send();
    }

    /** Verifie les cles saisies en interrogeant l'endpoint d'information de l'application. */
    public function testerConnexion(): void
    {
        $this->enregistrer();

        try {
            $infos = app(KpayClient::class)->informationsApplication();
        } catch (KpayException $e) {
            Notification::make()
                ->title('Connexion échouée')
                ->body($e->getMessage())
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        Notification::make()
            ->title('Connexion réussie')
            ->body(sprintf(
                'Application « %s » — environnement %s.',
                $infos['name'] ?? $infos['applicationName'] ?? 'inconnue',
                app(KpayConfig::class)->environnement(),
            ))
            ->success()
            ->send();
    }

    /** Catalogue des operateurs supportes par KPay. */
    public static function providers(): array
    {
        return [
            'MTN_MOMO_CMR' => 'Cameroun — MTN MoMo',
            'ORANGE_CMR' => 'Cameroun — Orange Money',
            'AIRTEL_GAB' => 'Gabon — Airtel Money',
            'AIRTEL_COG' => 'Congo — Airtel Money',
            'MTN_MOMO_COG' => 'Congo — MTN MoMo',
            'MTN_MOMO_BEN' => 'Bénin — MTN MoMo',
            'MOOV_BEN' => 'Bénin — Moov',
            'MTN_MOMO_CIV' => 'Côte d’Ivoire — MTN MoMo',
            'ORANGE_CIV' => 'Côte d’Ivoire — Orange Money',
            'ORANGE_SEN' => 'Sénégal — Orange Money',
            'FREE_SEN' => 'Sénégal — Free',
            'MPESA_KEN' => 'Kenya — M-Pesa',
            'VODACOM_MPESA_COD' => 'RD Congo — Vodacom M-Pesa',
            'AIRTEL_COD' => 'RD Congo — Airtel Money',
            'ORANGE_COD' => 'RD Congo — Orange Money',
            'MTN_MOMO_RWA' => 'Rwanda — MTN MoMo',
            'AIRTEL_RWA' => 'Rwanda — Airtel Money',
            'ORANGE_SLE' => 'Sierra Leone — Orange Money',
            'MTN_MOMO_UGA' => 'Ouganda — MTN MoMo',
            'AIRTEL_OAPI_UGA' => 'Ouganda — Airtel Money',
            'MTN_MOMO_ZMB' => 'Zambie — MTN MoMo',
            'AIRTEL_OAPI_ZMB' => 'Zambie — Airtel Money',
            'ZAMTEL_ZMB' => 'Zambie — Zamtel',
        ];
    }
}
