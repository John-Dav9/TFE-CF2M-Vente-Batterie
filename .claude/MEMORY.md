# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-03** — Branche `feature/07-bundles`. Étape 3 close : bundles installés et configurés au minimum (Vich 3.0, LiipImagine 2.19 en gd/webp, EasyAdmin 5.10, UX Twig/Live Component 3.8, Workflow 7.4 sans workflow défini, fixtures + Foundry en dev). Lints, PHPUnit et `doctrine:fixtures:load` OK. Aucune entité ni contrôleur. Prochaine étape : étape 4 (modèle de données : `architecte` → `dev-symfony` → `migrations` → `verificateur`) ; trancher d'abord la catégorie / type d'instrument.

## À faire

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
- Recettes Flex `recipes-contrib` non autorisées : la configuration de Vich et Liip est écrite à la main (`config/bundles.php`, `config/packages/`, `config/routes/`) (2026-12-03).

## Points ouverts

- Catégorie / type d'instrument dans le modèle de données (exigé par le cahier des charges) : **à définir avant l'étape 4**.
- `imagick` non installé (PECL incertain sur PHP 8.5) : `gd` avec webp suffit pour LiipImagine ; à réévaluer si besoin.
- Image Mailpit en `axllent/mailpit:latest` : à épingler sur une version précise (reproductibilité, CI).
- `composer.json` : `name` / `description` non renseignés (`composer validate` en mode publication) — sans gravité.
- Base de test `app_test` : droits de l'utilisateur MariaDB `app` non vérifiés ; à traiter avant les premiers tests d'intégration.
- Recette `symfony/security-csrf` ignorée par Flex (conflit de versions) : à vérifier à l'étape 7 (authentification, CSRF).
- `config/routes/easyadmin.yaml` charge `easyadmin.routes` sans Dashboard : aucune route exposée pour l'instant, à revérifier à l'étape 11.
- `public/uploads/products/` ignoré par git : à recréer après un clone (ou ajouter un `.gitkeep` / une création automatique).
- Miniatures Liip en webp non testées de bout en bout : à valider à l'étape 5 avec les images de démo.
