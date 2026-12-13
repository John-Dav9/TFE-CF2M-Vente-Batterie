#!/usr/bin/env bash
# Fonctions communes des scripts de déploiement (à sourcer, jamais à exécuter).
# Aucune valeur réelle : tout vient du fichier d'environnement du serveur.
#
# Variables surchargeables (environnement du shell) :
#   APP_ENV_FILE         fichier d'environnement (défaut : app.env à côté du dépôt cloné, c'est-à-dire
#                        <dossier parent du dépôt>/app.env)
#   DRUMORA_BACKUP_DIR   sauvegardes de base (défaut : <dossier du fichier d'environnement>/backups)
#   IMAGE_TAG            SHA à utiliser (défaut : contenu de deploy/.current)
# Lu dans le fichier d'environnement : IMAGE_SOURCE (local, défaut, ou ghcr).

DEPLOY_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
APP_ENV_FILE="${APP_ENV_FILE:-$(dirname "$DEPLOY_DIR")/app.env}"
# shellcheck disable=SC2034  # utilisé par backup-db.sh et deploy.sh (scripts qui sourcent ce fichier)
BACKUP_DIR="${DRUMORA_BACKUP_DIR:-$(dirname "$APP_ENV_FILE")/backups}"
STATE_CURRENT="$DEPLOY_DIR/deploy/.current"
# shellcheck disable=SC2034
STATE_PREVIOUS="$DEPLOY_DIR/deploy/.previous"
LOCK_FILE="${DRUMORA_LOCK_FILE:-$DEPLOY_DIR/deploy/.lock}"
export APP_ENV_FILE

log() { printf '%s [%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$(basename "$0")" "$*"; }
die() { log "ERREUR : $*" >&2; exit 1; }

# Lit une variable du fichier d'environnement sans l'exécuter (retire les apostrophes ou guillemets).
env_get() {
  local key="$1" line
  line="$(grep -E "^${key}=" "$APP_ENV_FILE" | tail -n1)" || true
  line="${line#"${key}="}"
  line="${line#\'}"; line="${line%\'}"
  line="${line#\"}"; line="${line%\"}"
  printf '%s' "$line"
}

require_env_file() {
  [ -r "$APP_ENV_FILE" ] || die "fichier d'environnement illisible : $APP_ENV_FILE"
}

# docker compose de production (fichier d'environnement et SHA toujours fixés ici)
dc() {
  docker compose -f "$DEPLOY_DIR/compose.prod.yaml" --env-file "$APP_ENV_FILE" "$@"
}

# Origine des images : « local » (construction sur le VPS, défaut) ou « ghcr »
image_source() {
  local src
  src="$(env_get IMAGE_SOURCE)"
  case "${src:-local}" in
    local|ghcr) printf '%s' "${src:-local}" ;;
    *) die "IMAGE_SOURCE invalide ($src) : local ou ghcr" ;;
  esac
}

# Dépôt d'images : IMAGE_REPOSITORY (ghcr) ou « drumora » (construction locale)
image_repo() {
  local repo
  repo="$(env_get IMAGE_REPOSITORY)"
  printf '%s' "${repo:-drumora}"
}

# SHA courant : IMAGE_TAG de l'environnement, sinon l'état écrit par le dernier déploiement réussi
resolve_image_tag() {
  if [ -z "${IMAGE_TAG:-}" ] && [ -r "$STATE_CURRENT" ]; then
    IMAGE_TAG="$(tr -d '[:space:]' < "$STATE_CURRENT")"
  fi
  [ -n "${IMAGE_TAG:-}" ] || die "aucun SHA : aucun déploiement réussi (deploy/.current absent)"
  [[ "$IMAGE_TAG" =~ ^[0-9a-f]{40}$ ]] || die "SHA invalide dans deploy/.current ou IMAGE_TAG"
  export IMAGE_TAG
}

# Verrou exclusif partagé entre déploiement et remise à zéro (jamais deux à la fois)
acquire_lock() {
  exec 9>"$LOCK_FILE"
  flock -n 9 || die "une autre opération (déploiement ou remise à zéro) est en cours"
}

maintenance_on() {
  dc exec -T nginx sh -c 'mkdir -p /maintenance && touch /maintenance/on' >/dev/null 2>&1 \
    && log "page de maintenance activée" || log "avertissement : maintenance non activée (nginx arrêté ?)"
}
maintenance_off() {
  dc exec -T nginx rm -f /maintenance/on >/dev/null 2>&1 \
    && log "page de maintenance retirée" || true
}

# Attend qu'un service Compose soit « healthy » (secondes)
wait_healthy() {
  local service="$1" timeout="${2:-120}" waited=0 cid status
  while [ "$waited" -lt "$timeout" ]; do
    cid="$(dc ps -q "$service" 2>/dev/null | head -n1)"
    if [ -n "$cid" ]; then
      status="$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$cid" 2>/dev/null || true)"
      [ "$status" = "healthy" ] && return 0
    fi
    sleep 3; waited=$((waited + 3))
  done
  return 1
}
