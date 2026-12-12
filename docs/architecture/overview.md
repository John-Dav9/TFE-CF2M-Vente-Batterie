# Vue d'ensemble de l'architecture

[Retour à l'accueil](../../README.md) · [Schéma BDD](database-schema.md) · [Stack Docker](../devops/docker-setup.md)

Boutique factice d'instruments de **batterie et percussions** (nom affiché : **DRUMORA**, slogan « L'essence du rythme. »), démonstrateur technique : les processus externes (paiement, expédition, emails) sont simulés.

Décisions structurantes : [ADR 0001 (modèle de données)](decisions/0001-modele-de-donnees.md), [ADR 0002 (panier)](decisions/0002-panier.md), [ADR 0003 (commande et workflow)](decisions/0003-commande-workflow.md), [ADR 0004 (back-office)](decisions/0004-back-office.md).

## Stack

Versions relevées dans `composer.lock` :

| Brique | Version | Remarque |
| --- | --- | --- |
| PHP | 8.5 (`composer.json` : `>=8.5`) | `declare(strict_types=1);` dans les fichiers PHP |
| Symfony (framework, workflow, messenger, mailer, lock, rate-limiter) | 7.4.24 | LTS |
| Doctrine ORM / DBAL / Migrations | ORM 3.8.0, doctrine-bundle 3.4.2, migrations-bundle 4.0.1 | Migrations uniquement |
| MariaDB | 11.4 (serveur 11.4.14 relevé) | `utf8mb4` |
| Symfony UX | Live Component 3.8.1, Turbo 3.8.0, Twig Component 3.8.0 | Pas de `fetch()` manuel |
| AssetMapper | 7.4.24 | Pas de Node.js, pas de Webpack |
| EasyAdminBundle | 5.10.4 | Back-office `/admin` |
| VichUploaderBundle / LiipImagineBundle | 3.0.0 / 2.19.0 | Images produits, miniatures (driver `gd`, WebP) |
| symfony/uid | 7.4.21 | UUIDv7 |
| Dev et tests | zenstruck/foundry 2.17.1, doctrine-fixtures-bundle 4.3.1, PHPUnit 13.4.8 | Fixtures et tests |

Infrastructure : nginx, php-fpm, MariaDB, phpMyAdmin, Mailpit (voir [stack Docker](../devops/docker-setup.md)).

## Front-end et identité visuelle

Charte DRUMORA (v1.0) : le fichier `DRUMORA_Charte_graphique.pdf` et la maquette Figma sont fournis par l'utilisateur et ne sont pas versionnés dans le dépôt. Les valeurs ci-dessous sont celles de `assets/styles/app.css` et de `templates/base.html.twig`.

- **Palette** (variables `:root` de `assets/styles/app.css`) : carbone `#141416`, orange `#FF6933` (survol `#FF8559`), ivoire `#F5F3EF`, blanc. Texte secondaire `#5F5F68` (5,7:1 sur ivoire) ; le gris de charte `#777780` est réservé aux bordures et aux éléments non textuels, son contraste textuel étant insuffisant. Vert et rouge de message : `#23754B` et `#8F2A0B` sur fonds pâles.
- **Polices** : Space Grotesk 700 (titres, prix, totaux) et Inter 400 / 600 / 700 (texte), en woff2 auto-hébergés dans `assets/fonts/` (latin et latin-ext, `font-display: swap`), licences SIL OFL incluses. Aucune requête vers un service externe.
- **Formes** : rayons de 4 px et 8 px, grille de 8 px, aucune ombre portée. Aucun emoji dans l'interface (demande de l'utilisateur).
- **Logo** : monogramme SVG `assets/images/brand/monogramme-clair.svg` (variante sur fond sombre) suivi du mot « DRUM**ORA** » en texte, dans l'en-tête et le pied de page. Favicon : `assets/images/brand/favicon.svg`. Titre des pages : « … | DRUMORA ».
- **Accueil** : photos `assets/images/home/` (`hero.webp`, `batteries-acoustiques.webp`, `batteries-electroniques.webp`, `cymbales.webp`, `percussions.webp`), utilisées pour le bandeau principal et les cartes d'univers.
- **Mise en œuvre** : CSS écrit à la main, une seule feuille (`assets/styles/app.css`, 14 sections), livrée par AssetMapper (`importmap('app')` dans `base.html.twig`). Pas de framework CSS, pas de Node.js. Les composants Live (`templates/components/`) réutilisent les classes de cette feuille (ex. `btn`).
- **Accessibilité** : contrastes WCAG AA (texte normal ≥ 4,5:1) documentés en en-tête de `app.css` ; texte orange uniquement sur fond carbone.

