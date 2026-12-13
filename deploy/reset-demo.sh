#!/usr/bin/env bash
# Remise à zéro de la démonstration (ADR 0005, décisions 7 et 8).
#
# Lancée chaque nuit à 04:00 par le timer systemd (deploy/systemd/drumora-demo-reset.timer)
# et À LA DEMANDE en SSH, par exemple après un abus du compte administrateur de démo ou juste
# avant une présentation :
#     <dépôt>/deploy/reset-demo.sh (ex. /home/john_david/TFE_BATTERIE/app/deploy/reset-demo.sh)
#
# Effets (DESTRUCTIFS, voulus) : toute la base (comptes, commandes, catalogue) est recréée par les
# fixtures ; images téléversées, miniatures et file Messenger vidées. Le site affiche la page de
# maintenance pendant l'opération (quelques minutes). Aucun email n'est envoyé.
# Refuse de s'exécuter si APP_DEMO_MODE n'est pas 1 dans le fichier d'environnement.
set -euo pipefail
# shellcheck source=deploy/common.sh
. "$(dirname "${BASH_SOURCE[0]}")/common.sh"

WORKER_STOPPED=0
MAINTENANCE_SET=0

cleanup() {
  local rc=$?
  if [ "$WORKER_STOPPED" -eq 1 ]; then
    dc start worker >/dev/null 2>&1 && log "worker redémarré" || log "avertissement : worker non redémarré"
  fi
  if [ "$MAINTENANCE_SET" -eq 1 ]; then
    maintenance_off
  fi
  if [ "$rc" -ne 0 ]; then
    log "ÉCHEC de la remise à zéro (code $rc) ; consulter : docker compose logs"
  fi
}

main() {
  require_env_file
  [ "$(env_get APP_DEMO_MODE)" = "1" ] || die "APP_DEMO_MODE n'est pas 1 : remise à zéro refusée (jamais hors démonstration)"
  resolve_image_tag
  acquire_lock
  local started=$SECONDS
  log "début de la remise à zéro (images $IMAGE_TAG)"

  trap cleanup EXIT
  maintenance_on
  MAINTENANCE_SET=1

  dc stop worker >/dev/null
  WORKER_STOPPED=1

  # La base doit tourner (elle reste en service)
  dc up -d database >/dev/null
  wait_healthy database 120 || die "la base n'est pas disponible"

  # Files Messenger (default et failed) : messages en attente vers des comptes qui vont disparaître
  log "purge de la file Messenger"
  dc exec -T database sh -c \
    'exec mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE" -e "DELETE FROM messenger_messages"'

  # Images téléversées et miniatures
  log "purge des images et des miniatures"
  dc --profile demo run --rm --no-deps -T --entrypoint sh seeder -c \
    'find /var/www/html/public/uploads/products -mindepth 1 -delete && find /var/www/html/public/media/cache -mindepth 1 -delete'

  # Fixtures : purge de la base, comptes, catalogue, commandes (MAILER_DSN=null://null dans compose)
  log "chargement des fixtures"
  dc --profile demo run --rm -T seeder php bin/console doctrine:fixtures:load --no-interaction

  log "remise à zéro terminée en $((SECONDS - started)) s"
}
main "$@"
exit $?
