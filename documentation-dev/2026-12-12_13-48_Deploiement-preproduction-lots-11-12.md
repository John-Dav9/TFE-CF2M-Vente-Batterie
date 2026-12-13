# PR 13d (lots 11 et 12) — Déploiement de préproduction

- **Date** : 2026-12-12 13:48
- **Branche** : feature/22-deploiement

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration ; commentaire d'en-tête de `ci.yml` corrigé ; déploiement automatique conditionné par la variable de dépôt `PREPROD_ENABLED` ; fiche, journal, mémoire |
| devops | sonnet (Sonnet 5.5) | lot 11 : Dockerfile multi-stage (`prod`, `nginx-prod`, `seeder`, `dev`), `php.prod.ini`, `.dockerignore`, `compose.prod.yaml`, Caddyfile, scripts `deploy/` (gate, deploy, reset, backup, systemd), job CI `image`, workflow `deploy`, fixtures exclues hors dev/test ; essai prod local complet |
| redacteur-docs | haiku (Haiku 5.5) | lot 12 : `docs/devops/vps-preprod.md`, mises à jour de `docker-setup.md`, `github-actions.md`, `overview.md`, `README.md` |
| verificateur | haiku (Haiku 5.5) | OK : 657 tests, 2651 assertions, 0 dépréciation ; lints, PHPStan, cs-check, audit, schéma, `nginx -t`, `bash -n`, YAML, aucun secret ni domaine réel |

**Échecs et reprises** : aucun. Une commande de l'essai (`rm -f /maintenance/on` dans un conteneur jetable) a été refusée par le classificateur de permissions, non contournée (chemin testé via `reset-demo.sh`).

## Fichier(s) modifié(s)

- `.github/workflows/ci.yml` — modifié
- `.gitignore` — modifié
- `README.md` — modifié
- `compose.yaml` — modifié
- `config/services.yaml` — modifié
- `docker/nginx/default.prod.conf` — modifié
- `docker/php/Dockerfile` — modifié
- `docs/architecture/overview.md` — modifié
- `docs/devops/docker-setup.md` — modifié
- `docs/devops/github-actions.md` — modifié
- `.dockerignore` — créé
- `.github/workflows/deploy.yml` — créé
- `compose.prod.yaml` — créé
- `deploy/app.env.example` — créé
- `deploy/backup-db.sh` — créé
- `deploy/common.sh` — créé
- `deploy/deploy-gate.sh` — créé
- `deploy/deploy.sh` — créé
- `deploy/reset-demo.sh` — créé
- `deploy/systemd/drumora-demo-reset.service` — créé
- `deploy/systemd/drumora-demo-reset.timer` — créé
- `docker/caddy/Caddyfile` — créé
- `docker/nginx/maintenance.html` — créé
- `docker/php/php.prod.ini` — créé
- `docs/devops/vps-preprod.md` — créé

## Résumé des changements

- Images de production construites par la CI (à chaque PR, poussées sur GHCR par SHA seulement depuis `main`) : `php` (prod, `--no-dev`), `nginx` (assets compilés, configuration prod, maintenance), `seeder` (fixtures et photos).
- `compose.prod.yaml` : Caddy seul exposé (80, 443), réseaux `edge` (sous-réseau fixe = proxies de confiance) et `app`, worker Messenger + Scheduler, MariaDB épinglée, Mailpit protégé sur `mail.<domaine>`.
- Scripts serveur : `deploy-gate.sh` (commande forcée de la clé SSH), `deploy.sh` (maintenance, sauvegarde, migrations, bascule, contrôle de santé, retour automatique), `reset-demo.sh` (04:00 et à la demande), `backup-db.sh`.
- Workflow `deploy` : environnement `preprod` protégé, automatique après la CI de `main` seulement si `PREPROD_ENABLED=true`, manuel par SHA pour le retour arrière.
- Tout est paramétré : aucun domaine, serveur ni secret dans le dépôt (`/etc/drumora/app.env` sur le serveur, secrets SSH dans l'environnement GitHub).

## Raison

Lots 11 et 12 de l'ADR 0005. Les lots 13 (premier déploiement réel) et 14 (audit en ligne) attendent les informations du serveur et du domaine.

## Vérification

`verificateur` : OK — 657 tests, 2651 assertions, aucune dépréciation ; `lint:container` (dev, test), `lint:twig`, `lint:yaml`, `composer validate --strict`, `composer audit`, PHPStan niveau 8, cs-check, `schema:validate`, `nginx -t`, `bash -n` des scripts, YAML des workflows et de `compose.prod.yaml`, aucun secret ni domaine réel. `devops` : build des 4 cibles, essai prod local (HTTPS interne, limiteurs, maintenance, miniatures, Mailpit protégé, reset), `shellcheck`, `caddy validate`. Non testé : `deploy.sh` de bout en bout (exige le serveur et GHCR).

## Mémoire

`.claude/MEMORY.md` : Point de reprise, décision déploiement (chemins `/etc/drumora`, `/srv/drumora`, `PREPROD_ENABLED`), points ouverts.

## Message de commit proposé

```
feat: déploiement de préproduction (images multi-stage prod / nginx / seeder, compose.prod, Caddy, scripts deploy / reset / backup / gate, workflows image et deploy, fixtures exclues hors dev) ; docs: procédure VPS
```