## Découpage de `src/`

| Dossier | Responsabilité |
| --- | --- |
| `Controller/` | Contrôleurs maigres : catalogue, panier, checkout, paiement factice, commandes et compte client, inscription, connexion. |
| `Controller/Admin/` | CRUD EasyAdmin : `Dashboard`, `Category`, `Product`, `User`, `Order` (chacun avec `#[IsGranted('ROLE_ADMIN')]`). |
| `Service/` | Logique métier : `CartService` (session), `CheckoutService` (création de la commande), `PaymentService` (issue du paiement), `OrderService` (`cancel`, `ship`, `refund` sous verrou), `ProductStockService` (ajustement relatif), `UserRegistration`. |
| `Cart/` | Objets du panier `Cart` et `CartLine`, en centimes (`int`). |
| `Catalogue/` | `ProductPage` : pagination sans dépendance supplémentaire. |
| `Entity/` | `User`, `Category`, `Product`, `Order`, `OrderItem` ; trait `Trait/TimestampableTrait`. |
| `Repository/` | Requêtes Doctrine : catalogue actif, produits verrouillés (`findLockedByIds`), commandes. |
| `Enum/` | `OrderStatus` (états du workflow, libellés français), `ShippingCountry` (BE, FR, NL, ES, codes postaux). |
| `ValueObject/` | `ShippingAddress` (adresse de livraison immuable, copiée sur la commande). |
| `Dto/` | Objets d'entrée : `CatalogueQuery` (paramètres de requête), `CheckoutAddressData` (formulaire mutable), `RegistrationData`, `StockAdjustmentData`. |
| `Form/` | `CheckoutAddressType`, `RegistrationFormType`, `StockAdjustmentType`. |
| `Payment/` | `PaymentGatewayInterface` et son implémentation factice `FakePaymentGateway` ; `PaymentOutcome` (succès, échec, abandon), `PaymentResult` (message et type de Flash). |
| `EventSubscriber/` | Réactions au workflow `order_process` (stock, dates, emails, garde du checkout), voir ci-dessous. |
| `EventListener/` | `CategorySlugListener` : calcule le slug depuis le nom (écouteur Doctrine). |
| `Security/Voter/` | `OrderVoter` : `ORDER_VIEW` (propriétaire seulement), `ORDER_CANCEL`, `ORDER_PAY` (propriétaire et transition possible). |
| `Twig/Components/` | `AddToCartButtonComponent`, `CartLiveComponent`, `CartCounterComponent` (Live) ; `CategoryMenu` (Twig). |
| `Twig/` | `PriceExtension` : filtre `price` (centimes → euros). |
| `Exception/` | `CartException`, `CheckoutException`, `InsufficientStockException`, `OrderTransitionException`, `StockAdjustmentException`, `EmailAlreadyUsedException`. |
| `Factory/`, `Story/`, `DataFixtures/` | Données de démo (Foundry) : `AppStory` → `CatalogStory`, `UserStory`, `OrderStory` ; `AppFixtures` ; images générées par `DemoImageGenerator`. |

Gabarits : `templates/` (sous-dossiers par page, `_partials/`, `components/`, `emails/`, `admin/`). Traductions : `translations/`, locale par défaut `fr` (`config/packages/translation.yaml`).

