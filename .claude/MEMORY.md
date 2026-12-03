# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-03** — Branche `feature/06-symfony`. Étape 2 close : squelette Symfony 7.4.25 `--webapp` (PHP 8.5.13) en place, `http://localhost:8000` affiche « Welcome to Symfony », connexion MariaDB OK, lints OK, PHPUnit 13 sans test. `.env` committé (MariaDB/Mailpit, identifiants factices), `APP_SECRET` dans `.env.local` uniquement. Prochaine étape : étape 3 (installation des bundles, agent `dev-symfony`).

## À faire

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
- Commandes dans le conteneur : toujours `docker compose exec -u app php ...` (sans `-u app`, exec tourne en root et crée des fichiers appartenant à root) (2026-12-03).
- `declare(strict_types=1);` : dérogation pour les fichiers régénérés par Flex (`config/bundles.php`, `config/preload.php`, `config/reference.php`) ; obligatoire partout ailleurs (2026-12-03).

## Points ouverts

- Catégorie / type d'instrument dans le modèle de données (exigé par le cahier des charges) : **à définir avant l'étape 4**.
- `imagick` non installé (PECL incertain sur PHP 8.5) : `gd` avec webp suffit pour LiipImagine ; à réévaluer si besoin.
- Image Mailpit en `axllent/mailpit:latest` : à épingler sur une version précise (reproductibilité, CI).
- `composer.json` : `name` / `description` non renseignés (`composer validate` en mode publication) — sans gravité.
- Base de test `app_test` : droits de l'utilisateur MariaDB `app` non vérifiés ; à traiter avant les premiers tests d'intégration.
