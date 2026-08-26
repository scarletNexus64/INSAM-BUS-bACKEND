<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleUtilisateur;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ConnexionRequest;
use App\Http\Requests\Api\InscriptionEtudiantRequest;
use App\Http\Resources\UserResource;
use App\Models\Etudiant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Inscription d'un etudiant avec choix de sa ligne et de son point de ramassage (3.1). */
    public function inscription(InscriptionEtudiantRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        $user = DB::transaction(function () use ($donnees) {
            $user = User::create([
                'nom' => $donnees['nom'],
                'prenom' => $donnees['prenom'] ?? null,
                'telephone' => $donnees['telephone'],
                'email' => $donnees['email'] ?? null,
                'password' => $donnees['password'],
                'role' => RoleUtilisateur::Etudiant,
                'actif' => true,
            ]);

            Etudiant::create([
                'user_id' => $user->id,
                'matricule_insam' => $donnees['matricule_insam'],
                'ligne_id' => $donnees['ligne_id'] ?? null,
                'arret_id' => $donnees['arret_id'] ?? null,
            ]);

            return $user;
        });

        return response()->json([
            'message' => 'Inscription réussie.',
            'token' => $user->createToken('mobile')->plainTextToken,
            'utilisateur' => new UserResource($user->load('etudiant.ligne', 'etudiant.arret')),
        ], 201);
    }

    /** Connexion par telephone + mot de passe, commune aux apps etudiant et chauffeur. */
    public function connexion(ConnexionRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        $user = User::where('telephone', $donnees['telephone'])->first();

        if (! $user || ! Hash::check($donnees['password'], $user->password)) {
            throw ValidationException::withMessages([
                'telephone' => ['Identifiants incorrects.'],
            ]);
        }

        if (! $user->actif) {
            throw ValidationException::withMessages([
                'telephone' => ['Ce compte est désactivé.'],
            ]);
        }

        return response()->json([
            'token' => $user->createToken($donnees['appareil'] ?? 'mobile')->plainTextToken,
            'utilisateur' => new UserResource($user->load('etudiant.ligne', 'etudiant.arret', 'chauffeur')),
        ]);
    }

    /** Profil de l'utilisateur connecte. */
    public function profil(Request $request): UserResource
    {
        return new UserResource(
            $request->user()->load('etudiant.ligne', 'etudiant.arret', 'chauffeur'),
        );
    }

    /** Revoque le token courant. */
    public function deconnexion(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnexion effectuée.']);
    }
}
