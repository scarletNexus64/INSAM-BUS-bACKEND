# INSAM BUS — Backend

Backend de la plateforme de gestion de transport étudiant **INSAM BUS** :
API REST pour les applications mobiles Flutter (étudiant et chauffeur) et
back-office de régulation pour le gestionnaire de flotte.

## Stack

| Composant | Choix |
| --- | --- |
| Framework | Laravel 13 (PHP 8.3) |
| Base de données | PostgreSQL 17 + PostGIS |
| Back-office | Filament v3 (`/admin`) |
| Auth API | Laravel Sanctum (tokens) |
| Temps réel | Laravel Reverb (WebSocket) |
| Paiements | KPay (Mobile Money) — dépôts et retraits |

## Installation

```bash
composer install
cp .env.example .env && php artisan key:generate

createdb insam_bus
psql -d insam_bus -c "CREATE EXTENSION IF NOT EXISTS postgis;"

php artisan migrate --seed
```

## Lancement

`./server.sh` démarre les quatre services d'un coup et affiche leurs logs
entrelacés, chaque ligne préfixée par le service qui l'émet. **Ctrl+C arrête tout.**

```bash
./server.sh              # démarrage normal
./server.sh --fresh      # réinitialise la base (migrate:fresh --seed) au préalable
./server.sh --no-cache   # sans mise en cache config/routes (rechargement à chaud)
```

| Service | Rôle |
| --- | --- |
| `http` | Serveur applicatif (API + back-office) |
| `reverb` | WebSocket temps réel |
| `queue` | File d'attente (broadcast, notifications) |
| `schedule` | Tâches planifiées |

Le script vérifie avant tout démarrage que la base répond et que les ports sont
libres, applique les migrations en attente, et arrête l'ensemble si l'un des
services tombe. Les logs sont conservés dans `storage/logs/dev/`.

Variables d'environnement : `INSAM_PORT` (8001), `INSAM_HOST` (0.0.0.0),
`INSAM_QUEUES` (default).

Pour un lancement manuel, service par service :

```bash
php artisan serve --host=0.0.0.0 --port=8001
php artisan reverb:start
php artisan queue:work
php artisan schedule:work
```

