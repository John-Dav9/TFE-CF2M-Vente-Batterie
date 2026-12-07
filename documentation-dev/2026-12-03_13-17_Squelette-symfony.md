# Squelette Symfony 7.4 LTS webapp (étape 2)

- **Date** : 2026-12-03 13:17
- **Branche** : feature/06-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, contrôle des fichiers produits, ajout de `declare(strict_types=1);` dans `src/Kernel.php`, `tests/bootstrap.php` et `public/index.php`, rédaction de la fiche, mise à jour de `MEMORY.md` et `PLAN.md` |
| dev-symfony | sonnet | Squelette `symfony/skeleton:7.4.*` + `webapp` généré dans un dossier temporaire du conteneur puis copié sans écrasement ; `.env` MariaDB/Mailpit ; `.gitignore` fusionné — réussi |
| verificateur | haiku | Lints, PHPUnit, page d'accueil, connexion SQL — OK (remarque : strict_types absent de `public/index.php`, corrigé ensuite par la session principale) |

## Fichier(s) modifié(s)

- `.gitignore` — modifié
- `.editorconfig` — créé
- `.env` — créé
- `.env.test` — créé
- `composer.json` — créé
- `composer.lock` — créé
- `symfony.lock` — créé
- `importmap.php` — créé
- `phpunit.dist.xml` — créé
- `bin/console` — créé
- `bin/phpunit` — créé
- `config/` — créé (dossier entièrement généré par Flex : `bundles.php`, `packages/*`, `routes/`, `routes.yaml`, `services.yaml`, `preload.php`, `reference.php`)
- `src/Kernel.php` — créé (puis `strict_types` ajouté)
- `src/Controller/`, `src/Entity/`, `src/Repository/` — créés (vides, `.gitignore`)
- `templates/base.html.twig` — créé
- `assets/` — créé (dossier généré : `app.js`, `stimulus_bootstrap.js`, `controllers.json`, `controllers/`, `styles/`)
- `translations/` — créé (vide)
- `tests/bootstrap.php` — créé (puis `strict_types` ajouté)
- `migrations/.gitignore` — créé
- `public/index.php` — créé (puis `strict_types` ajouté)
- `.env.local` — créé, **non versionné** (contient `APP_SECRET`)
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `documentation-dev/2026-12-03_13-17_Squelette-symfony.md` — créé

## Résumé des changements

- Symfony 7.4.25 `--webapp` (Doctrine ORM 3 + Migrations, Twig, AssetMapper, UX Turbo/Stimulus, Mailer, Messenger, Security, Validator, Form, Maker, WebProfiler, PHPUnit 13).
- `extra.symfony.docker: false` posé avant `composer require webapp` : aucun `compose*.yaml` généré, notre `compose.yaml` intact.
- `require.php` passé à `>=8.5` ; `extra.symfony.require: 7.4.*`.
- `.env` : `DATABASE_URL` vers `database:3306` (MariaDB 11.4, identifiants factices de `compose.yaml`), `MAILER_DSN=smtp://mailer:1025` ; `APP_SECRET` vide (valeur réelle dans `.env.local`) ; `.env.dev` généré supprimé (ne contenait que le secret).
- `.gitignore` : ajout de `/config/secrets/prod/prod.decrypt.private.php` et `/assets/vendor/`.
- `declare(strict_types=1);` ajouté aux fichiers PHP non régénérés par Flex ; dérogation pour `config/bundles.php`, `config/preload.php`, `config/reference.php` (régénérés par Flex).

## Raison

Étape 2 du `PLAN.md` : base technique pour l'installation des bundles et le modèle de données.

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig templates/`, `lint:yaml config/` (24 fichiers) OK ; `bin/phpunit` « No tests executed » (aucun test encore) ; `dbal:run-sql "SELECT 1"` OK ; `http://localhost:8000/` affiche « Welcome to Symfony ». Page revérifiée après l'ajout de `strict_types` dans `public/index.php`.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions » (`-u app`, dérogation strict_types), « Points ouverts » (`name`/`description` de `composer.json`, base `app_test`). `PLAN.md` : étape 2 cochée.

## Message de commit proposé

```
feat: squelette Symfony 7.4 LTS webapp (env MariaDB/Mailpit, .gitignore fusionné)
```
