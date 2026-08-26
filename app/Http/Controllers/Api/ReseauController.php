<?php

namespace App\Http\Controllers\Api;

use App\Enums\TypeLieu;
use App\Http\Controllers\Controller;
use App\Http\Resources\LieuResource;
use App\Http\Resources\ParcoursResource;
use App\Models\Lieu;
use App\Models\Parcours;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Catalogue du réseau : lieux desservis et parcours (CDC §3.1).
 */
class ReseauController extends Controller
{
    /**
     * Points de ramassage proposés à l'étudiant à l'inscription.
     *
     * Seuls les lieux réellement desservis par un parcours actif sont
     * renvoyés : proposer un arrêt qu'aucun bus ne dessert n'aurait pas
     * de sens. Le campus, lui, n'est pas demandé — il change d'un jour à
     * l'autre selon l'emploi du temps.
     */
    public function pointsRamassage(): AnonymousResourceCollection
    {
        $lieux = Lieu::query()
            ->where('actif', true)
            ->where('type', TypeLieu::Ramassage)
            ->whereHas('etapes.parcours', fn ($q) => $q->where('actif', true))
            ->with(['etapes.parcours.ligne'])
            ->orderBy('nom')
            ->get();

        return LieuResource::collection($lieux);
    }

    /** Tous les lieux du réseau, campus compris. */
    public function lieux(): AnonymousResourceCollection
    {
        $lieux = Lieu::query()
            ->where('actif', true)
            ->orderBy('type')
            ->orderBy('nom')
            ->get();

        return LieuResource::collection($lieux);
    }

    /** Parcours actifs, avec leurs étapes ordonnées. */
    public function parcours(): AnonymousResourceCollection
    {
        $parcours = Parcours::query()
            ->where('actif', true)
            ->with(['ligne', 'etapes.lieu'])
            ->get();

        return ParcoursResource::collection($parcours);
    }
}
