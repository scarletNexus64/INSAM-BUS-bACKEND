<?php

namespace App\Models;

use App\Enums\StatutAbonnement;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Abonnement extends Model
{
    use HasFactory;

    protected $fillable = [
        'etudiant_id', 'tarif_id', 'date_debut', 'date_fin', 'montant_paye_fcfa',
        'trajets_restants', 'statut', 'moyen_paiement', 'reference_paiement', 'paye_le',
    ];

    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'montant_paye_fcfa' => 'integer',
            'trajets_restants' => 'integer',
            'statut' => StatutAbonnement::class,
            'paye_le' => 'datetime',
        ];
    }

    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(Etudiant::class);
    }

    public function tarif(): BelongsTo
    {
        return $this->belongsTo(Tarif::class);
    }

    public function trajets(): HasMany
    {
        return $this->hasMany(Trajet::class);
    }

    public function estUtilisable(): bool
    {
        return $this->statut === StatutAbonnement::Actif
            && $this->date_debut->lte(today())
            && $this->date_fin->gte(today())
            && ($this->trajets_restants === null || $this->trajets_restants > 0);
    }
}