Comptes de démonstration (mot de passe `password` là où il s'applique) :

| Rôle | Identifiant | Connexion |
| --- | --- | --- |
| Administrateur | `admin@insam.bf` / `+22670000001` | mot de passe |
| Gestionnaire de flotte | `flotte@insam.bf` / `+22670000002` | mot de passe |
| Chauffeur (apps mobiles) | `chauffeur@insam.edu` / `+237677889900` | mot de passe |
| Étudiant (apps mobiles) | `etudiant@insam.edu` | code reçu par email |
| Chauffeur (jeu d'essai) | `+22670100001` | mot de passe |
| Étudiant (jeu d'essai) | `+22670200101` | mot de passe |

Le compte `etudiant@insam.edu` a son profil déjà complet (ligne Kango,
matricule `24A0157`) : il entre directement dans l'application. Son code de
connexion arrive dans Mailpit, sur <http://localhost:8025>.

## Modèle métier

Les 5 étapes du cycle de pointage (§3.2 du cahier des charges) sont **séquentielles** :
chaque étape exige que la précédente soit pointée.

```
Démarrage service → Arrivé au point → Saisie effectif → Départ → Arrivée campus
    (en_attente)      (embarquement)   (embarquement)  (en_transit)  (terminé)
```

### Règles de contrôle et d'anti-fraude (§3.4)

| Règle | Implémentation |
| --- | --- |
| Validation par zone géographique | `GeoService` — les étapes *Arrivé au point*, *Départ* et *Arrivée campus* exigent d'être dans le rayon de l'arrêt (150 m par défaut, paramétrable par arrêt). |
| Cohérence temporelle | Un tour clôturé en moins de 50 % de la durée de référence de la ligne est marqué `anomalie_duree` et **ne génère aucune prime** tant qu'un gestionnaire ne l'a pas régularisé. |
| Contrôle croisé des dépannages | La prime de secours exige la confirmation **conjointe** de la panne et de la prise en charge d'au moins un passager. |
| Comptage | L'effectif saisi est borné par la capacité du bus ; chaque appui sur un bouton est journalisé avec sa position GPS et sa distance à l'arrêt. |

### Formule des primes (§3.3)

```
Bonus Total = (Tours_Valides × P_tour) + (Secours × P_secours) + Prime_Assiduité − Pénalités
```

Barème par défaut, modifiable dans **Paramètres → Barèmes de primes** :

| Prime | Montant | Condition |
| --- | --- | --- |
| Prime de tour | 500 FCFA | Tour clôturé sans anomalie de durée |
| Prime de secours | 2 000 FCFA | Panne confirmée **et** passagers pris en charge |
| Prime d'assiduité | 500 FCFA/jour | 100 % des tours prévus réalisés |
| Bonus de régularité | 10 000 FCFA/mois | Aucun tour manqué ni anomalie sur le mois |

Les pénalités sont stockées en montant négatif : le net reste une simple somme.

## API

Base : `/api` — réponses JSON. Authentification : `Authorization: Bearer <token>`.

### Public

| Méthode | Route | Rôle |
| --- | --- | --- |
| POST | `/api/otp/demander` | Envoie un code à 6 chiffres par email (étudiant) |
| POST | `/api/otp/verifier` | Échange le code contre un token, crée le compte si besoin |
| POST | `/api/connexion` | Connexion par téléphone + mot de passe (chauffeur, back-office) |
| GET | `/api/lignes` | Catalogue des lignes et points de ramassage |
| GET | `/api/tarifs` | Grille tarifaire |
| POST | `/api/webhooks/kpay` | Notifications KPay (signature HMAC, pas de token) |

### Commun (authentifié)

| Méthode | Route |
| --- | --- |
| GET | `/api/profil` |
| PUT | `/api/profil` | Complétion du profil étudiant (identité, matricule, arrêt) |
| POST | `/api/deconnexion` |
| GET | `/api/notifications`, `/api/notifications/non-lues` |
| POST | `/api/notifications/{id}/lire`, `/api/notifications/tout-lire` |

### Connexion étudiante par code (§3.1)

L'étudiant n'a pas de mot de passe : il saisit son adresse, reçoit un code à
6 chiffres par email, et l'échange contre un token.

```
POST /api/otp/demander   {"email": "etudiant@insam.edu"}
  → {"canal": "email", "expire_a": "...", "renvoi_possible_dans": 45}

POST /api/otp/verifier   {"email": "...", "code": "123456"}
  → {"token": "...", "profil_complet": false, "utilisateur": {...}}
```

`profil_complet: false` signale à l'application qu'il faut passer par l'écran
de complétion (`PUT /api/profil`) avant d'entrer. Le matricule y est
facultatif : l'étudiant qui ne le retrouve pas le renseignera plus tard (US-10).

Une adresse déjà rattachée à un chauffeur ou au back-office ne reçoit pas de
code : la réponse porte `"canal": "mot_de_passe"` et l'application bascule sur
`/api/connexion`.

Garde-fous : code valable **10 minutes**, **5 essais** maximum, **45 s** entre
deux demandes, et limite de débit par IP. Le code n'est jamais stocké en clair.

#### Boîte mail de développement

`server.sh` démarre **Mailpit** s'il est installé (`brew install mailpit`) :
les codes arrivent sur <http://localhost:8025> au lieu d'être réellement
envoyés. En production, renseigner un vrai SMTP dans `MAIL_*`.

### Espace étudiant (`role:etudiant`)

| Méthode | Route | Objet |
| --- | --- | --- |
| GET | `/api/etudiant/mon-bus` | Position du bus + estimation d'arrivée + canal temps réel |
| GET | `/api/etudiant/mes-trajets` | Historique des embarquements |
| GET | `/api/etudiant/abonnements` | Liste des abonnements |
| POST | `/api/etudiant/abonnements` | Souscription (`tarif_id`) |
| GET | `/api/etudiant/abonnements/actif` | Abonnement utilisable aujourd'hui |
| POST | `/api/etudiant/abonnements/{id}/payer` | Paiement Mobile Money (push USSD) |
| GET | `/api/etudiant/abonnements/{id}/statut-paiement` | Statut du paiement |
| POST | `/api/etudiant/abonnements/{id}/paiement` | Confirmation manuelle (guichet) |

### Espace chauffeur (`role:chauffeur`)

| Méthode | Route | Étape |
| --- | --- | --- |
| GET | `/api/chauffeur/service-du-jour` | Affectation du jour + tour en cours |
| POST | `/api/chauffeur/tournees/demarrer` | 1 — Démarrage service |
| POST | `/api/chauffeur/tournees/{id}/arrivee-point` | 2 — Arrivé au point |
| POST | `/api/chauffeur/tournees/{id}/effectif` | 3 — Saisie effectif |
| POST | `/api/chauffeur/tournees/{id}/depart` | 4 — Départ vers campus |
| POST | `/api/chauffeur/tournees/{id}/terminer` | 5 — Arrivée campus |
| POST | `/api/chauffeur/tournees/{id}/position` | Remontée GPS périodique |
| POST | `/api/chauffeur/pannes` | Déclaration de panne |
| GET | `/api/chauffeur/missions` | Missions de secours affectées |
| POST | `/api/chauffeur/missions/{id}/accepter\|demarrer\|terminer` | Cycle de la mission |
| GET | `/api/chauffeur/cagnotte` | Récapitulatif des primes du mois |
| GET | `/api/chauffeur/primes` | Historique détaillé |

Toute étape de pointage attend `latitude` et `longitude` ; `/effectif` attend en plus `effectif`.

**Erreurs de pointage** — HTTP 422 avec un champ `raison` exploitable par l'app :
`hors_zone`, `sequence_rompue`, `etape_deja_pointee`, `effectif_hors_capacite`,
`effectif_manquant`, `tours_epuises`, `tour_deja_en_cours`, `tour_termine`.

Exemple :

```json
{
  "message": "Vous êtes à 1.2 km de l’arrêt « Kango ». Rapprochez-vous pour valider cette étape.",
  "raison": "hors_zone",
  "contexte": { "distance_metres": 1204, "rayon_metres": 150, "arret": "Kango" }
}
```

## Temps réel (Reverb)

| Canal | Événement | Contenu |
| --- | --- | --- |
| `bus.{id}` | `position.maj` | Position GPS du bus (suivi étudiant) |
| `ligne.{id}` | `tournee.maj` | Changement d'état d'un tour |
| `tournee.{id}` | `tournee.maj` | Idem, ciblé sur un tour |
| `supervision.flotte` | `position.maj`, `tournee.maj` | Carte du back-office |
| `supervision.incidents` | `panne.declaree` | Alerte de panne |
| `utilisateur.{id}` *(privé)* | `notification` | Notification personnelle |

Le canal à écouter est renvoyé par `/api/etudiant/mon-bus` (champ `canal_temps_reel`).

## Paiements KPay

**Les clés ne sont pas dans le `.env`** : elles se saisissent dans
**Paramètres → Configuration KPay** (réservé aux administrateurs) et sont
stockées **chiffrées** en base. Elles peuvent donc être changées sans redéploiement.

- L'environnement découle du préfixe de la **clé publique** : `kpay_test_` (sandbox) ou `kpay_live_` (production).
- La **clé secrète** est une chaîne de 64 caractères hexadécimaux, sans préfixe ni marqueur d'environnement.
- Le bouton **Tester la connexion** valide les clés saisies.
- URL de webhook à déclarer côté KPay : `https://<votre-domaine>/api/webhooks/kpay`.

| Flux | Usage | Endpoint KPay |
| --- | --- | --- |
| **Deposit** | Encaissement des abonnements étudiants | `POST /api/v1/payments/init` |
| **Payout** | Versement des primes chauffeurs | `POST /api/v1/payments/withdraw` |

Le webhook est la source d'autorité du statut final : sa signature HMAC-SHA256 est
vérifiée sur le corps **brut** en comparaison à temps constant, et les rejeux sont
sans effet (idempotence par `externalId`). Un encaissement réussi active
l'abonnement ; un versement réussi marque la clôture de paie comme payée.

## Back-office (`/admin`)

| Groupe | Contenu |
| --- | --- |
| **Exploitation** | Affectations, Tours (+ régularisation d'anomalie), Pannes (+ affectation de secours), Missions de secours |
| **Flotte** | Bus, Chauffeurs |
| **Réseau** | Lignes (+ arrêts et zones), Étudiants |
| **Finances** | Primes, Clôtures de paie (+ versement KPay), Transactions KPay, Abonnements |
| **Paramètres** | Configuration KPay, Tarifs, Barèmes de primes, Utilisateurs |

Le tableau de bord réunit les indicateurs du jour, la table de régulation de flotte
(effectif inscrit vs places offertes par ligne) et la carte de supervision temps réel.

Cloisonnement : le **gestionnaire** accède à l'exploitation et aux finances ;
la configuration KPay et la gestion des comptes restent réservées à l'**administrateur**.

### Apparence

Le logo (`public/logo.png`) sert de marque sur l'écran de connexion, dans la barre
latérale et de favicon.

`public/css/insam-admin.css` porte les ajustements visuels : la barre latérale est
teintée et bordée pour se détacher du contenu, ses groupes sont séparés par un filet
et l'item actif est souligné d'un liseré bleu. La même feuille adapte l'interface aux
petits écrans — indicateurs sur deux colonnes en tablette et une seule en téléphone,
carte de hauteur réduite, tables à défilement horizontal, cibles tactiles d'au moins
40 px.

`public/js/insam-carte.js` porte la logique Leaflet de la carte. Ces trois fichiers
sont déclarés comme assets du panel dans `AdminPanelProvider` : un widget chargé en
différé ne verrait pas ses `@push('scripts')` atteindre la page. Après modification
de l'un d'eux, incrémentez `VERSION_ASSETS` dans ce même fichier pour invalider le
cache des navigateurs.

## Tâches planifiées

```bash
php artisan insam:cloture-journaliere   # primes d'assiduité + expiration des abonnements (22h)
php artisan insam:bonus-mensuel         # bonus de régularité (le 1er du mois)
php artisan schedule:work               # en développement
```

## Tests

```bash
createdb insam_bus_test
psql -d insam_bus_test -c "CREATE EXTENSION IF NOT EXISTS postgis;"
php artisan test
```

58 tests couvrent le cycle de pointage et ses règles anti-fraude, le calcul des
primes, le module secours, l'intégration KPay et le rendu du back-office.
