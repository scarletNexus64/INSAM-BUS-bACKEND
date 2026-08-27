#!/usr/bin/env bash
#
# INSAM BUS — lancement de l'environnement de développement complet.
#
#   ./server.sh              démarre tous les services et suit les logs
#   ./server.sh --fresh      remet la base à zéro (migrate:fresh --seed) avant de démarrer
#   ./server.sh --no-cache   saute la mise en cache config/routes (rechargement à chaud)
#
# Ctrl+C arrête proprement l'ensemble des processus.

set -uo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")" || exit 1

# --- Paramètres ---------------------------------------------------------------

HOTE="${INSAM_HOST:-0.0.0.0}"
PORT="${INSAM_PORT:-8001}"
FILES_ATTENTE="${INSAM_QUEUES:-default}"

DOSSIER_LOGS="storage/logs/dev"
FICHIER_LARAVEL="storage/logs/laravel.log"

FRESH=0
CACHE=1

for argument in "$@"; do
    case "$argument" in
        --fresh)    FRESH=1 ;;
        --no-cache) CACHE=0 ;;
        -h|--help)
            sed -n '3,10p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'
            exit 0
            ;;
        *)
            echo "Option inconnue : $argument (voir --help)" >&2
            exit 1
            ;;
    esac
done

# --- Couleurs (désactivées si la sortie n'est pas un terminal) ----------------

if [[ -t 1 ]]; then
    ROUGE=$'\033[31m'; VERT=$'\033[32m'; JAUNE=$'\033[33m'
    BLEU=$'\033[34m'; MAGENTA=$'\033[35m'; CYAN=$'\033[36m'
    GRIS=$'\033[90m'; GRAS=$'\033[1m'; NEUTRE=$'\033[0m'
else
    ROUGE=''; VERT=''; JAUNE=''; BLEU=''; MAGENTA=''; CYAN=''
    GRIS=''; GRAS=''; NEUTRE=''
fi

info()    { printf '%s▸%s %s\n' "$CYAN" "$NEUTRE" "$1"; }
succes()  { printf '%s✓%s %s\n' "$VERT" "$NEUTRE" "$1"; }
alerte()  { printf '%s!%s %s\n' "$JAUNE" "$NEUTRE" "$1"; }
erreur()  { printf '%s✗%s %s\n' "$ROUGE" "$NEUTRE" "$1" >&2; }

# --- Arrêt propre -------------------------------------------------------------

PIDS=()
NOMS_PIDS=()
ARRET_EN_COURS=0
VEILLE=""

arreter() {
    # Ctrl+C pendant l'arrêt ne doit pas relancer la procédure.
    [[ $ARRET_EN_COURS -eq 1 ]] && return
    ARRET_EN_COURS=1

    printf '\n'
    info "Arrêt des services…"

    # Le sleep de la boucle de veille survivrait sinon quelques secondes.
    [[ -n "$VEILLE" ]] && kill -TERM "$VEILLE" 2>/dev/null

    # On termine chaque enfant direct ET sa descendance : `php artisan serve`
    # délègue le travail à un serveur PHP intégré qui survivrait à un simple kill
    # sur son parent, et garderait le port occupé.
    #
    # Les services sont listés qu'ils soient encore vivants ou non : un vrai Ctrl+C
    # frappe tout le groupe de processus, donc certains sont déjà tombés en
    # arrivant ici — les taire donnerait un récapitulatif trompeur.
    for indice in "${!PIDS[@]}"; do
        local pid="${PIDS[$indice]}"
        local nom="${NOMS_PIDS[$indice]}"

        for enfant in $(pgrep -P "$pid" 2>/dev/null); do
            kill -TERM "$enfant" 2>/dev/null
        done
        kill -TERM "$pid" 2>/dev/null

        [[ "$nom" == *"(logs)"* ]] && continue
        printf '  %s·%s %s\n' "$GRIS" "$NEUTRE" "$nom"
    done

    # Laisse 3 secondes aux processus pour se fermer d'eux-mêmes.
    local attente=0
    while [[ $attente -lt 30 ]]; do
        local restants=0
        for pid in "${PIDS[@]}"; do
            kill -0 "$pid" 2>/dev/null && restants=1
        done
        [[ $restants -eq 0 ]] && break
        sleep 0.1
        attente=$((attente + 1))
    done

    # Ce qui résiste est terminé sans ménagement.
    for pid in "${PIDS[@]}"; do
        kill -0 "$pid" 2>/dev/null && kill -KILL "$pid" 2>/dev/null
    done

    # Filet de sécurité : tout serveur PHP encore accroché à notre port.
    # Le serveur intégré s'annonce sous la forme « php -S 0.0.0.0:8001 ».
    local occupant
    occupant="$(lsof -nP -iTCP:"${PORT}" -sTCP:LISTEN -t 2>/dev/null)"
    if [[ -n "$occupant" ]]; then
        kill -KILL $occupant 2>/dev/null
    fi

    succes "Tous les services sont arrêtés."
    exit 0
}

