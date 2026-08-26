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
        'nom', 'prenom', 'telephone', 'email', 'password', 'role', 'actif', 'photo_path',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'telephone_verified_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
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
