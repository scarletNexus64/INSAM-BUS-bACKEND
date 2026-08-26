# Ce qui reste à faire, et qui dépend du chauffeur

Audit du périmètre étudiant (CDC §3.1) réalisé le 27/08/2026. L'espace
étudiant est complet, à l'exception des points ci-dessous : **aucun ne se
règle dans l'application étudiante**. Ils attendent tous une action côté
chauffeur, une tâche planifiée ou un réglage d'exploitation.

---

## 1. US-04 — Alerte de retard ou de changement de véhicule

**État : la mécanique existe, le déclencheur manque.**

Le CDC §3.1 exige que l'étudiant soit « prévenu d'un retard / changement de
véhicule ». Tout est prêt sauf l'appel :

| Élément | État |
| --- | --- |
| `NotificationService::notifierRetardOuChangement()` | ✅ écrit, filtre déjà sur les porteurs de pass valide |
| Types `retard` et `changement_vehicule` | ✅ gérés par l'app (icône, libellé, couleur) |
| Appel de la méthode | ❌ **aucun code ne l'invoque** |

**Ce qu'il faut décider (côté chauffeur) :** qui déclenche l'alerte, et quand.

- *Piste A — déclaratif :* un bouton « Signaler un retard » dans l'app
  chauffeur, avec un motif court. Simple, mais repose sur sa bonne volonté.
- *Piste B — automatique :* comparer l'heure réelle de l'étape à l'heure
  prévue (`etapes_parcours.minutes_depuis_depart` existe déjà) et alerter
  au-delà d'un seuil. Aucune action du chauffeur, mais il faut définir le
  seuil et éviter le harcèlement de notifications.
- *Piste C — back-office :* le régulateur déclenche depuis Filament lors
  d'un changement de bus.

Un changement de véhicule, lui, découle d'une mission de secours ou d'une
réaffectation : le déclencheur naturel est le moment où l'affectation change
de `bus_id`.

---

## 2. L'étudiant n'est pas prévenu quand son bus tombe en panne

**État : seuls les gestionnaires sont alertés.**

`SecoursService::declarerPanne()` appelle `alerterGestionnairesPanne()`, qui
ne vise que les rôles `Gestionnaire` et `Admin`. Les étudiants qui attendent
à l'arrêt ne reçoivent rien — alors qu'ils sont les premiers concernés, et
que l'application sait déjà afficher ce type d'alerte (icône `breakdown`).

**Dépend du chauffeur :** c'est lui qui déclare la panne. Il suffit
d'ajouter aux destinataires les étudiants desservis par la tournée en cours
(`etudiantsDesservis()` existe et filtre déjà sur les pass valides).

**À décider :** faut-il attendre qu'un bus de secours soit affecté avant de
prévenir (message rassurant : « un autre bus arrive »), ou alerter
immédiatement ?

---

## 3. Aucun rappel avant l'expiration d'un pass

**État : le pass expire en silence.**

La commande `EvaluerPrimesJournalieres` expire les abonnements échus, mais
personne n'est prévenu **avant**. Le modèle `StudentPass` porte pourtant un
`isExpiringSoon` (≤ 2 jours) qui n'est utilisé nulle part.

**Ne dépend pas du chauffeur** mais d'une **tâche planifiée** : ajouter un
envoi dans la commande quotidienne, ou en créer une dédiée.

Un pass qui expire sans prévenir, c'est un renouvellement perdu.

---

## 4. Exploitation : la file d'attente doit tourner

**Ce n'est pas un manque de code, mais un prérequis de déploiement.**

Tous les événements (`PositionBusMiseAJour`, `TourneeMiseAJour`,
`AlerteDiffusee`, `PanneDeclaree`) implémentent `ShouldBroadcast` et
`QUEUE_CONNECTION=database`. **La diffusion passe donc par la file
d'attente.**

Sans worker actif, rien ne part : ni le temps réel, ni les push FCM
(`EnvoyerPush` est aussi un job).

```sh
php artisan queue:work        # indispensable en plus du serveur web
php artisan reverb:start      # serveur websocket, port 8080
```

*Vérifié le 27/08/2026 : un événement diffusé sans worker reste en file et
n'atteint jamais le client. Avec `queue:work`, il arrive bien
(`position.maj` reçu sur `bus.1`).*

Si l'on veut que la position parte sans worker, il suffit de faire
implémenter `ShouldBroadcastNow` à `PositionBusMiseAJour` — au prix d'une
diffusion synchrone dans la requête du chauffeur.

---

## Ce qui a été traité et ne dépend plus de rien

| Point | État |
| --- | --- |
| Changement du point de ramassage après inscription | ✅ `PUT /api/etudiant/point-ramassage` + feuille de sélection dans le profil |
| Temps réel (`canal_temps_reel` inutilisé) | ✅ `RealtimeService` branché : la position arrive en direct, le sondage s'espace à 45 s quand la liaison tient et revient à 15 s si elle tombe |

Le temps réel est **facultatif par construction** : si Reverb est
injoignable, le service échoue en silence et le sondage reste seul en
place — l'écran n'est jamais vide.

---

## Rappel : ce qui est complet côté étudiant

Inscription et matricule · point de ramassage · suivi du bus sur carte
(US-01) · ETA à l'arrêt (US-02) · ticket unitaire et pass semaine · cumul et
recharge · paiement Mobile Money KPay avec réconciliation · QR par pass ·
consommation au scan · alerte de départ du bus (US-03) · historique des
trajets · boîte de notifications · push FCM.
