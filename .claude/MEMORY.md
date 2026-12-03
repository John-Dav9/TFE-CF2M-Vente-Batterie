# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-03** — Branche `Feature/05docker`. Étape 1 close : stack Docker de dev en place (`compose.yaml`, `docker/php/Dockerfile`, `docker/php/php.ini`, `docker/nginx/default.conf`). 5 services up : PHP 8.5.13 (intl, pdo_mysql, zip, gd, OPcache intégré), Composer 2.11.3, MariaDB 11.4 healthy, phpMyAdmin :8080, Mailpit :8025. Port :8000 en 404 tant que `public/index.php` n'existe pas. Identifiants de dev factices en valeurs par défaut dans `compose.yaml` (pas de `.env` racine créé). Lints et tests Symfony non exécutables (pas de squelette) : à revérifier après l'étape 2. Prochaine étape : étape 2 (squelette Symfony 7.4 `--webapp`, agent `dev-symfony`).

## À faire

- [ ] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **batterie et percussions** (choix reporté depuis le `README.md`) (2026-12-03).
- Public cible : **passionnés de musique, de batterie et de percussions** (choix reporté depuis le `README.md`) (2026-12-03).
- Langues : **français** (langue principale) ; traduction ultérieure en **anglais, néerlandais, espagnol** (2026-12-03).
- Nommage des branches : `feature/NN-description` en minuscules (ex. `feature/06-symfony`) ; exception assumée : `Feature/05docker` conservée telle quelle (2026-12-03).

## Points ouverts

- Catégorie / type d'instrument dans le modèle de données (exigé par le cahier des charges) : **à définir avant l'étape 4**.
- `imagick` non installé (PECL incertain sur PHP 8.5) : `gd` avec webp suffit pour LiipImagine ; à réévaluer si besoin.
- Image Mailpit en `axllent/mailpit:latest` : à épingler sur une version précise (reproductibilité, CI).