## Parcours client

1. **Catalogue** : `/` (`app_home`), `/catalogue` (`app_catalogue`), `/catalogue/{slug}` (`app_catalogue_category`), `/produit/{id}` (`app_product_show`, UUID). Un produit inactif renvoie 404 ; des paramètres invalides renvoient 400.
2. **Ajout au panier** : `AddToCartButtonComponent` sur la fiche produit. Le panier est en session (`app_cart`, paires `[uuid => quantité]`), sans réservation de stock. Règles : quantité de 1 à `min(10, stock)`, 30 lignes au maximum (ADR 0002).
3. **Panier** : `/panier` (`app_cart`), `CartLiveComponent` ; le compteur de l'en-tête est mis à jour par l'événement Live `cart:updated`. Le panier anonyme est conservé à la connexion et perdu à la déconnexion.
4. **Checkout** : `/commande` (`app_checkout`, `ROLE_USER`). Le formulaire saisit l'adresse de livraison (pays parmi `ShippingCountry`). `CheckoutService::placeOrder()` relit le panier, contrôle son empreinte (`Cart::fingerprint()`) et le stock, crée la commande **d'un bloc** (`Order` + `OrderItem` figés) puis applique la transition `checkout` (`cart` → `pending_payment`) dans une transaction. Le panier est vidé après la transaction. Une double soumission récente (moins de 5 minutes) redirige vers la commande existante (ADR 0003).
5. **Paiement factice** : redirection vers `/paiement/simulation/{id}` (`FakePaymentGateway`, derrière `PaymentGatewayInterface`). Trois issues, traitées par `PaymentService::handleOutcome()` (point d'entrée unique, futur webhook Stripe) :
   - **Succès** : `pay` (`pending_payment` → `paid`) sous verrou pessimiste, contrôle du stock des produits verrouillés, puis subscribers (stock décrémenté, `paidAt`, email de confirmation).
   - **Échec** : Flash « fonds insuffisants », la commande reste `pending_payment` et le client est redirigé vers le détail de la commande.
   - **Abandon** : `OrderService::cancel()` (`pending_payment` → `cancelled`).
6. **Commandes du client** : `/compte/commandes`, `/compte/commandes/{id}` (commande d'autrui : 404), annulation possible par `POST /compte/commandes/{id}/annuler` si la transition `cancel` est permise.

## Workflow `order_process`

Configuration : `config/packages/workflow.yaml`. `state_machine` sur `App\Entity\Order`, marking store `method` / `property: marking` (écrit uniquement par le workflow, `setMarking()`), état initial `cart`. Historique (`audit_trail`) activé en debug seulement. Dump : `docker compose exec -u app php php bin/console workflow:dump order_process`.

| Transition | De | Vers | Déclenchée par |
| --- | --- | --- | --- |
| `checkout` | `cart` | `pending_payment` | `CheckoutService::placeOrder()` (garde : voir ci-dessous) |
| `pay` | `pending_payment` | `paid` | `PaymentService` (succès simulé) |
| `cancel` | `pending_payment` | `cancelled` | `OrderService::cancel()` (abandon, annulation du client) |
| `ship` | `paid` | `shipped` | `OrderService::ship()` (back-office) |
| `refund` | `paid`, `shipped` | `refunded` | `OrderService::refund()` (back-office) |

Règles :
- **Garde `checkout`** : `OrderCheckoutGuardSubscriber` sur `workflow.order_process.guard.checkout` bloque si la commande n'a aucune ligne, si l'adresse manque, si le pays n'est pas livré, ou si le total est nul.
- **Aucune garde liée à l'utilisateur** : l'autorisation relève de `OrderVoter`.
- **Aucune modification directe du statut** : pas de `setStatus()`. Un test d'architecture interdit `->setMarking(` hors du workflow (`tests/Architecture/OrderStatusMutationTest.php`).
- Les transitions `ship`, `cancel` et `refund` s'exécutent sous `wrapInTransaction()` avec `refresh(..., PESSIMISTIC_WRITE)`, et leur `can()` est revérifié sous verrou.

Subscribers sur les événements `completed` (la priorité est indiquée entre parenthèses) :

| Événement | Subscriber | Effet |
| --- | --- | --- |
| `completed.pay` (100) | `OrderPaidStockSubscriber` | Décrémentation du stock des lignes ; `markPaidAt()` (horloge injectée) |
| `completed.pay` (-100) | `OrderPaidEmailSubscriber` | Email de confirmation (`emails/order_confirmation`) |
| `completed.ship` (100) | `OrderTransitionTimestampSubscriber` | `markShippedAt()` |
| `completed.ship` (-100) | `OrderShippedEmailSubscriber` | Email d'expédition |
| `completed.refund` (100) | `OrderTransitionTimestampSubscriber` | `markRefundedAt()` |
| `completed.refund` (-100) | `OrderRefundedEmailSubscriber` | Email de remboursement |
| `guard.checkout` | `OrderCheckoutGuardSubscriber` | Gardes décrites ci-dessus |

Le remboursement **ne remet pas le stock** (décision validée, ADR 0004). Les emails partent par Messenger : dans la transaction de paiement avec le transport `async` Doctrine, immédiatement avec `sync://` en dev et test.

## Back-office

- Tableau de bord `/admin` (`admin`) : compteurs (commandes payées à expédier, en attente de paiement, produits actifs en rupture).
- **Catégories** (`/admin/categories`) : création et édition, suppression seulement si la catégorie est vide.
- **Produits** (`/admin/produits`) : prix saisi en euros et stocké en centimes ; image via Vich ; désactivation à la place de la suppression ; stock modifié uniquement par « Ajuster le stock » (`/admin/produits/{id}/stock`, variation relative sous verrou).
- **Utilisateurs** (`/admin/utilisateurs`) : édition du prénom, du nom et du rôle administrateur. Ni création ni suppression ; un administrateur ne peut pas se rétrograder lui-même.
- **Commandes** (`/admin/commandes`) : lecture seule. Actions `POST` avec jeton CSRF : `expedier`, `annuler`, `rembourser`, selon `can()`.

Accès : `access_control` (`^/admin` → `ROLE_ADMIN`) et `#[IsGranted('ROLE_ADMIN')]` sur chaque contrôleur (défense en profondeur, vérifiée par test d'architecture). Thème EasyAdmin par défaut.

## Sécurité et rôles

- **Rôles** : `ROLE_USER` par défaut, `ROLE_ADMIN` hérite de `ROLE_USER` (`role_hierarchy`). Fournisseur d'utilisateurs : entité `User` par `email`.
- **Authentification** : `form_login` avec jeton CSRF (`authenticate`), déconnexion en `POST` avec jeton (`logout`), `remember_me` d'une semaine, limitation des tentatives de connexion (5 échecs par 15 minutes, `symfony/lock` en `flock`).
- **Mots de passe** : hachage `auto`, longueur 12 à 4096 et `PasswordStrength` (medium). Pas de contrôle « compromis » (appel externe).
- **Inscription** : limiteur `registration` (5 par heure et par IP, 1000 en test) ; dépassement → 429.
- **Contrôle d'accès** : `access_control` sur `^/admin`, `^/compte`, `^/commande`, `^/paiement`, complété par `#[IsGranted]` et par `OrderVoter` (la commande d'un autre client renvoie 404).
- **CSRF** : formulaires de simulation de paiement et d'annulation avec le champ `_token` (jeton `submit`), actions du back-office avec leur jeton propre.
- **Composants Live** : protection par les en-têtes Live (pas de jeton CSRF, pas de CORS sur `/_components`), ADR 0002.
- **En-têtes HTTP** : `docker/nginx/security-headers.conf` (nosniff, X-Frame-Options DENY, Referrer-Policy, Permissions-Policy).
- **Mode factice** : la passerelle de paiement simulée est active partout ; elle doit être désactivée hors dev et démo avant la préproduction (point ouvert).

## Messenger et emails

- Transport `async` : `MESSENGER_TRANSPORT_DSN` (`.env` : `doctrine://default?auto_setup=0`) ; `failed` : `doctrine://default?queue_name=failed`. Les deux utilisent la table `messenger_messages` créée par la migration initiale.
- Tentatives : 3, multiplicateur 2. Les emails (`SendEmailMessage`) sont routés vers `async`.
- Dev et test : `sync://`. Production : transport `async` et worker `messenger:consume` (étape de préproduction, non encore configurée).
- Emails HTML et texte dans `templates/emails/` : confirmation, expédition, remboursement. Expéditeur : `app.mailer_from` (variable `MAILER_FROM`, `boutique@drumora.test` dans `.env`).
- Mailer : `MAILER_DSN=smtp://mailer:1025` (Mailpit) en dev.

## Images

- **Stockage** : nom de fichier seul en base (`product.image_filename`, `VARCHAR(255)`), fichiers dans `public/uploads/products/` (mapping Vich `products`, `SmartUniqueNamer`). Pas de BLOB. Les anciens fichiers sont conservés (`delete_on_update` et `delete_on_remove` à `false`) pour que les snapshots de `order_item` restent valides.
- **Miniatures** : LiipImagine, driver `gd`, WebP généré (`webp.generate: true`). Filtres `product_thumb` (300×300, sortant) et `product_detail` (largeur 800). Cache dans `public/media/cache/`, servi par nginx (`location ^~ /media/cache/`).
- **Dans Twig** : `('uploads/products/' ~ imageFilename)|imagine_filter('product_thumb')`.

## Modèle de données

Cinq tables métier (`app_user`, `category`, `product`, `customer_order`, `order_item`) plus `messenger_messages`. Schéma détaillé, index, clés étrangères et diagramme : [database-schema.md](database-schema.md).

Règles transverses :
- UUIDv7 (`BINARY(16)`) pour `User`, `Product`, `Order` ; entiers auto-incrémentés pour `Category` et `OrderItem`.
- Montants en centimes (`INT UNSIGNED`), jamais de `float`.
- `OrderItem` est un snapshot immuable (`productName`, `productImage`, `unitPriceInCents`) créé uniquement à l'état `cart`.
- Suppressions : `RESTRICT` pour les catégories et la commande vers le client, `SET NULL` pour le produit d'une ligne, `CASCADE` pour les lignes d'une commande.

## Tests et qualité

Suites PHPUnit 13 sous `tests/` : `Architecture/` (règles de structure), `Unit/` (entités, panier, DTO, voter, paiement), `Integration/` (services, workflow, subscribers, repositories, composants Live, fixtures), `Functional/` (parcours HTTP, back-office, CSRF). Commande : `docker compose exec -u app php php bin/phpunit`. Base de test : `app_test`, voir [stack Docker](../devops/docker-setup.md#base-de-test-app_test).

## Points ouverts

Liste complète et à jour dans `.claude/MEMORY.md` (section « Points ouverts »). Principaux points avant la préproduction (étape 13) :

- Passerelle factice désactivée hors dev et démo ; limiteurs sur le checkout et le paiement.
- Expiration automatique des commandes `pending_payment` abandonnées (aucune pour l'instant).
- `trusted_proxies`, `APP_ENV=prod`, `APP_DEBUG=0`, `--no-dev`, `trusted_hosts`, HSTS et CSP.
- Vérification d'email et réinitialisation de mot de passe ; pages CGU et confidentialité.
- Traduction des données (catégories, produits) : stratégie à décider.
- Pipeline CI GitHub Actions et déploiement VPS (étape 13) : non encore rédigés.
