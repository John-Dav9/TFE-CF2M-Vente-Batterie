# ADR 0004 — Back-office EasyAdmin

- **Date :** 2026-12-09
- **Statut :** acceptée (décisions validées par l'utilisateur le 2026-12-10 ; décision 7 et 8 ajoutées à sa demande)
- **Étape :** 11 (back-office)
- **Liens :** [ADR 0001](0001-modele-de-donnees.md) (entités, snapshots, désactivation plutôt que suppression), [ADR 0003](0003-commande-workflow.md) (workflow `order_process`, `OrderService::cancel()`), décisions « Paiement » de `.claude/MEMORY.md` (étape 10)

## Contexte

Les entités `Category`, `Product`, `User`, `Order`, `OrderItem` existent, le workflow `order_process` est en place (`checkout`, `pay`, `ship`, `cancel`, `refund`), le paiement factice décrémente le stock sous verrou pessimiste (`PaymentService::pay()` → `ProductRepository::findLockedByIds()` avec `HINT_REFRESH`). `config/routes/easyadmin.yaml` charge `easyadmin.routes` mais aucun Dashboard n'existe ; `access_control` contient déjà `^/admin → ROLE_ADMIN`. L'en-tête du site contient un commentaire réservant le lien « Administration ».

Vérifications faites dans `vendor/` :

- **EasyAdmin v5.10.4**. Routes « jolies » seulement : `#[AdminDashboard(routePath, routeName)]` sur le Dashboard ; routes CRUD générées `<dashboard>_<crud>_<action>` ; `#[AdminRoute(path, name, options: ['methods' => [...]])]` sur une classe CRUD (préfixe / nom) ou sur une méthode (action personnalisée). Le marqueur `{entityId}` (alias `{id}`) remplit `AdminContext::getEntity()`. `controller_resolver.auto_mapping` n'est **pas** activé dans `doctrine.yaml` : lire l'entité depuis l'`AdminContext` (ou `#[MapEntity]`).
- `AbstractCrudController::createEntity()` est typé `?object` : s'il renvoie `null`, l'action `new` construit l'entité par l'option de formulaire `empty_data` (`Crud::setFormOptions()`), ce qui est le mécanisme documenté pour les constructeurs à arguments. Si le formulaire est valide et que `empty_data` a rendu `null`, EasyAdmin lève une `LogicException`.
- `MoneyField::setStoredAsCents()` fixe `divisor = 100` ; le `MoneyType` de Symfony 7.4 accepte `input: 'integer'` (valeur modèle `int`, arrondi `HALF_UP`) — sans cette option la valeur modèle est un `float` (`1999.0`).
- `Action::renderAsForm()` produit un `<form method="post">` **sans jeton CSRF** (seules les actions `delete` et `batchDelete` en vérifient un). Une action peut recevoir son propre gabarit (`setTemplatePath()`), qui reçoit `action` et `entity` ; la fenêtre de confirmation (`askConfirmation()`) fonctionne avec un bouton placé dans un `<form>` (attributs `data-action-confirmation` présents dans `action.htmlAttributes`).
- Une suppression bloquée par une clé étrangère devient `EntityRemoveException` (409, page d'erreur EasyAdmin hors debug, exception brute en debug) après un `flush` qui a fermé l'EntityManager.
- La sécurité d'EasyAdmin repose sur Symfony : `access_control` couvre le préfixe ; un `#[IsGranted]` posé sur la classe du Dashboard ne protège **que** la page du Dashboard (les routes CRUD exécutent les méthodes des contrôleurs CRUD).
- Traductions françaises fournies (`EasyAdminBundle.fr.php`) ; `default_locale: fr` suffit. Les assets d'EasyAdmin sont installés dans `public/bundles/easyadmin/` (`assets:install`, ignoré par git) et servis par nginx.
- `ChoiceField` et `ChoiceFilter` acceptent les cas d'une `BackedEnum` (`OrderStatus`).
- Vich 3.0.0 : `VichImageType` disponible.

## Décisions

### 1. Dashboard, routes et accès

- `App\Controller\Admin\DashboardController` : `#[AdminDashboard(routePath: '/admin', routeName: 'admin')]` + `#[IsGranted('ROLE_ADMIN')]`. Titre « Rythme & Frappe — Administration ».
- **Chaque contrôleur CRUD porte aussi `#[IsGranted('ROLE_ADMIN')]`** (défense en profondeur ; règle déjà appliquée aux pages `/compte`). Un test d'architecture vérifie la présence de l'attribut sur toutes les classes de `src/Controller/Admin/`.
- `access_control` `^/admin → ROLE_ADMIN` conservé : anonyme → redirection vers la connexion (cible mémorisée), `ROLE_USER` → 403.
- Chemins en français, noms stables (`#[AdminRoute]` de classe) : `/admin/categories` (`admin_category_*`), `/admin/produits` (`admin_product_*`), `/admin/utilisateurs` (`admin_user_*`), `/admin/commandes` (`admin_order_*`).
- Menu : Tableau de bord ; section Catalogue (Catégories, Produits) ; section Ventes (Commandes) ; section Clients (Utilisateurs) ; « Retour au site » (`MenuItem::linkToRoute(..., 'app_home')`). Le menu utilisateur d'EasyAdmin fournit la déconnexion (POST + CSRF `logout` déjà configurés).
- Page d'accueil du Dashboard : gabarit simple (`templates/admin/dashboard.html.twig`, étend `@EasyAdmin/page/content.html.twig`) avec trois compteurs reliés aux listes : commandes payées à expédier, commandes en attente de paiement, produits actifs en rupture.
- En-tête du site : lien « Administration » vers `path('admin')` si `is_granted('ROLE_ADMIN')` (remplace le commentaire de `base.html.twig`).
- **Thème EasyAdmin par défaut** (pas de CSS spécifique à cette étape) ; interface en français par la locale `fr`, libellés d'entités et de champs écrits en français dans `configureCrud()` / `configureFields()`.

### 2. Catégories

- Index (nom, parent, slug, position), détail, création, édition. Tri par défaut : parent puis position.
- `Category::__construct(string $name)` : `createEntity()` renvoie `null`, `empty_data` construit `new Category((string) $form->get('name')->getData())` (nom vide → `NotBlank`).
- Champ `parent` : `AssociationField` limité aux **racines** (`query_builder` `c.parent IS NULL`, en excluant la catégorie éditée) ; un identifiant hors liste est refusé par `EntityType`. Les règles 2 niveaux restent garanties par `Category::validateHierarchy()`.
- Champ `slug` : `SlugField` relié à `name`, obligatoire (la contrainte `NotBlank` est évaluée avant le `CategorySlugListener` Doctrine).
- **Suppression** autorisée seulement pour une catégorie **sans sous-catégorie ni produit** : action masquée (`displayIf`) et contrôle refait dans `deleteEntity()` (message Flash, aucune suppression) pour ne jamais atteindre la contrainte `RESTRICT` (409 / EntityManager fermé). Suppression par lot désactivée.

### 3. Produits

- Index (miniature Liip `product_thumb`, nom, catégorie, marque, prix, stock, actif), détail, création, édition. Filtres : catégorie, actif, marque ; recherche nom / marque.
- **Création** : `createEntity()` renvoie `null` ; `empty_data` construit `new Product($name, $category, $priceInCents)` puis `initializeStock($stock)`. La fermeture renvoie `null` si la catégorie n'est pas une `Category` (le champ porte `NotNull`, le formulaire est donc invalide : pas de `LogicException`) et n'appelle `initializeStock()` que pour une valeur ≥ 0 (le champ porte `PositiveOrZero` : jamais d'`InvalidArgumentException` en 500).
- **Prix** : `MoneyField::new('priceInCents')->setCurrency('EUR')->setStoredAsCents()->setFormTypeOption('input', 'integer')` : saisie « 19,99 », valeur modèle `1999` (`int`), aucun `float` ne transite jusqu'à l'entité. Plafond ajouté sur l'entité : `#[Assert\LessThanOrEqual(99_999_999)]` (999 999,99 €), sans migration.
- **Catégorie** : `AssociationField` limité aux **sous-catégories** (`c.parent IS NOT NULL`), regroupées par parent (`group_by`).
- **Image** : `Field::new('imageFile')->setFormType(VichImageType::class)` (`allow_delete: false`, `download_uri: false`) en formulaire ; affichage par la miniature Liip. Contraintes `Assert\Image` de l'entité inchangées ; anciens fichiers conservés (`delete_on_update: false`, snapshots).
- **Activation** : `BooleanField('isActive')` (bascule en liste conservée : elle passe par `updateEntity()` et vérifie un jeton CSRF propre à EasyAdmin).
- **Suppression désactivée** (`Action::DELETE`, `BATCH_DELETE`) : la désactivation (`isActive`) est la seule voie (ADR 0001, snapshots, historique).
- **Stock** — clôt le point ouvert `initializeStock()` :
  - `initializeStock()` est **réservé aux produits pas encore persistés** (fixtures, formulaire de création) ; docblock mis à jour en ce sens.
  - Sur un produit existant, le stock **n'est pas un champ du formulaire d'édition** (affiché seulement). Il se modifie par une action dédiée « Ajuster le stock » (`GET|POST /admin/produits/{entityId}/stock`) qui saisit une **variation relative** (`+5` réception, `-2` casse), via `App\Service\ProductStockService::adjust(Product, int $delta)` : `wrapInTransaction()`, relecture verrouillée (`findLockedByIds()`, même verrou que le paiement), refus si le stock deviendrait négatif, sinon `increaseStock()` / `decreaseStock()`. Aucune exception métier ne traverse la transaction ; le refus remonte après coup en `StockAdjustmentException` (message Flash).
  - Justification : un réglage absolu saisi dans un formulaire écraserait une décrémentation de paiement survenue entre l'affichage et l'envoi (mise à jour perdue) ; une variation appliquée sous le verrou du paiement commute avec lui.

### 4. Utilisateurs

- Index (email, prénom, nom, administrateur, date d'inscription), détail, **édition limitée** à prénom, nom et case « Administrateur ». Email non modifiable (identifiant de connexion), mot de passe jamais affiché ni modifiable.
- **Pas de création** depuis le back-office (inscription publique ou fixtures) et **pas de suppression** (`customer_id` en `RESTRICT`, données de commande). Actions `NEW`, `DELETE`, `BATCH_DELETE` désactivées.
- Rôle : `User::isAdmin(): bool` et `User::setAdmin(bool)` (ajoute / retire `ROLE_ADMIN` sans toucher aux autres rôles) ; champ `BooleanField('admin')` sans bascule en liste (`renderAsSwitch(false)`).
- **Un administrateur ne peut pas se retirer `ROLE_ADMIN`** : sur sa propre fiche, le champ est `disabled` (valeur soumise ignorée par le composant Form) ; `updateEntity()` refait le contrôle et rétablit le rôle avec un message Flash si besoin. Ce contrôle garantit aussi qu'il reste au moins un administrateur. Un administrateur rétrogradé par un autre est déconnecté à sa requête suivante (rôles comparés au rafraîchissement du jeton).

### 5. Commandes

- **Lecture seule** : index et détail ; `NEW`, `EDIT`, `DELETE`, `BATCH_DELETE` désactivées (`ForbiddenActionException` → 403 si l'URL est forcée).
- Index : référence, client, statut (libellé `OrderStatus::label()`, badge), total (`MoneyField` en centimes), date, date de paiement ; tri par date décroissante ; recherche référence, email / nom du client, destinataire ; filtres `ChoiceFilter` statut (cas de l'enum), `DateTimeFilter` date de commande et de paiement, `EntityFilter` client.
- Détail : en plus, adresse de livraison (gabarit de champ, `getShippingAddress()`) et **lignes `OrderItem`** (gabarit : nom, image et prix unitaire **du snapshot**, quantité, total de ligne ; jamais le produit courant). `OrderItem` n'a pas de CRUD propre.
- **Transitions depuis le back-office : `ship`, `cancel`, `refund`**. `pay` est **exclue** : réservée à `PaymentService::handleOutcome()` (contrôle du stock sous verrou, futur webhook Stripe). `checkout` est sans objet (aucune commande n'est persistée en `cart`).
  - `OrderService` reçoit `ship(Order)` et `refund(Order)` sur le modèle de `cancel()` (contrôle `can()`, `wrapInTransaction()`, `refresh(..., PESSIMISTIC_WRITE)`, nouveau `can()`, `apply()`), factorisés dans une méthode privée ; `OrderTransitionException::cannotShip()` / `cannotRefund()`.
  - Actions EasyAdmin **sur la page de détail seulement**, affichées si `$orderProcess->can($order, <transition>)` (`displayIf`), avec `askConfirmation()`, liées à des méthodes `#[AdminRoute('/{entityId}/expedier|annuler|rembourser', options: ['methods' => ['POST']])]`.
  - **CSRF** : gabarit d'action `templates/admin/order/_transition_action.html.twig` (formulaire POST, champ caché `_token` = `csrf_token('admin_order_transition')`, bouton reprenant `action.htmlAttributes` pour conserver la confirmation). Jeton invalide → 403 (`AccessDeniedHttpException`, comme l'annulation client, ADR 0003 décision 8). Identifiant à état (session de l'administrateur), non ajouté aux `stateless_token_ids`.
  - Transition refusée (état changé entre l'affichage et le clic) → `OrderTransitionException` → message Flash ; redirection 303 vers le détail dans tous les cas.
- **`refund` ne remet pas le stock** (comportement actuel conservé, validé par l'utilisateur) : l'état réel de la marchandise (jamais expédiée, retournée, abîmée) n'est pas connu du système ; l'administrateur la remet en stock par « Ajuster le stock ».
- `ship` et `refund` sont horodatés et notifiés au client (décision 7).
- Champs `shippedAt` et `refundedAt` affichés au détail ; `DateTimeFilter` sur `shippedAt`.

### 6. Schéma

**Une migration** (agent `migrations`) : deux colonnes nullables sur `customer_order`, `shipped_at` et `refunded_at` (`DATETIME_IMMUTABLE`, `NULL` par défaut, sans index). Rien d'autre : `User::isAdmin()` / `setAdmin()` travaillent sur la colonne JSON `roles`, le plafond du prix est une contrainte de validation. Les commandes déjà expédiées ou remboursées en base de dev gardent `NULL` (base rechargée par les fixtures).

### 7. Horodatage et emails des transitions `ship` et `refund`

Sur le modèle de `paidAt` (étape 10) :

- `Order` : propriétés `?\DateTimeImmutable $shippedAt` et `$refundedAt` (+ getters), méthodes **gardées** `markShippedAt(\DateTimeImmutable)` et `markRefundedAt(\DateTimeImmutable)` qui lèvent une `LogicException` si le statut n'est pas respectivement `Shipped` / `Refunded`. Aucun setter libre.
- `App\EventSubscriber\OrderTransitionTimestampSubscriber` (`ClockInterface`) : écoute `workflow.order_process.completed.ship` et `completed.refund` en priorité **100** et pose la date. Le subscriber de `completed.pay` (`OrderPaidStockSubscriber`) reste inchangé.
- `App\EventSubscriber\OrderShippedEmailSubscriber` et `OrderRefundedEmailSubscriber` : même structure que `OrderPaidEmailSubscriber` (`MailerInterface`, `%app.mailer_from%`, `TemplatedEmail`), priorité **-100** (après l'horodatage, que l'email affiche). Un subscriber par email, comme pour le paiement, pour des tests isolés. Gabarits `emails/order_shipped.{html,txt}.twig` (référence, date d'expédition, adresse, lignes du snapshot) et `emails/order_refunded.{html,txt}.twig` (référence, date, montant remboursé = `totalInCents`).
- Tout se passe **dans la transaction** de `OrderService::ship()` / `refund()` (le `flush` de `wrapInTransaction()` écrit les dates) ; avec le transport `async` Doctrine en prod, le message Messenger est écrit dans la même transaction ; en dev et test, `sync://`.
- Côté client, `templates/order/show.html.twig` affiche « Expédiée le … » / « Remboursée le … » quand la date existe.

### 8. Commandes de démonstration dans les fixtures

- `App\Story\OrderStory`, chargée par `AppStory` **après** `CatalogStory` et `UserStory`. Commandes créées par `OrderFactory` (qui applique déjà les transitions du workflow, jamais `setMarking`), donc stock décrémenté par `pay`, dates posées par les subscribers, emails envoyés (Mailpit en dev, transport `sync://`).
- Jeu déterministe réparti sur les clients `claire`, `thomas`, `amina@demo.test` : 2 `pending_payment`, 2 `paid` (à expédier depuis le back-office), 1 `shipped`, 1 `cancelled`, 1 `refunded` ; 1 à 3 lignes chacune, quantités 1 ou 2.
- Produits choisis **par nom** dans `DemoCatalog` parmi les produits actifs dont le stock dépasse largement les quantités demandées (jamais les produits à stock 0) : `OrderPaidStockSubscriber` lèverait sinon `InsufficientStockException` au chargement. Les adresses suivent les pays livrés (BE, FR, NL, ES) avec des codes postaux valides.
- Toutes les dates valent l'heure du chargement (pas d'antidatage, qui demanderait de contourner `createdAt` / l'horloge) ; acceptable pour une démo.
- Le chargement des fixtures envoie environ 6 emails dans Mailpit (4 paiements, 1 expédition, 1 remboursement) : comportement attendu, documenté dans la docblock de la story.

## Alternatives écartées

- **Laisser `createEntity()` instancier avec des valeurs factices** (`new Product('', $premièreSousCatégorie, 0)`) : catégorie présélectionnée arbitrairement, dépendance à l'existence d'une sous-catégorie. `empty_data` est la voie documentée par EasyAdmin 5.
- **Rendre les arguments du constructeur facultatifs / propriétés nullables** : affaiblit les invariants de l'entité pour l'outil d'administration.
- **Champ de stock absolu dans le formulaire d'édition** (via `initializeStock()` ou un `setStock()`) : mise à jour perdue face à un paiement concurrent (voir décision 3).
- **Variation de stock par un champ non mappé du formulaire d'édition** : il faudrait d'abord enregistrer les autres champs puis verrouiller le produit (`HINT_REFRESH` écraserait les valeurs du formulaire non enregistrées), soit deux transactions et un échec partiel possible.
- **Requête SQL atomique `stock = stock + :delta`** : contourne les méthodes du domaine et laisse l'entité en mémoire périmée ; le verrou existe déjà.
- **Jeton CSRF passé dans l'URL de l'action** (procédé d'EasyAdmin pour les bascules booléennes) : jeton exposé dans les journaux nginx ; le champ caché du corps est préféré.
- **Actions de transition en lien GET** : modification d'état par GET (préchargement, CSRF).
- **Transition `pay` depuis le back-office** : contournerait le contrôle du stock et le point d'entrée unique du paiement.
- **Suppression de produit bloquée seulement si des `OrderItem` existent** : la désactivation couvre tous les cas et garde les images des snapshots ; une suppression reste possible en base si un jour nécessaire (`product_id` en `SET NULL`).
- **Horodatage générique par `audit_trail` / table d'historique des transitions** : plus complet mais demande une entité et des écrans supplémentaires ; deux colonnes suffisent à l'affichage et aux emails.
- **Dates posées dans `OrderService::ship()` / `refund()`** plutôt que par subscriber : une transition appliquée ailleurs (fixtures via `OrderFactory`, futur webhook) n'aurait pas de date ; le subscriber suit le précédent de `paidAt`.
- **Un seul subscriber d'emails pour toutes les transitions** : branchements par transition et tests moins lisibles.
- **Commandes de démo insérées sans workflow** : contournerait le stock, les dates et les gardes (interdit, ADR 0001).
- **Création de comptes depuis le back-office** : demanderait la saisie ou l'envoi d'un mot de passe (pas de réinitialisation de mot de passe à ce stade).
- **Identité visuelle du site appliquée au back-office** : coût de maintenance d'un thème Bootstrap surchargé, sans bénéfice pour une interface interne.
- **Répartition des CRUD simples à `admin-crud` (Haiku)** : chaque CRUD porte ici une logique non triviale (`empty_data`, filtres de requête, garde de suppression, champ désactivé conditionnel) ; un seul agent `dev-symfony` évite les incohérences entre contrôleurs.

## Conséquences

- `dev-symfony` : contrôleurs `src/Controller/Admin/*`, `ProductStockService`, `StockAdjustmentException`, DTO / formulaire d'ajustement, méthodes `OrderService::ship()` / `refund()`, `User::isAdmin()` / `setAdmin()`, plafond de prix, méthodes de comptage des repositories, gabarits `templates/admin/`, lien d'en-tête ; `Order::shippedAt` / `refundedAt` et méthodes gardées, subscribers d'horodatage et d'emails, gabarits d'emails, affichage client ; `OrderStory`.
- `migrations` : migration des colonnes `shipped_at` / `refunded_at`.
- `testeur` : horodatage et emails de `ship` / `refund`, méthodes gardées, chargement des fixtures (états, stock, emails) ; accès (anonyme / `ROLE_USER` / `ROLE_ADMIN`), architecture (`#[IsGranted]`), création / édition produit (centimes `int`), image, ajustement de stock (concurrence logique, négatif refusé), garde de suppression de catégorie, garde d'auto-rétrogradation, transitions (affichage conditionnel, CSRF, transition impossible, actions interdites).
- Le point ouvert « `config/routes/easyadmin.yaml` sans Dashboard » et le point ouvert `initializeStock()` sont clos.

## Points ouverts

- **Auteur** des transitions du back-office (journal `audit_trail` / canal de log en prod, audit B3) : non conservé.
- Antidatage des commandes de démo (dates variées) : non fait.
- Limitation de débit des actions d'administration : jugée inutile (accès `ROLE_ADMIN`), à revoir lors de l'audit de préproduction.