# Le trap note l'intention d'arrêt AVANT de lancer la procédure : un Ctrl+C
# frappe tout le groupe de processus, et la boucle de veille verrait sinon les
# services tomber « tout seuls » et annoncerait une panne au lieu d'un arrêt.
demande_arret() {
    ARRET_DEMANDE=1
    arreter
}

ARRET_DEMANDE=0
trap demande_arret INT TERM

# --- Vérifications préalables -------------------------------------------------

printf '\n%s%sINSAM BUS%s — environnement de développement\n\n' "$GRAS" "$BLEU" "$NEUTRE"

command -v php >/dev/null 2>&1 || { erreur "PHP est introuvable."; exit 1; }
[[ -f artisan ]] || { erreur "artisan introuvable : lancez le script depuis la racine du projet."; exit 1; }

if [[ ! -f .env ]]; then
    erreur "Fichier .env manquant. Copiez .env.example puis lancez php artisan key:generate."
    exit 1
fi

[[ -d vendor ]] || { erreur "Dossier vendor absent. Lancez composer install."; exit 1; }

# Leaflet est une copie de node_modules, donc absent du dépôt : on le republie
# au besoin pour qu'un clone frais affiche la carte de supervision.
if [[ ! -f public/vendor/leaflet/leaflet.js ]]; then
    if [[ -f node_modules/leaflet/dist/leaflet.js ]]; then
        mkdir -p public/vendor/leaflet/images
        cp node_modules/leaflet/dist/leaflet.js public/vendor/leaflet/
        cp node_modules/leaflet/dist/leaflet.css public/vendor/leaflet/
        cp node_modules/leaflet/dist/images/* public/vendor/leaflet/images/
        succes "Assets Leaflet publiés"
    else
        alerte "Leaflet est absent : lancez npm install (la carte restera vide)"
    fi
fi

PORT_REVERB="$(grep -E '^REVERB_PORT=' .env | cut -d= -f2 | tr -d '[:space:]')"
PORT_REVERB="${PORT_REVERB:-8080}"

# Les deux ports doivent être libres : un port occupé fait échouer le service
# concerné quelques secondes après le démarrage, ce qui est bien plus déroutant
# qu'un refus immédiat.
verifier_port() {
    local port="$1" service="$2" astuce="$3"

    if lsof -nP -iTCP:"$port" -sTCP:LISTEN >/dev/null 2>&1; then
        erreur "Le port ${port} (${service}) est déjà utilisé."
        lsof -nP -iTCP:"$port" -sTCP:LISTEN | tail -n +2 | awk '{printf "    %s (PID %s)\n", $1, $2}'
        printf '    %s%s%s\n\n' "$GRIS" "$astuce" "$NEUTRE"
        exit 1
    fi
}

verifier_port "$PORT" "HTTP" "Libérez-le, ou relancez avec INSAM_PORT=8002 ./server.sh"
verifier_port "$PORT_REVERB" "Reverb" "Ajustez REVERB_PORT dans le .env, ou libérez le port."

# La connexion à la base conditionne tout le reste.
if ! php artisan db:show --json >/dev/null 2>&1; then
    erreur "Connexion à la base impossible. Vérifiez PostgreSQL et les réglages DB_* du .env."
    exit 1
fi
succes "Base de données accessible"

# --- Préparation --------------------------------------------------------------

mkdir -p "$DOSSIER_LOGS"
: > "$FICHIER_LARAVEL"

if [[ $FRESH -eq 1 ]]; then
    alerte "Réinitialisation complète de la base (--fresh)"
    # Les jetons de session vivent en base : les applications deja
    # connectees devront se reconnecter apres cette operation.
    alerte "Les sessions mobiles ouvertes seront invalidées"
    if ! php artisan migrate:fresh --seed --no-interaction; then
        erreur "La réinitialisation a échoué."
        exit 1
    fi

    # Le service du jour ne fait pas partie du socle : il occuperait un bus
    # à la date du jour et ferait échouer les tests, qui créent le leur.
    # Sans lui, l'espace chauffeur n'a pourtant rien à pointer.
    php artisan db:seed --class=AffectationSeeder --no-interaction >/dev/null 2>&1 \
        && succes "Affectations du jour posées" \
        || alerte "Affectations du jour non posées (voir AffectationSeeder)"

    succes "Base réinitialisée et peuplée"
else
    # Une migration en attente provoquerait des erreurs difficiles à diagnostiquer.
    if php artisan migrate:status 2>/dev/null | grep -q 'Pending'; then
        alerte "Des migrations sont en attente — application automatique"
        php artisan migrate --no-interaction --force >/dev/null 2>&1 \
            && succes "Migrations appliquées" \
            || erreur "Échec des migrations (poursuite du démarrage)"
    fi
fi

info "Nettoyage des caches"
php artisan cache:clear  >/dev/null 2>&1
php artisan view:clear   >/dev/null 2>&1
php artisan route:clear  >/dev/null 2>&1
php artisan config:clear >/dev/null 2>&1

if [[ $CACHE -eq 1 ]]; then
    php artisan config:cache >/dev/null 2>&1
    php artisan route:cache  >/dev/null 2>&1
    succes "Configuration et routes mises en cache"
else
    alerte "Caches désactivés (--no-cache) : les modifications sont prises à chaud"
fi

# --- Démarrage des services ---------------------------------------------------

# Préfixe chaque ligne de log avec le nom coloré du service qui l'émet.
suivre() {
    local nom="$1" couleur="$2" fichier="$3"
    tail -n 0 -F "$fichier" 2>/dev/null | while IFS= read -r ligne; do
        printf '%s%-9s%s │ %s\n' "$couleur" "$nom" "$NEUTRE" "$ligne"
    done
}

demarrer() {
    local nom="$1" couleur="$2" fichier="$3"
    shift 3

    : > "$fichier"
    "$@" > "$fichier" 2>&1 &
    local pid=$!

    PIDS+=("$pid")
    NOMS_PIDS+=("$nom")

    suivre "$nom" "$couleur" "$fichier" &
    PIDS+=("$!")
    NOMS_PIDS+=("$nom (logs)")

    printf '  %s%-9s%s démarré %s(PID %s)%s\n' "$couleur" "$nom" "$NEUTRE" "$GRIS" "$pid" "$NEUTRE"
}

printf '\n'
info "Démarrage des services"

demarrer "http"     "$VERT"    "$DOSSIER_LOGS/http.log" \
    php artisan serve --host="$HOTE" --port="$PORT"

demarrer "reverb"   "$MAGENTA" "$DOSSIER_LOGS/reverb.log" \
    php artisan reverb:start

demarrer "queue"    "$BLEU"    "$DOSSIER_LOGS/queue.log" \
    php artisan queue:work --queue="$FILES_ATTENTE" --tries=3 --timeout=90

demarrer "schedule" "$JAUNE"   "$DOSSIER_LOGS/schedule.log" \
    php artisan schedule:work

# Boite mail de developpement : les codes de connexion y arrivent au lieu
# d'etre reellement envoyes. Absente en production, ou un vrai SMTP prend
# le relais via MAIL_MAILER.
if command -v mailpit > /dev/null 2>&1; then
    demarrer "mailpit"  "$CYAN"    "$DOSSIER_LOGS/mailpit.log" \
        mailpit --smtp "127.0.0.1:1025" --listen "127.0.0.1:8025"
fi

# Le log applicatif n'appartient à aucun service : il est suivi à part.
suivre "laravel" "$CYAN" "$FICHIER_LARAVEL" &
PIDS+=("$!")
NOMS_PIDS+=("laravel (logs)")

# --- Récapitulatif ------------------------------------------------------------

if [[ "$HOTE" == "0.0.0.0" ]]; then
    AFFICHAGE_HOTE="localhost"
    IP_LOCALE="$(ipconfig getifaddr en0 2>/dev/null || ipconfig getifaddr en1 2>/dev/null || true)"
else
    AFFICHAGE_HOTE="$HOTE"
    IP_LOCALE=""
fi

sleep 2

printf '\n%s%s─────────────────────────────────────────────%s\n' "$GRAS" "$GRIS" "$NEUTRE"
printf '  %sBack-office%s   http://%s:%s/admin\n'  "$GRAS" "$NEUTRE" "$AFFICHAGE_HOTE" "$PORT"
printf '  %sAPI%s           http://%s:%s/api\n'    "$GRAS" "$NEUTRE" "$AFFICHAGE_HOTE" "$PORT"
printf '  %sWebSocket%s     ws://%s:%s\n'          "$GRAS" "$NEUTRE" "$AFFICHAGE_HOTE" "$PORT_REVERB"
if command -v mailpit > /dev/null 2>&1; then
    printf '  %sMailpit%s       http://%s:8025\n'  "$GRAS" "$NEUTRE" "$AFFICHAGE_HOTE"
fi

# Utile pour tester l'app Flutter depuis un téléphone du même réseau.
if [[ -n "$IP_LOCALE" ]]; then
    printf '  %sRéseau local%s  http://%s:%s %s(appareils mobiles)%s\n' \
        "$GRAS" "$NEUTRE" "$IP_LOCALE" "$PORT" "$GRIS" "$NEUTRE"
fi

printf '\n  %sConnexion%s     admin@insam.bf / password\n' "$GRAS" "$NEUTRE"
printf '  %sLogs%s          %s/\n' "$GRAS" "$NEUTRE" "$DOSSIER_LOGS"
printf '%s%s─────────────────────────────────────────────%s\n' "$GRAS" "$GRIS" "$NEUTRE"
printf '  %sCtrl+C pour tout arrêter%s\n\n' "$GRIS" "$NEUTRE"

# --- Surveillance -------------------------------------------------------------

# Si un service principal meurt, on arrête l'ensemble plutôt que de laisser
# tourner un environnement incomplet et trompeur.
#
# macOS n'embarque que bash 3.2, dépourvu de `wait -n`. On veille donc avec un
# `sleep` lancé en arrière-plan puis attendu : bash ne traite un signal qu'entre
# deux commandes, mais il interrompt `wait` immédiatement — là où un `sleep` au
# premier plan retarderait l'arrêt de toute sa durée.
while true; do
    sleep 2 &
    VEILLE=$!
    wait "$VEILLE" 2>/dev/null

    # Un Ctrl+C est déjà pris en charge par le trap : rien à diagnostiquer ici.
    [[ $ARRET_DEMANDE -eq 1 || $ARRET_EN_COURS -eq 1 ]] && break

    # On ne surveille que les services : les indices pairs de PIDS.
    # (chaque demarrer() empile le service, puis son suiveur de logs)
    for indice in 0 2 4 6; do
        pid="${PIDS[$indice]:-}"
        [[ -z "$pid" ]] && continue

        if ! kill -0 "$pid" 2>/dev/null; then
            # Un Ctrl+C frappe tout le groupe : le service peut être tombé de ce
            # fait, avant même que le trap n'ait posé son drapeau. On distingue
            # les deux cas en regardant si les AUTRES services sont morts eux
            # aussi — une panne isolée n'en emporte qu'un.
            vivants=0
            for autre in 0 2 4 6; do
                autre_pid="${PIDS[$autre]:-}"
                [[ -z "$autre_pid" ]] && continue
                kill -0 "$autre_pid" 2>/dev/null && vivants=$((vivants + 1))
            done

            # Plus rien ne tourne : c'est un arrêt groupé, pas une panne.
            [[ $vivants -eq 0 ]] && break 2

            printf '\n'
            erreur "Le service « ${NOMS_PIDS[$indice]} » s'est arrêté — voir $DOSSIER_LOGS/"
            arreter
        fi
    done
done

# Sortie de boucle sur un arrêt groupé : on repasse par la procédure de ménage
# pour ne laisser derrière ni suiveur de logs, ni port occupé.
arreter
