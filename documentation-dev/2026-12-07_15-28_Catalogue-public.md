# Catalogue public (étape 6)

- **Date** : 2026-12-07 15:28
- **Branche** : feature/10-catalogue

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Cadrage de l'étape 6, orchestration, relecture du contrôleur, rédaction de la fiche, mise à jour de la mémoire et du plan |
| dev-symfony | sonnet | Layout, accueil, liste paginée avec filtre par marque, fiche produit, menu des catégories, filtre `price` ; contrôles curl et 51 tests verts |
| testeur | sonnet | 58 tests ajoutés (unitaires, intégration, fonctionnels) ; aucun bug applicatif détecté ; 109 tests verts |
| verificateur | haiku | Verdict OK : 109 tests / 616 assertions, lint container / Twig / YAML OK, `strict_types` présent, aucun `float` monétaire |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Controller/HomeController.php` — créé
- `src/Controller/CatalogueController.php` — créé
- `src/Catalogue/ProductPage.php` — créé
- `src/Dto/CatalogueQuery.php` — créé
- `src/Twig/PriceExtension.php` — créé
- `src/Twig/Components/CategoryMenu.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `templates/base.html.twig` — modifié
- `templates/components/CategoryMenu.html.twig` — créé
- `templates/home/index.html.twig` — créé
- `templates/catalogue/index.html.twig` — créé
- `templates/catalogue/show.html.twig` — créé
- `templates/_partials/product_card.html.twig` — créé
- `templates/_partials/product_image.html.twig` — créé
- `assets/styles/app.css` — modifié
- `tests/Unit/Twig/PriceExtensionTest.php` — créé
- `tests/Unit/Catalogue/ProductPageTest.php` — créé
- `tests/Integration/Repository/ProductCatalogueQueryTest.php` — créé
- `tests/Functional/CatalogueControllerTest.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Routes : `app_home` (`GET /`), `app_catalogue` (`GET /catalogue`), `app_catalogue_category` (`GET /catalogue/{slug}`), `app_product_show` (`GET /produit/{id}`, UUID).
- Layout « Rythme & Frappe » (`lang="fr"`, responsive, CSS écrit à la main via AssetMapper) ; menu des catégories racines / sous-catégories via le composant Twig `CategoryMenu` (aucune requête dans les contrôleurs) ; bloc FrankenPHP retiré.
- Liste : 12 produits par page (`Doctrine\ORM\Tools\Pagination\Paginator` dans `ProductRepository::findActivePage()`, résultat `ProductPage`), filtre par marque, fil d'Ariane ; une catégorie racine liste les produits de ses sous-catégories.
- Paramètres de requête : DTO `readonly` `CatalogueQuery` via `#[MapQueryString]` ; entrée invalide (`page` < 1 ou non numérique, marque > 100 caractères) → **400** ; page au-delà de la dernière → 200 « Aucun produit ».
- Fiche produit : `#[MapEntity]` par UUID ; inconnu, mal formé ou inactif → 404 ; emplacement réservé au bouton panier (étape 8).
- Filtre Twig `|price` (centimes `int` → « 19,99 € », `NumberFormatter` fr_FR) ; visuel de remplacement pour les produits sans image.
- Accueil : derniers produits actifs (`findLatestActive()`, 8 au maximum) et accès aux catégories.
- Aucune nouvelle dépendance, aucune migration.

## Raison

Étape 6 du `PLAN.md` : front public du catalogue, prérequis au panier (étape 8).

## Vérification

`verificateur` : **OK** — 109 tests, 616 assertions ; `lint:container`, `lint:twig templates/`, `lint:yaml config/` OK.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Décisions » (catalogue), « Points ouverts » (contrôle `isActive` dans le contrôleur).

## Message de commit proposé

```
feat: catalogue public (accueil, liste paginée avec filtre par marque, fiche produit, menu des catégories, filtre de prix)
```
