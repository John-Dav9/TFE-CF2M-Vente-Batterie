# ADR 0001 — Modèle de données (catégories, clés, snapshot, statut de commande)

- **Date :** 2026-12-03
- **Statut :** acceptée
- **Étape :** 4 (modèle de données)
- **Schéma détaillé :** [database-schema.md](../database-schema.md)

## Contexte

La boutique vend des instruments de la famille **batterie et percussions**. Le cahier des charges impose les entités `User`, `Product`, `Order`, `OrderItem`, des UUIDv7 pour `Product`, `Order` et `User`, des montants en centimes (`int`), le stockage du seul nom de fichier image, un `OrderItem` figé au moment de l'achat et un statut de commande porté par l'enum `App\Enum\OrderStatus`, modifié uniquement par le workflow `order_process` (`state_machine`). Une catégorie ou un type d'instrument est à choisir : l'utilisateur a retenu (2026-12-03) des **catégories avec sous-catégories** (ex. « Batteries » > « Batteries électroniques »).

Aucune extension Doctrine (Gedmo, etc.) n'est installée ; la stack doit rester celle imposée.

## Décisions

### 1. Catégories : auto-référence à deux niveaux, produits sur les sous-catégories

- Une seule entité `Category` avec une relation `parent` (`ManyToOne` vers elle-même, nullable) et son inverse `children`. `parent` nul = catégorie racine.
- **Profondeur limitée à 2** : le parent d'une catégorie doit être une racine. Contrôlé dans `setParent()` (exception) et par un `Assert\Callback` (messages de validation dans EasyAdmin).
- **Un produit se rattache à une seule sous-catégorie** (jamais à une racine). Les racines ne servent qu'à regrouper ; la page d'une racine liste les produits de ses sous-catégories (`JOIN` sur `category.parent`). Une catégorie comme « Cymbales » reçoit donc des sous-catégories (« Crash », « Ride »…).
- **Slug** unique globalement (URL `/categorie/{slug}`), calculé avec `AsciiSlugger` par un écouteur Doctrine si l'administrateur le laisse vide.
- **Ordre d'affichage** : champ `position` (`smallint`, défaut 0) entre sœurs, puis tri par nom.
- **Clé primaire entière auto-incrémentée** : la catégorie est une donnée publique non sensible, jamais exposée par son identifiant (l'URL utilise le slug) ; l'entier donne des clés étrangères et des index compacts et reste simple à manipuler dans EasyAdmin et les fixtures. L'obligation UUIDv7 ne vise que `Product`, `Order`, `User`.
- **Suppression** : `ON DELETE RESTRICT` sur `category.parent_id` et `product.category_id`. On ne supprime pas une catégorie qui a des enfants ou des produits ; aucune cascade.

### 2. Identifiants

- `User`, `Product`, `Order` : `Uuid::v7()` affecté dans le constructeur, type Doctrine `uuid` (`BINARY(16)` sur MariaDB). L'identifiant existe avant le `flush` (panier en session, tests unitaires sans base).
- `Category`, `OrderItem` : entier auto-incrémenté (jamais exposés dans une URL publique).
- `Order` reçoit en plus une **référence lisible** `CMD-AAAAMMJJ-XXXXXX` (unique, 6 caractères base32 Crockford aléatoires) pour le client, l'email et le support, sans compteur ni verrou.
- Les tables de `Order` et `User` s'appellent `customer_order` et `app_user` (`order` et `user` sont des mots réservés SQL) : pas de quotation à gérer dans les migrations, le SQL écrit à la main ni phpMyAdmin.

### 3. Montants et stock

- Tous les montants en centimes, `int` PHP, colonne `INT UNSIGNED` : `Product::priceInCents`, `Order::totalInCents`, `OrderItem::unitPriceInCents`. Devise unique : euro.
- `Order::totalInCents` est stocké (pas seulement calculé) : il fige le montant à payer, transmis tel quel à la passerelle de paiement.
- `Product::stock` en `INT UNSIGNED`, modifié par `decreaseStock()` / `increaseStock()` uniquement. L'`UNSIGNED` est un garde-fou SQL contre un stock négatif.

### 4. `OrderItem` : snapshot immuable

- `#[ORM\Entity(readOnly: true)]` (Doctrine n'émet jamais d'`UPDATE` sur une ligne), propriétés `private readonly`, aucun setter.
- Créée uniquement par `Order::addProduct(Product, int $quantity)`, qui copie `name`, `imageFilename` et `priceInCents` du produit dans `productName`, `productImage`, `unitPriceInCents`.
- `Order::addProduct()` n'est autorisé qu'à l'état `cart` : une fois la commande passée en `pending_payment`, ses lignes et son total sont figés.
- Le lien `product` est conservé (nullable, `ON DELETE SET NULL`) pour la décrémentation du stock et la navigation ; l'historique ne dépend que du snapshot.
- **Conséquence sur les images :** pour que `productImage` reste affichable, Vich ne doit **plus supprimer les anciens fichiers** : `delete_on_update: false` et `delete_on_remove: false` dans `config/packages/vich_uploader.yaml`. Les fichiers devenus inutilisés sont tolérés (bac à sable) ; une commande de nettoyage pourra être ajoutée plus tard. En back-office, la désactivation (`isActive = false`) est préférée à la suppression d'un produit.

### 5. Statut de commande : enum + workflow sans `setStatus()`

- Propriété Doctrine `private OrderStatus $status` (`enumType`, colonne `VARCHAR(20)`), initialisée à `OrderStatus::Cart` dans le constructeur.
- Le `MethodMarkingStore` du composant Workflow exige une méthode publique (ou une propriété publique) pour écrire l'état. Il ne peut pas écrire une propriété en `private(set)` (le code d'écriture s'exécute hors de la classe). On configure donc le marking store sur une **propriété virtuelle `marking`** :

  ```yaml
  # config/packages/workflow.yaml (étape 9)
  marking_store:
      type: method
      property: marking
  ```

  et l'entité expose `getMarking(): OrderStatus` et `setMarking(OrderStatus $marking, array $context = []): void` (paramètre typé par l'enum : le marking store convertit lui-même la place en `OrderStatus::from()`), documentés `@internal` « réservé au workflow `order_process` ». La lecture métier passe par `getStatus()`.
