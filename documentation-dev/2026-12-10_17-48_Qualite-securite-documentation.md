# Qualité, sécurité et documentation (étape 12)

- **Date** : 2026-12-10 17:48
- **Branche** : feature/17-qualite

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | Orchestration, correction de `PLAN.md`, nettoyage du cache Liip laissé par la preuve de concept, vérification `curl` de la liste blanche nginx, fiche, journal, mémoire |
| redacteur-docs | haiku | `docs/architecture/overview.md`, `docs/devops/docker-setup.md` créés ; `database-schema.md` et `README.md` mis à jour ; 10 incohérences signalées |
| auditeur-securite | opus | Audit complet (interrompu par la fin de session, repris) : 0 critique / haute nouvelle ; 2 moyennes (M-A miniatures Liip imbriquées, M-B contenu des emails), 5 basses, 3 infos ; routes désactivées de l'admin → 403 confirmé |
| dev-symfony | sonnet | Correctifs immédiats : M-A, B-A, B-B, B-C, I-1 — 480 tests verts |
| dev-symfony | sonnet | PHPStan 2.4 niveau 8 (0 erreur, sans baseline) et PHP-CS-Fixer 3.95 (`@Symfony` + risky, 33 fichiers reformatés), scripts Composer |
| testeur | sonnet | Tests de non-régression des correctifs + revue de couverture manuelle (pas de pilote) : +23 tests, aucun bug |
| verificateur | haiku | Verdict OK |

