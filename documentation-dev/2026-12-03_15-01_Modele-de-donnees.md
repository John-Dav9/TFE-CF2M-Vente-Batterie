# Modèle de données (étape 4)

- **Date** : 2026-12-03 15:01
- **Branche** : feature/08-modele-donnees

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, questions à l'utilisateur (compte, adresse, marque, images), relecture, rédaction de la fiche, mise à jour de `MEMORY.md`, `PLAN.md` et `JOURNAL.md` |
| architecte | opus | Conception : schéma BDD, ADR 0001, décisions dans `MEMORY.md`, plan d'implémentation ; second passage pour intégrer les décisions de l'utilisateur — réussi |
| dev-symfony | sonnet | Entités, enum, objet valeur, listener, repositories, configuration Vich — réussi (mapping valide) |
| migrations | sonnet | Migration initiale générée, relue, appliquée, réversibilité prouvée — réussi ; base de test bloquée (droits MariaDB) |
| devops | sonnet | Script d'init `app_test` + montage dans `compose.yaml`, application ponctuelle, migration en test, droits de fichiers — réussi |
| testeur | sonnet | 44 tests (unitaires, intégration, architecture) + factories Foundry — OK, aucun bug trouvé |
| verificateur | haiku | Lints (dev et prod), PHPUnit, `schema:validate` dev et test, statut des migrations, contrôles statiques — OK |

**Échecs et reprises** : `migrations` n'a pas pu créer `app_test` (`Access denied for user 'app'@'%' to database 'app_test'`) ; corrigé par `devops` (script d'init + `GRANT` limité à `app_test`), puis migration appliquée en test.

## Fichier(s) modifié(s)

- `compose.yaml` — modifié
- `config/packages/vich_uploader.yaml` — modifié
- `docker/database/init/01-test-db.sql` — créé
- `docs/architecture/database-schema.md` — créé
- `docs/architecture/decisions/0001-modele-de-donnees.md` — créé
- `migrations/Version20261203135816.php` — créé
- `src/Enum/OrderStatus.php` — créé
- `src/Exception/InsufficientStockException.php` — créé
- `src/Entity/Trait/TimestampableTrait.php` — créé
- `src/Entity/User.php` — créé
- `src/Entity/Category.php` — créé
- `src/Entity/Product.php` — créé
- `src/Entity/Order.php` — créé
- `src/Entity/OrderItem.php` — créé
- `src/EventListener/CategorySlugListener.php` — créé
- `src/ValueObject/ShippingAddress.php` — créé
- `src/Repository/UserRepository.php` — créé
- `src/Repository/CategoryRepository.php` — créé
- `src/Repository/ProductRepository.php` — créé
- `src/Repository/OrderRepository.php` — créé
- `src/Repository/OrderItemRepository.php` — créé
- `src/Factory/CategoryFactory.php` — créé
- `src/Factory/ProductFactory.php` — créé
- `src/Factory/UserFactory.php` — créé
- `tests/Unit/Entity/CategoryTest.php` — créé
- `tests/Unit/Entity/ProductTest.php` — créé
- `tests/Unit/Entity/OrderTest.php` — créé
- `tests/Unit/Entity/OrderItemTest.php` — créé
- `tests/Unit/ValueObject/ShippingAddressTest.php` — créé
- `tests/Architecture/OrderStatusMutationTest.php` — créé
- `tests/Integration/Repository/ProductRepositoryTest.php` — créé
- `tests/Integration/Validation/EntityValidationTest.php` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `JOURNAL.md` — modifié
- `documentation-dev/2026-12-03_15-01_Modele-de-donnees.md` — créé

## Résumé des changements

- Décisions de l'utilisateur : catégories avec sous-catégories ; compte obligatoire pour commander ; adresse de livraison copiée sur la commande ; marque en simple champ texte ; fichiers d'image conservés (Vich ne supprime plus).
- Entités : `User` (`app_user`), `Category` (auto-référencée, 2 niveaux, slug automatique), `Product` (UUIDv7, prix et stock en `int`, image Vich, marque, `isActive`), `Order` (`customer_order`, référence `CMD-AAAAMMJJ-XXXXXX`, statut `OrderStatus` écrit uniquement par le workflow, adresse `shipping_*`), `OrderItem` (snapshot immuable).
- Migration unique réversible (5 tables + `messenger_messages`), UUID en `BINARY(16)`, montants en `INT UNSIGNED`, FK `RESTRICT` / `CASCADE` / `SET NULL`.
- Base de test `app_test` : script d'init versionné, droits limités à cette base.
- 44 tests / 72 assertions, dont un test d'architecture interdisant `setStatus(` et `->setMarking(` dans `src/` ; factories Foundry réutilisables à l'étape 5.

## Raison

Étape 4 du `PLAN.md` : modèle de données conforme à CLAUDE.md §4.1 et §4.3, préalable au catalogue, au panier, à la commande et au paiement.

## Vérification

`verificateur` : **OK** — `lint:container` (dev et prod, factories Foundry sans incidence en prod), `lint:twig`, `lint:yaml`, PHPUnit 44 tests / 72 assertions, `doctrine:schema:validate` dev et test synchronisés, 1 migration exécutée, `docker compose config` OK ; `strict_types`, aucun `float`, aucun `setStatus(` ni `->setMarking(` dans `src/`. Dépréciations LiipImagine (`FilterExtension`, `FilterTrait`) signalées en prod, non bloquantes.

## Mémoire

`.claude/MEMORY.md` : décisions de l'ADR 0001 (par `architecte`) ; « Point de reprise », « Décisions » (base de test), « Points ouverts » (`initializeStock`, umask du conteneur php, dépréciations Liip ; point `app_test` retiré). `PLAN.md` : étape 4 cochée.

## Message de commit proposé

```
feat: modèle de données (User, Category, Product, Order, OrderItem), migration initiale, base de test et tests
```
