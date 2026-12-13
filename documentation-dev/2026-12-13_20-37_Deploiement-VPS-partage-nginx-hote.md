# PR 13d — Adaptation au VPS partagé (nginx de l'hôte à la place de Caddy)

- **Date** : 2026-12-13 20:37
- **Branche** : feature/22-deploiement

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | transmission des contraintes du VPS (briefing collé par l'utilisateur), correction de consigne `X-Forwarded-For` écrasé, contrôle du dépôt public (aucun secret), retouches finales (commentaires IPv6 / TLS Certbot / `X-Forwarded-Host` du modèle nginx hôte, `TRUSTED_HOSTS` obligatoire, chemins réels dans l'ADR et la mémoire), fiche, journal |
| architecte | opus (Opus 5.5) | amendement 1 de l'ADR 0005 (VPS partagé) + ligne de décision dans la mémoire |
| devops | sonnet (Sonnet 5.5) | suppression de Caddy, ports `127.0.0.1:4005` / `4006`, réseau unique `172.30.0.0/24`, Mailpit protégé par `MP_UI_AUTH_FILE`, modèle `deploy/host-nginx/drumora.conf.example`, construction sur le VPS (`IMAGE_SOURCE=local`), scripts sans chemin codé ; essai local complet |
| redacteur-docs | haiku (Haiku 5.5) | `docs/devops/vps-preprod.md` réécrit (21 sections), `README.md`, `overview.md` ; 13 incohérences relevées |
| verificateur | haiku (Haiku 5.5) | OK : 657 tests, 2651 assertions, 0 dépréciation ; lints, PHPStan, cs-check, audit, schéma, `nginx -t`, `bash -n`, YAML, `compose.prod.yaml` avec un `app.env` factice, aucune trace de Caddy, ports seulement sur 127.0.0.1, aucun secret |

**Échecs et reprises** : la première version (lots 11-12) supposait Caddy sur 80 / 443, impossible sur le VPS réel ; adaptée. Essai réseau : avec deux réseaux, la passerelle vue n'était pas celle du réseau de confiance → réseau unique. Les retouches finales de la session principale (commentaires et lignes commentées, `.example`) n'ont pas été revérifiées par `verificateur` (sans effet sur le code).

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `.github/workflows/ci.yml` — modifié
- `.gitignore` — modifié
- `JOURNAL.md` — modifié
- `README.md` — modifié
- `compose.yaml` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/nelmio_security.yaml` — modifié
- `config/services.yaml` — modifié
- `docker/nginx/app-locations.conf` — modifié
- `docker/nginx/default.prod.conf` — modifié
- `docker/php/Dockerfile` — modifié
- `docs/architecture/decisions/0005-preproduction.md` — modifié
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
- `deploy/host-nginx/drumora.conf.example` — créé
- `deploy/reset-demo.sh` — créé
- `deploy/systemd/drumora-demo-reset.service.example` — créé
- `deploy/systemd/drumora-demo-reset.timer.example` — créé
- `docker/nginx/maintenance.html` — créé
- `docker/php/php.prod.ini` — créé
- `docs/devops/vps-preprod.md` — créé
- `documentation-dev/2026-12-12_13-48_Deploiement-preproduction-lots-11-12.md` — créé

## Résumé des changements

- Le nginx de l'hôte (Certbot `certonly --webroot`) termine TLS et transmet à `127.0.0.1:4005` ; `X-Forwarded-For` écrasé par `$remote_addr` ; HSTS 1 jour sans `includeSubDomains`.
- `compose.prod.yaml` sans Caddy ; seuls `127.0.0.1:4005` (site) et `127.0.0.1:4006` (Mailpit protégé) publiés ; MariaDB non publiée ; un seul réseau à sous-réseau fixe.
- Images construites sur le VPS par défaut ; GHCR et déploiement automatique optionnels (`PREPROD_ENABLED`).
- Chemins réels : `/home/john_david/TFE_BATTERIE/{app,app.env,mailpit.htpasswd,backups}` ; scripts paramétrés (`APP_ENV_FILE`).
- Procédure complète : premier déploiement, démo, vérification de l'IP client, mises à jour, migrations, sauvegarde, restauration, retour arrière, maintenance, timer, rotation, dépannage.

## Raison

Sur le VPS réel, les ports 80 / 443 sont tenus par le nginx de l'hôte et Certbot pour six autres sites (ADR 0005, amendement 1).

## Vérification

`verificateur` : OK (voir tableau). Non vérifiable hors du serveur : IP client vue derrière le docker-proxy du VPS, restauration, renouvellement Certbot (hook de rechargement), `deploy.sh` de bout en bout.

## Mémoire

`.claude/MEMORY.md` : décision « VPS partagé » (architecte), chemins serveur révisés, Point de reprise, points ouverts.

## Message de commit proposé

```
feat: déploiement de préproduction sur VPS partagé (images multi-stage prod / nginx / seeder, compose.prod derrière le nginx de l'hôte, Mailpit protégé, scripts deploy / reset / backup / gate, workflows image et deploy optionnels, fixtures exclues hors dev) ; docs: procédure VPS et amendement 1 de l'ADR 0005
```
