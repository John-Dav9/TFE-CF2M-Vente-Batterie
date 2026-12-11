# CI GitHub Actions et ADR de préproduction (étape 13, PR 13a)

- **Date** : 2026-12-11 21:49
- **Branche** : feature/18-ci-preprod

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | Orchestration, arbitrages soumis à l'utilisateur, déclencheurs de la CI restreints (push sur `main`, PR vers `main`, manuel), fiche, journal, mémoire |
| architecte | opus | ADR 0005 (préproduction) : plan en 4 PR / 14 lots, informations serveur à fournir ; amendé après arbitrages (Resend, Mailpit protégé, admin de démo complet) — acceptée |
| devops | sonnet | L1 : `ci.yml` (jobs `qualite` et `tests`, MariaDB 11.4, couverture pcov sans seuil), Dependabot, pcov dans l'image de dev (désactivé par défaut), `composer coverage`, `name` / `description` du `composer.json` |
| redacteur-docs | haiku | L2 : `docs/devops/github-actions.md`, badge CI du README, pcov dans `docker-setup.md` |
| verificateur | haiku | Verdict OK |

**Échecs et reprises** : première version de `ci.yml` invalide (deux-points dans une valeur YAML), corrigée par `devops`. `actionlint` non exécuté (commande Docker refusée par le classifieur de permissions, non contournée).

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `README.md` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `docker/php/Dockerfile` — modifié
- `docker/php/php.ini` — modifié
- `docs/devops/docker-setup.md` — modifié
- `.github/dependabot.yml` — créé
- `.github/workflows/ci.yml` — créé
- `docs/architecture/decisions/0005-preproduction.md` — créé
- `docs/devops/github-actions.md` — créé
- `PLAN.md` — modifié
- `JOURNAL.md` — modifié
- `documentation-dev/2026-12-11_21-49_CI-github-actions.md` — créé

## Résumé des changements

- **ADR 0005 acceptée** : préproduction en démo publique sur VPS + domaine ; Caddy (TLS) → nginx → php-fpm, images construites en CI et publiées sur GHCR, déploiement après CI sur `main` avec approbation manuelle et retour arrière, secrets dans `/etc/rythme-et-frappe/app.env` ; emails via Resend (API), emails `@demo.test` dans un Mailpit protégé ; admin de démo complet (risque accepté) + reset nocturne à 04:00, journal `audit`, limiteur `admin_write` ; découpage 13a CI, 13b comptes, 13c durcissement, 13d déploiement.
- **CI** : `composer validate` / `audit`, `importmap:audit`, lints, `doctrine:schema:validate --skip-sync`, PHPStan, cs-check ; PHPUnit sur MariaDB 11.4 avec couverture pcov (résumé + artefact, sans seuil) ; actions épinglées par SHA ; aucun secret.
- **Dependabot** : composer, github-actions, docker, hebdomadaire ; majeures Symfony et PHP ignorées.
- **Couverture locale** (`composer coverage`) : lignes 96,2 %, méthodes 90,3 %, classes 70,3 %.

## Raison

Étape 13 du `PLAN.md`, première PR (13a) : contrôler automatiquement chaque PR et `main` avant de développer les fonctionnalités de comptes, le durcissement et le déploiement.

## Vérification

`verificateur` : **OK** — 503 tests, 2133 assertions ; lints conteneur / Twig / YAML (`config/` et `.github/`) ; `composer validate --strict`, `composer audit --locked` ; PHPStan 0 erreur ; cs-check 0 fichier ; pcov chargé et désactivé ; `doctrine:schema:validate --skip-sync` OK sans base joignable. Exécution réelle sur GitHub encore à constater au premier push.

## Mémoire

`.claude/MEMORY.md` : décisions ADR 0005 (par `architecte`) ; « Point de reprise » ; « Points ouverts » : `name` / `description` et pcov clos, image MariaDB de la CI et `compose.yaml` hors Dependabot, `actionlint` non exécuté.

## Message de commit proposé

```
ci: workflow GitHub Actions (qualité, tests MariaDB, couverture pcov), Dependabot, pcov dans l'image de dev, ADR 0005 préproduction
```
