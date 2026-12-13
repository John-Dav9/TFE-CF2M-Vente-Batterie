#!/usr/bin/env bash
# Commande forcée de la clé SSH de la CI (ADR 0005, décisions 9 et 11).
#
# Optionnel (déploiement par la CI, PREPROD_ENABLED=true). Dans ~/.ssh/authorized_keys de l'utilisateur
# qui possède le dépôt (une seule ligne) :
#   restrict,command="/home/john_david/TFE_BATTERIE/app/deploy/deploy-gate.sh" ssh-ed25519 AAAA... ci-deploiement
#
# La clé ne permet RIEN d'autre que ces trois commandes (SSH_ORIGINAL_COMMAND) :
#   deploy <sha1 de 40 hexa>      déploiement
#   rollback <sha1 de 40 hexa>    retour arrière
#   reset                         remise à zéro de la démo
# Toute autre commande est refusée. Aucun argument n'est interprété par un shell.
set -euo pipefail

main() {
  local dir cmd="${SSH_ORIGINAL_COMMAND:-}"
  dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

  if [[ "$cmd" =~ ^(deploy|rollback)\ ([0-9a-f]{40})$ ]]; then
    exec "$dir/deploy.sh" "${BASH_REMATCH[1]}" "${BASH_REMATCH[2]}"
  elif [ "$cmd" = "reset" ]; then
    exec "$dir/reset-demo.sh"
  fi

  echo "Commande refusée (attendu : deploy <sha>, rollback <sha> ou reset)." >&2
  exit 2
}
main "$@"
exit $?