**Échecs et reprises** : `auditeur-securite` interrompu par la fin de la session précédente, repris après le redémarrage de Docker par l'utilisateur. Aucun échec de vérification.

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `.gitignore` — modifié
- `PLAN.md` — modifié
- `README.md` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `config/packages/liip_imagine.yaml` — modifié
- `docker/nginx/default.conf` — modifié
- `docs/architecture/database-schema.md` — modifié
- `src/Cart/Cart.php` — modifié
- `src/Controller/Admin/CategoryCrudController.php` — modifié
- `src/Controller/Admin/DashboardController.php` — modifié
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Controller/Admin/UserCrudController.php` — modifié
- `src/Controller/CheckoutController.php` — modifié
- `src/Controller/OrderController.php` — modifié
- `src/Controller/RegistrationController.php` — modifié
- `src/Controller/SecurityController.php` — modifié
- `src/DataFixtures/ForeignKeyChecksPurgerFactory.php` — modifié
- `src/Dto/CheckoutAddressData.php` — modifié
- `src/Entity/Category.php` — modifié
- `src/Entity/Order.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/Entity/User.php` — modifié
- `src/EventSubscriber/OrderPaidEmailSubscriber.php` — modifié
- `src/EventSubscriber/OrderRefundedEmailSubscriber.php` — modifié
- `src/EventSubscriber/OrderShippedEmailSubscriber.php` — modifié
- `src/Exception/CartException.php` — modifié
- `src/Exception/EmailAlreadyUsedException.php` — modifié
- `src/Exception/OrderTransitionException.php` — modifié
- `src/Exception/StockAdjustmentException.php` — modifié
- `src/Form/CheckoutAddressType.php` — modifié
- `src/Form/RegistrationFormType.php` — modifié
- `src/Form/StockAdjustmentType.php` — modifié
- `src/Repository/OrderRepository.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Service/CartService.php` — modifié
- `src/Story/DemoCatalog.php` — modifié
- `src/Story/DemoImageGenerator.php` — modifié
- `src/Twig/Components/AddToCartButtonComponent.php` — modifié
- `src/Twig/Components/CartLiveComponent.php` — modifié
- `src/Twig/PriceExtension.php` — modifié
- `symfony.lock` — modifié
- `templates/_partials/product_image.html.twig` — modifié
- `templates/admin/field/order_items.html.twig` — modifié
- `templates/admin/field/product_thumb.html.twig` — modifié
- `tests/Architecture/AdminControllersAccessTest.php` — modifié
- `tests/Functional/Admin/AdminProductTest.php` — modifié
- `tests/Functional/Admin/AdminUserTest.php` — modifié
- `tests/Functional/Admin/AdminWebTestCase.php` — modifié
- `tests/Functional/AuthenticationTest.php` — modifié
- `tests/Functional/CartControllerTest.php` — modifié
- `tests/Functional/RegistrationControllerTest.php` — modifié
- `tests/Integration/EventSubscriber/OrderPaidSubscribersTest.php` — modifié
- `tests/Integration/Factory/OrderFactoryTest.php` — modifié
- `tests/Integration/Repository/ProductCatalogueQueryTest.php` — modifié
- `tests/Integration/Service/CheckoutServiceTest.php` — modifié
- `tests/Integration/Service/OrderServiceShipRefundTest.php` — modifié
- `tests/Integration/Service/PaymentServiceTest.php` — modifié
- `tests/Integration/Twig/Components/AddToCartButtonComponentTest.php` — modifié
- `tests/Integration/Workflow/OrderProcessWorkflowTest.php` — modifié
- `tests/Integration/Workflow/WorkflowDumpTest.php` — modifié
- `tests/Unit/Cart/CartTest.php` — modifié
- `tests/Unit/Dto/CheckoutAddressDataTest.php` — modifié
- `tests/Unit/Enum/ShippingCountryTest.php` — modifié
- `tests/Unit/EventSubscriber/OrderCheckoutGuardSubscriberTest.php` — modifié
- `tests/Unit/Twig/PriceExtensionTest.php` — modifié
- `.php-cs-fixer.dist.php` — créé
- `docs/architecture/overview.md` — créé
- `docs/devops/docker-setup.md` — créé
- `phpstan.dist.neon` — créé
- `tests/Functional/Admin/AdminBornesEtSecuriteTest.php` — créé
- `tests/Functional/MiniatureControllerTest.php` — créé
- `tests/Functional/SessionInvalidationTest.php` — créé
- `tests/Integration/Service/OrderTotalMaximalTest.php` — créé
- `tests/Integration/Twig/Components/CategoryMenuTest.php` — créé
- `tests/Unit/Entity/UserSerializationTest.php` — créé
- `tests/object-manager.php` — créé
- `JOURNAL.md` — modifié
- `documentation-dev/2026-12-10_17-48_Qualite-securite-documentation.md` — créé

## Résumé des changements

- **Documentation** : vue d'ensemble, stack Docker, schéma BDD à jour (`shipped_at`, `refunded_at`, `messenger_messages`), README (démarrage rapide, statut) ; `PLAN.md` corrigé (échec de paiement, expédition / remboursement déjà faits).
- **Sécurité** :
  - **M-A** : `data_root` Liip limité à `public/uploads/products`, templates passent le nom de fichier seul, liste blanche nginx `/media/cache/` (le reste → 404).
  - **B-A** : `Assert\Image` borné (4000 × 4000, 16 Mpx, `detectCorrupted`).
  - **B-B** : flashes du back-office échappés (EasyAdmin les rend en `|raw`).
  - **B-C** : `User::__serialize()` (empreinte crc32c du mot de passe en session).
  - **I-1** : prix ≤ 1 000 000 centimes, stock initial ≤ 100 000, position 0–32767.
- **Qualité** : PHPStan niveau 8 sur `src/` et `tests/` (génériques Doctrine / EasyAdmin / Form, `ignoreErrors` ciblés et commentés), PHP-CS-Fixer (`composer phpstan`, `cs-check`, `cs-fix`).
- **Tests** : 480 → 503 (miniatures, images, flashes, sérialisation et invalidation de session, bornes, totaux maximaux, menu des catégories).

## Raison

Étape 12 du `PLAN.md` : documenter, auditer et durcir avant la CI et la préproduction (étape 13) ; outillage d'analyse statique et de style validé par l'utilisateur.

## Vérification

`verificateur` : **OK** — 503 tests, 2133 assertions ; `lint:container`, `lint:twig` (31), `lint:yaml` (34) ; `doctrine:schema:validate` dev / test ; migrations à jour ; `composer validate`, `composer audit` (aucun avis) ; PHPStan 0 erreur ; `cs-check` 0 fichier ; `nginx -t` OK ; `strict_types` partout, aucun `float` monétaire, aucun `setStatus(` / `->setMarking(`. Liste blanche nginx vérifiée par `curl` (302 / 404 / 404 / 404 / 200 / 404).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire » (docs cochées), « Décisions » (outillage qualité, miniatures Liip, durcissements), « Points ouverts » (nouveaux points de préproduction de l'audit, pcov, `DATABASE_URL`).

## Message de commit proposé

```
chore: qualité, sécurité et documentation (PHPStan niveau 8, PHP-CS-Fixer, durcissement miniatures Liip, images, flashes admin, session, bornes, docs d'architecture et Docker)
```