- **Il n'existe aucune méthode `setStatus()`.** Un test d'architecture vérifie qu'aucun fichier de `src/` n'appelle `->setMarking(` : seul le workflow (dans `vendor/`) le fait.
- Esquisse des transitions (à confirmer à l'étape 9) : `checkout` (cart → pending_payment), `pay` (pending_payment → paid), `cancel` (cart, pending_payment → cancelled), `ship` (paid → shipped), `refund` (paid, shipped → refunded). L'échec de paiement ne déclenche aucune transition (la commande reste en `pending_payment`).

### 6. Adresse de livraison (décision utilisateur du 2026-12-03)

- Saisie au checkout et **copiée sur la commande** (snapshot), pas de carnet d'adresses sur `User` pour l'instant.
- **Colonnes à plat `shipping_*` sur `customer_order`** (destinataire, ligne 1, ligne 2 facultative, code postal, ville, pays ISO 3166-1 alpha-2, téléphone facultatif), toutes nullables en base, manipulées via l'objet valeur non mappé `App\ValueObject\ShippingAddress` (`final readonly class`, contraintes de validation, réutilisable comme DTO du formulaire de checkout).
- Écriture par `Order::setShippingAddress(ShippingAddress)`, **autorisée seulement à l'état `cart`** ; lecture par `getShippingAddress(): ?ShippingAddress`.
- Obligatoire à partir de `pending_payment` : **garde du workflow** sur la transition `checkout` (étape 9), qui refuse la transition sans adresse ni ligne.
- Pays : code alpha-2 validé par `Assert\Country` ; la liste des pays livrés (BE, FR, NL, ES…) reste un paramètre de checkout à fixer à l'étape 9.

### 7. Marque des produits

- Champ texte `Product::brand` (`string(100)`, nullable) indexé (`idx_product_brand`) pour un filtre catalogue ; pas d'entité `Brand`.

### 8. Utilisateur et dates

- `User` compatible Security / `make:user` : `email` unique (180), `roles` JSON, `password` haché ; plus `firstName` et `lastName` (salutation des emails).
- `createdAt` / `updatedAt` en `DateTimeImmutable` via un trait `TimestampableTrait` et `#[ORM\PreUpdate]` ; pas d'extension Gedmo.
- `customer_order.customer_id` non nul, `ON DELETE RESTRICT` : un compte ayant des commandes ne se supprime pas (anonymisation à prévoir si besoin).

## Alternatives écartées

- **Type d'instrument en enum PHP** : trop rigide (modifier le code pour ajouter une famille), pas de hiérarchie, pas de gestion en back-office.
- **Deux entités `Category` / `SubCategory`** : duplication de code et de CRUD EasyAdmin pour une structure identique ; l'auto-référence avec profondeur contrôlée suffit.
- **Arbre de profondeur libre (nested set, Gedmo Tree, chemin matérialisé)** : dépendance supplémentaire et complexité inutiles pour deux niveaux.
- **Produit rattaché à n'importe quelle catégorie (racine ou feuille)** : rend les listes ambiguës et oblige à vérifier « feuille » de façon dynamique (une feuille peut recevoir des enfants plus tard) ; le rattachement aux seules sous-catégories est une règle statique simple.
- **Plusieurs catégories par produit (`ManyToMany`)** : non demandé, complique le fil d'Ariane et les filtres.
- **UUIDv7 pour `Category` et `OrderItem`** : aucun bénéfice de sécurité (jamais exposés par identifiant), clés plus lourdes.
- **Référence de commande séquentielle (`CMD-000123`)** : nécessite un compteur verrouillé en base (concurrence) et révèle le volume de ventes.
- **Total de commande uniquement calculé** : un total stocké évite tout écart entre le montant affiché, payé et enregistré.
- **Méthode `setStatus()` publique utilisée par le marking store** : nom explicitement interdit par les règles du projet, trop tentant pour le code métier.
- **Marking store personnalisé écrivant la propriété privée par réflexion** : supprime tout mutateur public mais ajoute du code d'infrastructure à maintenir et à tester, pour un gain faible face au test d'architecture.
- **Propriété publique `$marking`** : l'état deviendrait modifiable par simple affectation partout.
- **Embeddable Doctrine `ShippingAddress`** : Doctrine ne sait pas rendre un embeddable entièrement nul (il l'instancie toujours) ; combiné à des propriétés `readonly` non nullables, l'hydratation d'une commande en `cart` sans adresse échouerait. Les colonnes à plat et un objet valeur reconstruit à la lecture offrent le même confort sans ce piège.
- **Adresse sur `User` (carnet d'adresses)** : écarté pour l'instant par l'utilisateur ; même avec un carnet, la commande garderait sa copie.
- **Entité `Brand`** : écartée par l'utilisateur ; un texte indexé suffit pour filtrer.
- **Tables `user` / `order` quotées** : fonctionne, mais oblige à quoter dans tout SQL manuel et varie selon la plateforme.
- **Extension Gedmo (Sluggable, Timestampable)** : dépendance hors stack imposée pour deux besoins couverts en quelques lignes.

## Conséquences

- `dev-symfony` crée l'enum, les cinq entités, l'objet valeur `ShippingAddress`, leurs repositories, le trait d'horodatage, l'écouteur de slug et l'exception de stock ; il modifie `vich_uploader.yaml` (`delete_on_update` et `delete_on_remove` à `false`).
- `migrations` génère une migration unique ; les UUID y apparaissent en `BINARY(16)` et les montants en `INT UNSIGNED`.
- Les requêtes DQL sur un UUID doivent typer le paramètre (`UuidType::NAME`).
- Le workflow `order_process` (étape 9) devra utiliser `marking_store: { type: method, property: marking }` et une garde sur `checkout` (adresse de livraison présente, au moins une ligne).
- La décrémentation concurrente du stock (étape 10) devra être atomique (verrou pessimiste ou `UPDATE … SET stock = stock - :q WHERE stock >= :q`) : à concevoir à l'étape 10.
- EasyAdmin (étape 11) : désactiver la suppression des produits au profit de `isActive`, afficher un message clair quand la suppression d'une catégorie est refusée, commandes en lecture seule.

## Points ouverts

- Traduction des données (catégories, produits) : reportée à l'étape Traduction, qui fera l'objet de sa propre décision.
- Liste des pays livrés : à fixer à l'étape 9.
