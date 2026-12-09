# Commande et workflow `order_process` (étape 9)

- **Date** : 2026-12-09 13:45
- **Branche** : feature/14-commande

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Recueil des choix de l'utilisateur (pays BE, FR, NL, ES ; vérification d'email reportée), orchestration séquentielle, points ouverts, fiche, mémoire, plan |
| architecte | opus | ADR 0003 (workflow, checkout transactionnel, empreinte du panier, double soumission, voter, annulation) et plan ; 4 décisions ajoutées à `MEMORY.md` |
| dev-symfony | sonnet | Implémentation conforme à l'ADR ; parcours réel par curl ; correction d'un bug de liaison UUID binaire dans `OrderRepository` ; 210 tests verts |
| testeur | sonnet | 118 tests ajoutés et `OrderFactory` (états atteints par les transitions du workflow) ; aucun bug ; 328 tests verts |
| verificateur | haiku | Voir « Vérification » |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0003-commande-workflow.md` — créé
- `config/packages/workflow.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `src/Enum/ShippingCountry.php` — créé
- `src/Cart/Cart.php` — modifié
- `src/Exception/CheckoutException.php` — créé
- `src/Exception/OrderTransitionException.php` — créé
- `src/Dto/CheckoutAddressData.php` — créé
- `src/Form/CheckoutAddressType.php` — créé
- `src/Service/CheckoutService.php` — créé
- `src/Service/OrderService.php` — créé
- `src/EventSubscriber/OrderCheckoutGuardSubscriber.php` — créé
- `src/Security/Voter/OrderVoter.php` — créé
- `src/Repository/OrderRepository.php` — modifié
- `src/Controller/CheckoutController.php` — créé
- `src/Controller/OrderController.php` — créé
- `src/Controller/AccountController.php` — modifié
- `src/Factory/OrderFactory.php` — créé
- `templates/checkout/index.html.twig` — créé
- `templates/order/index.html.twig` — créé
- `templates/order/show.html.twig` — créé
- `templates/order/_status.html.twig` — créé
- `templates/account/index.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `tests/Unit/Enum/ShippingCountryTest.php` — créé
- `tests/Unit/Cart/CartFingerprintTest.php` — créé
- `tests/Unit/Security/OrderVoterTest.php` — créé
- `tests/Unit/EventSubscriber/OrderCheckoutGuardSubscriberTest.php` — créé
- `tests/Unit/Dto/CheckoutAddressDataTest.php` — créé
- `tests/Integration/Workflow/OrderProcessWorkflowTest.php` — créé
- `tests/Integration/Workflow/WorkflowDumpTest.php` — créé
- `tests/Integration/Service/CheckoutServiceTest.php` — créé
- `tests/Integration/Service/OrderServiceTest.php` — créé
- `tests/Integration/Repository/OrderRepositoryTest.php` — créé
- `tests/Integration/Twig/Components/CartLiveComponentTest.php` — modifié
- `tests/Functional/CheckoutControllerTest.php` — créé
- `tests/Functional/OrderControllerTest.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Workflow `order_process` (`state_machine`, marking `OrderStatus` via `getMarking()` / `setMarking()`) : `checkout` (cart → pending_payment), `pay` (pending_payment → paid), `ship` (paid → shipped), `cancel` (pending_payment → cancelled), `refund` (paid, shipped → refunded). Garde de `checkout` par `OrderCheckoutGuardSubscriber` (aucune ligne, adresse manquante, pays non livré, total nul).
- `CheckoutService::placeOrder()` : revalidation du panier et de son empreinte (`Cart::fingerprint()`), contrôle de stock sans réservation, snapshot `OrderItem` via `Order::addProduct()`, adresse, `apply('checkout')` dans `wrapInTransaction` (exceptions métier levées avant), panier vidé après le commit ; double soumission redirigée vers la commande créée.
- Pays livrés : `ShippingCountry` (BE, FR, NL, ES) avec validation du code postal par pays. Vérification d'email non exigée (reportée).
- Routes : `app_checkout` (`/commande`), `app_account_orders`, `app_account_order_show` (`/compte/commandes/{uuid}`), `app_account_order_cancel` (POST, CSRF manuel → 403) ; `OrderVoter` (404 pour la commande d'autrui) ; « Mes commandes » dans `/compte` ; bouton « Commander » dans le panier.
- `OrderService::cancel()` avec verrou pessimiste.
- Bug corrigé : `setParameter('customer', $user)` ne liait pas l'UUID en binaire (résultat vide) ; liaison par `getId()` en `UuidType::NAME` et `ArrayParameterType::BINARY`, test de non-régression ajouté.
- Écarts mineurs à l'ADR : `OrderTransitionException` levée après la transaction ; `findRecentForCustomer` en deux requêtes ; erreur métier au checkout → flash + 303 vers `/commande` ; champ CSRF d'annulation `_token` (id `submit`) ; partiel `_status.html.twig` et styles `select` ajoutés ; pays affiché via `enum()` Twig.
- Aucune migration, aucune dépendance ajoutée.

## Raison

Étape 9 du `PLAN.md` (CLAUDE.md §4.1, §4.3) : création transactionnelle de la commande depuis le panier, statut piloté exclusivement par le workflow.

## Vérification

`verificateur` : **OK** — 328 tests, 1247 assertions (une seule passe) ; `lint:container`, `lint:twig` (18 fichiers), `lint:yaml` (34 fichiers) OK ; `workflow:dump order_process` conforme (6 places, 5 transitions) ; 4 routes présentes ; `/commande` et `/compte/commandes` anonymes → 302 vers `/connexion` ; aucune migration ; `strict_types` présent ; aucun `setStatus(` ni `->setMarking(` hors `Order` ; aucun `float` ; aucun emoji.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise » ; « Décisions » (4 lignes d'`architecte`) ; « Points ouverts » (pays livrés tranchés, vérification d'email reportée, expiration des commandes en attente, commandes de démo, ajustements de l'étape 10, `OrderFactory` et subscriber `pay`).

## Message de commit proposé

```
feat: commande et workflow order_process (checkout avec adresse, annulation, mes commandes, voter, garde de transition)
```
