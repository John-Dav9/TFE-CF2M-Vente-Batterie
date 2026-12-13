#!/usr/bin/env bash
# Déploiement d'un SHA sur le serveur de préproduction (ADR 0005, décision 11).
#
#   deploy.sh deploy   <sha>   déploie le SHA (images construites sur le VPS ou tirées de GHCR :
#                              IMAGE_SOURCE=local|ghcr dans le fichier d'environnement)
#   deploy.sh rollback <sha>   même chose pour un SHA antérieur (sans nouvelle sauvegarde de rappel)
#
# Appelé par deploy-gate.sh (clé SSH de la CI) ou à la main en SSH (repli si GitHub est indisponible).
# Étapes : verrou, fetch + checkout du SHA (compose, scripts), images (build local ou pull GHCR),
# sauvegarde de la base, maintenance, migrations, bascule, contrôle de santé, retour automatique
# au SHA précédent si la bascule échoue. Aucun secret n'est affiché.
set -euo pipefail
# shellcheck source=deploy/common.sh
. "$(dirname "${BASH_SOURCE[0]}")/common.sh"

MAINTENANCE_SET=0

# Contrôle de santé : l'application répond (interne, port local publié par nginx) puis, sauf
# DEPLOY_PUBLIC_CHECK=0, depuis Internet (nginx de l'hôte, TLS). Retourne 0 si tout répond.
health_check() {
  local domain public_check port attempts=0 max=24
  domain="$(env_get APP_DOMAIN)"
  port="$(env_get APP_HOST_PORT)"; port="${port:-4005}"
  public_check="$(env_get DEPLOY_PUBLIC_CHECK)"
  [ -n "$domain" ] || die "APP_DOMAIN absent de $APP_ENV_FILE"

  while [ "$attempts" -lt "$max" ]; do
    # Interne : port local publié, en-tête Host du domaine (trusted_hosts), sans passer par l'hôte nginx
    if curl -fsS --max-time 10 -o /dev/null -H "Host: ${domain}" "http://127.0.0.1:${port}/connexion" 2>/dev/null \
      && curl -fsS --max-time 10 -o /dev/null -H "Host: ${domain}" "http://127.0.0.1:${port}/" 2>/dev/null; then
      if [ "$public_check" = "0" ]; then
        log "santé : application OK (contrôle public désactivé)"
        return 0
      fi
      if curl -fsS --max-time 10 -o /dev/null "https://${domain}/" \
        && curl -fsS --max-time 10 -o /dev/null "https://${domain}/connexion"; then
        log "santé : application OK, publique OK (https://${domain})"
        return 0
      fi
    fi
    attempts=$((attempts + 1))
    sleep 5
  done
  return 1
}

# Met à jour le dépôt local sur le SHA : compose.prod.yaml et scripts viennent de ce commit.
checkout_sha() {
  local sha="$1"
  git -C "$DEPLOY_DIR" fetch --prune --quiet origin
  git -C "$DEPLOY_DIR" cat-file -e "${sha}^{commit}" 2>/dev/null || die "SHA inconnu du dépôt : $sha"
  # Seuls les commits de main sont déployables (jamais une branche de pull request)
  git -C "$DEPLOY_DIR" merge-base --is-ancestor "$sha" origin/main || die "le SHA n'appartient pas à origin/main"
  git -C "$DEPLOY_DIR" checkout --detach --quiet "$sha"
}

# Bascule sur le SHA : démarrage des services, contrôle de santé.
switch_to() {
  local sha="$1"
  export IMAGE_TAG="$sha"
  dc up -d --remove-orphans || return 1
  maintenance_off
  MAINTENANCE_SET=0
  health_check
}

prune_images() {
  local repo
  repo="$(image_repo)"
  # Conserver les 3 dernières étiquettes de chaque image ; supprimer le reste si non utilisé
  local name
  for name in php nginx seeder; do
    docker image ls "${repo}/${name}" --format '{{.Tag}}' 2>/dev/null \
      | grep -E '^[0-9a-f]{40}$' | tail -n +4 \
      | while read -r tag; do docker image rm "${repo}/${name}:${tag}" >/dev/null 2>&1 || true; done
  done
  docker image prune -f >/dev/null 2>&1 || true
}

main() {
  local action="${1:-}" sha="${2:-}" previous=""
  case "$action" in deploy|rollback) ;; *) die "usage : deploy.sh deploy|rollback <sha>";; esac
  [[ "$sha" =~ ^[0-9a-f]{40}$ ]] || die "SHA invalide (40 caractères hexadécimaux attendus)"

  require_env_file
  acquire_lock
  [ -r "$STATE_CURRENT" ] && previous="$(tr -d '[:space:]' < "$STATE_CURRENT")"
  log "début : $action $sha (actuel : ${previous:-aucun})"
  local started=$SECONDS

  checkout_sha "$sha"
  export IMAGE_TAG="$sha"

  if [ "$(image_source)" = "ghcr" ]; then
    log "récupération des images (GHCR)"
    dc --profile demo pull --quiet
  else
    log "construction des images sur le serveur (quelques minutes au premier passage)"
    dc --profile demo build --quiet
  fi

  # Base déjà en service ? (premier déploiement : rien à sauvegarder ni à mettre en maintenance)
  local running=0
  [ -n "$(dc ps -q database 2>/dev/null)" ] && running=1

  if [ "$running" -eq 1 ]; then
    if [ "$action" = "deploy" ]; then
      log "sauvegarde de la base"
      "$DEPLOY_DIR/deploy/backup-db.sh"
    fi
    maintenance_on
    MAINTENANCE_SET=1
  fi

  # Échec avant la bascule : les anciens conteneurs tournent encore, on retire seulement la maintenance.
  # shellcheck disable=SC2154  # rc est affecté dans le trap lui-même
  trap 'rc=$?; if [ "$rc" -ne 0 ] && [ "$MAINTENANCE_SET" -eq 1 ]; then maintenance_off; fi' EXIT

  log "démarrage de la base"
  dc up -d database
  wait_healthy database 120 || die "la base ne devient pas disponible"

  log "migrations"
  dc run --rm --no-deps --user www-data php php bin/console doctrine:migrations:migrate -n --allow-no-migration

  log "bascule sur $sha"
  if ! switch_to "$sha"; then
    log "ÉCHEC du contrôle de santé après la bascule"
    if [ -n "$previous" ] && [ "$previous" != "$sha" ]; then
      log "retour automatique au SHA précédent : $previous"
      trap - EXIT
      checkout_sha "$previous" || true
      if switch_to "$previous"; then
        log "retour OK ($previous). Les migrations du SHA échoué restent appliquées ; sauvegarde dans $BACKUP_DIR si restauration nécessaire."
      else
        log "ÉCHEC aussi du retour : intervention manuelle nécessaire (docker compose logs)"
      fi
    else
      log "aucun SHA précédent : intervention manuelle nécessaire (docker compose logs)"
    fi
    exit 1
  fi
  trap - EXIT

  # État : précédent = ancien courant (si différent), courant = nouveau SHA
  if [ -n "$previous" ] && [ "$previous" != "$sha" ]; then
    printf '%s\n' "$previous" > "$STATE_PREVIOUS"
  fi
  printf '%s\n' "$sha" > "$STATE_CURRENT"

  prune_images
  log "terminé en $((SECONDS - started)) s : $sha en service"
}
main "$@"
exit $?
