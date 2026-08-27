<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleUtilisateur;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ChangerPointRamassageRequest;
use App\Http\Requests\Api\CompleterProfilRequest;
use App\Http\Requests\Api\ConnexionRequest;
use App\Http\Requests\Api\DemanderOtpRequest;
use App\Http\Requests\Api\VerifierOtpRequest;
use App\Http\Resources\UserResource;
use App\Models\Etudiant;
use App\Models\User;
use App\Services\OtpService;
use App\Services\PresenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly OtpService $otp) {}

    /**
     * Envoie un code de connexion a l'adresse indiquee (3.1).
     *
     * Aucune information n'est revelee sur l'existence du compte : une
     * adresse inconnue recoit un code comme une autre, et le compte sera
     * cree a la verification. Un chauffeur, lui, est signale des ici pour
     * que l'application n'affiche pas d'ecran de saisie de code.
     */
    public function demanderCode(DemanderOtpRequest $request): JsonResponse
    {
        $email = mb_strtolower(trim($request->validated('email')));

        $utilisateur = User::where('email', $email)->first();

        // Les chauffeurs sont crees au back-office : leur compte existe
        // deja et se deverrouille par mot de passe, pas par code.
        if ($utilisateur && $utilisateur->role !== RoleUtilisateur::Etudiant) {
            return response()->json([
                'canal' => 'mot_de_passe',
                'role' => $utilisateur->role->value,
                'message' => 'Ce compte se connecte avec son mot de passe.',
            ]);
        }

        $expireA = $this->otp->demander($email, $request->ip());

        return response()->json([
            'canal' => 'email',
            'message' => 'Un code à 6 chiffres vient de t’être envoyé.',
            'expire_a' => $expireA->toIso8601String(),
            'renvoi_possible_dans' => OtpService::DELAI_RENVOI_SECONDES,
        ]);
    }

    /**
     * Verifie le code et ouvre la session (3.1).
     *
     * Une adresse inconnue donne lieu a la creation du compte etudiant :
     * son profil reste a completer, ce que signale `profil_complet`.
     */
    public function verifierCode(VerifierOtpRequest $request): JsonResponse
    {
        $donnees = $request->validated();
        $email = mb_strtolower(trim($donnees['email']));

        $this->otp->verifier($email, $donnees['code']);

        $utilisateur = User::firstOrCreate(
            ['email' => $email],
            [
                'role' => RoleUtilisateur::Etudiant,
                'actif' => true,
            ],
        );

        // L'adresse vient d'etre prouvee par le code.
        $utilisateur->forceFill(['email_verified_at' => now()])->save();

        if (! $utilisateur->actif) {
            throw ValidationException::withMessages([
                'email' => ['Ce compte est désactivé.'],
            ]);
        }

        // La fiche etudiant accompagne le compte des sa creation, meme
        // vide : les ecrans de suivi s'y rattachent.
        if ($utilisateur->role === RoleUtilisateur::Etudiant) {
            Etudiant::firstOrCreate(['user_id' => $utilisateur->id]);
        }

        $utilisateur->load('etudiant.lieuRamassage', 'chauffeur');

        return response()->json([
            'token' => $utilisateur->createToken($donnees['appareil'] ?? 'mobile')->plainTextToken,
            'profil_complet' => $this->profilEstComplet($utilisateur),
            'utilisateur' => new UserResource($utilisateur),
        ]);
    }

    /**
     * Enregistre le profil complete par l'etudiant (3.1).
     *
     * Le matricule peut rester vide : l'etudiant qui ne le retrouve pas le
     * renseignera plus tard depuis son profil.
     */
    public function completerProfil(CompleterProfilRequest $request): JsonResponse
    {
        $donnees = $request->validated();
        $utilisateur = $request->user();

        DB::transaction(function () use ($donnees, $utilisateur) {
            $utilisateur->update([
                'prenom' => $donnees['prenom'],
                'nom' => $donnees['nom'],
                'telephone' => $donnees['telephone'],
            ]);

            $utilisateur->etudiant()->updateOrCreate(
                ['user_id' => $utilisateur->id],
                [
                    'matricule_insam' => $donnees['matricule_insam'] ?? null,
                    'lieu_ramassage_id' => $donnees['lieu_ramassage_id'],
                ],
            );
        });

        $utilisateur->refresh()->load('etudiant.lieuRamassage');

        return response()->json([
            'message' => 'Profil enregistré.',
            'profil_complet' => $this->profilEstComplet($utilisateur),
            'utilisateur' => new UserResource($utilisateur),
        ]);
    }

    /**
     * Changement du point de ramassage habituel.
     *
     * L'etudiant qui demenage corrige son arret sans repasser par la
     * completion de profil, qui exigerait de ressaisir toute son identite.
     */
    public function changerPointRamassage(ChangerPointRamassageRequest $request): JsonResponse
    {
        $utilisateur = $request->user();
        $etudiant = $utilisateur->etudiant
            ?? abort(403, 'Votre compte n’est pas rattaché à un profil étudiant.');

        $etudiant->update([
            'lieu_ramassage_id' => $request->validated('lieu_ramassage_id'),
        ]);

        $utilisateur->refresh()->load('etudiant.lieuRamassage');

        return response()->json([
            'message' => 'Point de ramassage mis à jour.',
            // L'application relit ce drapeau a chaque reponse : l'omettre
            // renverrait l'etudiant vers la completion de profil.
            'profil_complet' => $this->profilEstComplet($utilisateur),
            'utilisateur' => new UserResource($utilisateur),
        ]);
    }

    /** Connexion par telephone + mot de passe, reservee aux chauffeurs et au back-office. */
    public function connexion(ConnexionRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        $user = User::where('telephone', $donnees['telephone'])->first();

        if (! $user || ! $user->password || ! Hash::check($donnees['password'], $user->password)) {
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
            'profil_complet' => $this->profilEstComplet($user),
            'utilisateur' => new UserResource($user->load('etudiant.lieuRamassage', 'chauffeur')),
        ]);
    }

    /** Profil de l'utilisateur connecte. */
    public function profil(Request $request): JsonResponse
    {
        $utilisateur = $request->user()->load('etudiant.lieuRamassage', 'chauffeur');

        return response()->json([
            'profil_complet' => $this->profilEstComplet($utilisateur),
            'utilisateur' => new UserResource($utilisateur),
        ]);
    }

    /** Revoque le token courant. */
    public function deconnexion(Request $request, PresenceService $presences): JsonResponse
    {
        $utilisateur = $request->user();

        // Un chauffeur qui se deconnecte doit quitter la carte des
        // etudiants sur-le-champ : attendre l'expiration du delai de grace
        // laisserait un bus fantome stationne a sa derniere position.
        if ($chauffeur = $utilisateur->chauffeur) {
            $presences->quitter($chauffeur);
        }

        $utilisateur->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnexion effectuée.']);
    }

    /**
     * Un chauffeur est renseigne par l'administration : son profil est
     * complet par construction. Un etudiant doit avoir son identite, son
     * telephone et son point de ramassage.
     */
    private function profilEstComplet(User $utilisateur): bool
    {
        if ($utilisateur->role !== RoleUtilisateur::Etudiant) {
            return true;
        }

        $etudiant = $utilisateur->etudiant;

        return filled($utilisateur->nom)
            && filled($utilisateur->prenom)
            && filled($utilisateur->telephone)
            && $etudiant?->lieu_ramassage_id !== null;
    }
}
