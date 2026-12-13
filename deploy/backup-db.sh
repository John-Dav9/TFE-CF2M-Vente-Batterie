#!/usr/bin/env bash
# Sauvegarde compressée de la base (mariadb-dump --single-transaction), conservée 7 jours.
# Sert au retour arrière d'un déploiement (les données de démo sont éphémères : pas de copie hors site).
# Identifiants lus DANS le conteneur (jamais sur la ligne de commande de l'hôte).
set -euo pipefail
# shellcheck source=deploy/common.sh
. "$(dirname "${BASH_SOURCE[0]}")/common.sh"

main() {
  require_env_file
  resolve_image_tag
  local retention_days="${DRUMORA_BACKUP_RETENTION_DAYS:-7}"

  umask 077
  mkdir -p "$BACKUP_DIR"
  chmod 700 "$BACKUP_DIR"

  local target tmp
  target="$BACKUP_DIR/db-$(date +%Y%m%d-%H%M%S).sql.gz"
  tmp="$target.partial"
  trap 'rm -f "$tmp"' EXIT

  dc exec -T database sh -c \
    'exec mariadb-dump --single-transaction --routines --triggers -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' \
    | gzip -9 > "$tmp"
  # pipefail : un échec du dump interrompt ici (le fichier partiel est supprimé par le trap)
  [ -s "$tmp" ] || die "sauvegarde vide"
  mv "$tmp" "$target"
  trap - EXIT
  log "sauvegarde écrite : $target ($(du -h "$target" | cut -f1))"

  find "$BACKUP_DIR" -maxdepth 1 -name 'db-*.sql.gz' -type f -mtime +"$retention_days" -print -delete \
    | sed 's/^/rotation : supprimé /' || true
}
main "$@"
exit $?
