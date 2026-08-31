<?php

namespace App\Models;

use App\Enums\RoleUtilisateur;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser, HasName
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'nom', 'prenom', 'telephone', 'email', 'password', 'pin', 'role', 'actif', 'photo_path',
    ];

    protected $hidden = ['password', 'pin', 'remember_token'];

    protected function casts(): array
    {
        return [
            'telephone_verified_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'pin' => 'hashed',
            'pin_bloque_jusqu_a' => 'datetime',
            'actif' => 'boolean',
            'role' => RoleUtilisateur::class,
        ];
    }

    public function etudiant(): HasOne
    {
        return $this->hasOne(Etudiant::class);
    }

    public function chauffeur(): HasOne
    {
        return $this->hasOne(Chauffeur::class);
    }

    public function notificationsApp(): HasMany
    {
        return $this->hasMany(NotificationApp::class);
    }

    /** Appareils mobiles ou l'utilisateur est connecte, pour le push FCM. */
    public function appareils(): HasMany
    {
        return $this->hasMany(Appareil::class);
    }

    protected static function booted(): void
    {
        // Un PIN repose — par l'interesse ou par la regulation — remet le
        // compteur d'essais a zero : sans cela, un compte reinitialise
        // apres cinq erreurs resterait ferme avec son nouveau code.
        static::saving(function (self $utilisateur) {
            if ($utilisateur->isDirty('pin') && filled($utilisateur->pin)) {
                $utilisateur->pin_essais = 0;
                $utilisateur->pin_bloque_jusqu_a = null;
            }
        });
    }

    /** Un etudiant qui n'a pas encore choisi son PIN doit le faire. */
    public function aUnPin(): bool
    {
        return filled($this->pin);
    }

    public function getNomCompletAttribute(): string
    {
        return trim("{$this->prenom} {$this->nom}");
    }

    /** Filament : seuls gestionnaires et admins actifs entrent dans le back-office. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->actif && $this->role->accedeAuBackOffice();
    }

    public function getFilamentName(): string
    {
        return $this->nom_complet;
    }
}
