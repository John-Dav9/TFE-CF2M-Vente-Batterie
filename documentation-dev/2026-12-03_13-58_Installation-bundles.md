# Installation des bundles de la stack (étape 3)

- **Date** : 2026-12-03 13:58
- **Branche** : feature/07-bundles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, relecture de la configuration produite, rédaction de la fiche, mise à jour de `MEMORY.md`, `PLAN.md` et `JOURNAL.md` |
| dev-symfony | sonnet | Installation des paquets prod et dev, configuration minimale de Vich et Liip (recettes contrib non appliquées : configuration écrite à la main), `strict_types` sur les fichiers de recette — réussi |
| verificateur | haiku | Lints, PHPUnit (extension Foundry), `doctrine:fixtures:load`, routes, page d'accueil, `strict_types` — OK |

**Échecs et reprises** : `dev-symfony` a corrigé lui-même une première version de `liip_imagine.yaml` (`web_path` mal placé, conteneur en erreur) avant de rendre son compte rendu.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/reference.php` — modifié (régénéré par Flex)
- `importmap.php` — modifié
- `assets/controllers.json` — modifié
- `phpunit.dist.xml` — modifié
- `config/packages/vich_uploader.yaml` — créé
- `config/packages/liip_imagine.yaml` — créé
- `config/packages/twig_component.yaml` — créé
- `config/packages/workflow.yaml` — créé
- `config/packages/zenstruck_foundry.yaml` — créé
- `config/routes/easyadmin.yaml` — créé
- `config/routes/liip_imagine.yaml` — créé
- `config/routes/ux_live_component.yaml` — créé
- `src/DataFixtures/AppFixtures.php` — créé
- `src/Story/AppStory.php` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `JOURNAL.md` — modifié
- `documentation-dev/2026-12-03_13-58_Installation-bundles.md` — créé

## Résumé des changements

- Prod : `vich/uploader-bundle` 3.0.0, `liip/imagine-bundle` 2.19.0, `easycorp/easyadmin-bundle` 5.10.4, `symfony/ux-twig-component` 3.8.0, `symfony/ux-live-component` 3.8.1, `symfony/workflow` 7.4.24 (dépendances : `symfony/uid`, `twig/html-extra`).
- Dev : `doctrine/doctrine-fixtures-bundle` 4.3.1, `zenstruck/foundry` 2.17.1.
- Vich : mapping `products` (`/uploads/products`, `SmartUniqueNamer`, suppression des fichiers à la mise à jour et à la suppression).
- Liip : driver `gd`, cache `public/media/cache`, filter sets `product_thumb` (300×300 outbound, webp) et `product_detail` (800 px de large, webp), routes importées.
- Workflow installé sans workflow défini ; aucune entité, aucun contrôleur, aucun Dashboard.

## Raison

Étape 3 du `PLAN.md` : disposer de toute la stack avant le modèle de données (étape 4).

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig`, `lint:yaml` (32 fichiers) OK ; `bin/phpunit` « No tests executed », extension Foundry sans erreur ; `doctrine:fixtures:load -n` OK (base de dev purgée, vide) ; routes Liip et Live présentes ; aucune route EasyAdmin tant qu'aucun Dashboard n'existe (attendu) ; page d'accueil OK ; `strict_types` présent dans les 3 fichiers de `src/`.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire », « Décisions » (recettes contrib), « Points ouverts » (recette `security-csrf`, routes EasyAdmin, dossier d'uploads, test webp). `PLAN.md` : étape 3 cochée.

## Message de commit proposé

```
feat: installation des bundles (Vich, LiipImagine, EasyAdmin 5, UX Live/Twig Component, Workflow, fixtures, Foundry)
```
