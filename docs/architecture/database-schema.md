# Schéma de la base de données

[Retour à l'accueil](../../README.md)

Modèle de données de la boutique (batterie et percussions). Décisions et alternatives écartées : [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md).

- **SGBD :** MariaDB 11.4 (`utf8mb4`), Doctrine ORM 3, mapping par attributs PHP.
- **Schéma géré uniquement par migrations** (`make:migration` puis `doctrine:migrations:migrate`) ; jamais de `doctrine:schema:update --force`.
- **Nommage :** stratégie `underscore` (propriété `priceInCents` → colonne `price_in_cents`).

## Vue d'ensemble

| Entité | Table | Clé primaire | Rôle |
| --- | --- | --- | --- |
| `User` | `app_user` | UUIDv7 | Compte client ou administrateur |
| `Category` | `category` | entier auto-incrémenté | Catégorie (racine) ou sous-catégorie (2 niveaux maximum) |
| `Product` | `product` | UUIDv7 | Article vendu, rattaché à une sous-catégorie |
| `Order` | `customer_order` | UUIDv7 | Commande, pilotée par le workflow `order_process` |
| `OrderItem` | `order_item` | entier auto-incrémenté | Ligne de commande figée (snapshot immuable) |
| — | `messenger_messages` | entier auto-incrémenté (`BIGINT`) | File Messenger (transports `async` et `failed`, Doctrine) ; créée par la migration initiale, non mappée par une entité |

Migrations versionnées dans `migrations/` (vérifié le 2026-12-10, `doctrine:migrations:status` : 2 exécutées, aucune en attente) :

| Version | Contenu |
| --- | --- |
| `Version20261203135816` | Modèle initial : `app_user`, `category`, `product`, `customer_order`, `order_item`, `messenger_messages`, clés étrangères |
| `Version20261209235748` | Ajout de `customer_order.shipped_at` et `refunded_at` (dates d'expédition et de remboursement) |

`order` et `user` étant des mots réservés SQL (selon les plateformes), les tables s'appellent `customer_order` et `app_user` : aucune quotation nécessaire dans les migrations ni dans le SQL écrit à la main.

## Diagramme entité-association

```mermaid
erDiagram
    APP_USER ||--o{ CUSTOMER_ORDER : "passe"
    CATEGORY ||--o{ CATEGORY : "parent de (1 niveau)"
    CATEGORY ||--o{ PRODUCT : "classe (sous-catégorie)"
    CUSTOMER_ORDER ||--|{ ORDER_ITEM : "contient"
    PRODUCT |o--o{ ORDER_ITEM : "référencé par (SET NULL)"

    APP_USER {
        binary16 id PK "UUIDv7"
        varchar180 email UK
        json roles
        varchar255 password "haché"
        varchar100 first_name
        varchar100 last_name
        datetime_immutable created_at
        datetime_immutable updated_at
    }
    CATEGORY {
        int id PK "auto-incrément"
        int parent_id FK "NULL = racine"
        varchar100 name
        varchar120 slug UK
        varchar255 description "NULL"
        smallint position "ordre d'affichage"
        datetime_immutable created_at
        datetime_immutable updated_at
    }
    PRODUCT {
        binary16 id PK "UUIDv7"
        int category_id FK
        varchar150 name
        text description "NULL"
        int_unsigned price_in_cents
        int_unsigned stock
        varchar100 brand "NULL"
        varchar255 image_filename "NULL"
        tinyint is_active
        datetime_immutable created_at
        datetime_immutable updated_at
    }
    CUSTOMER_ORDER {
        binary16 id PK "UUIDv7"
        binary16 customer_id FK
        varchar20 reference UK
        varchar20 status "enum OrderStatus"
        int_unsigned total_in_cents
        varchar150 shipping_recipient "NULL en cart"
        varchar255 shipping_line1 "NULL en cart"
        varchar255 shipping_line2 "NULL"
        varchar20 shipping_postal_code "NULL en cart"
        varchar100 shipping_city "NULL en cart"
        char2 shipping_country "ISO 3166-1 alpha-2, NULL en cart"
        varchar30 shipping_phone "NULL"
        datetime_immutable paid_at "NULL"
        datetime_immutable shipped_at "NULL"
        datetime_immutable refunded_at "NULL"
        datetime_immutable created_at
        datetime_immutable updated_at
    }
    ORDER_ITEM {
        int id PK "auto-incrément"
        binary16 order_id FK
        binary16 product_id FK "NULL"
        varchar150 product_name "snapshot"
        varchar255 product_image "snapshot, NULL"
        int_unsigned unit_price_in_cents "snapshot"
        int_unsigned quantity
    }
```

## Conventions communes

- **UUIDv7** (`User`, `Product`, `Order`) : type Doctrine `uuid` (`Symfony\Bridge\Doctrine\Types\UuidType`), propriété PHP typée `Symfony\Component\Uid\Uuid`, valeur `Uuid::v7()` affectée **dans le constructeur** (identifiant connu avant le `flush`, utile pour le panier en session et les tests). Sur MariaDB, la colonne est un `BINARY(16)` : dans le DQL / QueryBuilder, passer le type au paramètre (`->setParameter('id', $uuid, UuidType::NAME)`), sinon la comparaison échoue.
- **Montants** : `int` en centimes, colonne `INT UNSIGNED` (`options: ['unsigned' => true]`). Aucun `float`, aucun `decimal`. Devise unique : euro.
- **Dates** : `DateTimeImmutable` (type Doctrine `datetime_immutable`). `createdAt` et `updatedAt` initialisés dans le constructeur, `updatedAt` rafraîchi par un callback `#[ORM\PreUpdate]` (trait `App\Entity\Trait\TimestampableTrait`, entités marquées `#[ORM\HasLifecycleCallbacks]`).
- **Cascades** : aucune cascade `remove` côté Doctrine ; les suppressions sont régies par les clés étrangères (`ON DELETE`) décrites ci-dessous.

---

## `User` — table `app_user`

`#[ORM\Table(name: 'app_user')]`. Compatible avec le composant Security (`UserInterface`, `PasswordAuthenticatedUserInterface`), donc avec ce que produirait `make:user` à l'étape 7.

| Propriété | Colonne | Type Doctrine | Null | Contraintes / validation |
| --- | --- | --- | --- | --- |
| `id` | `id` | `uuid` | non | PK, UUIDv7 |
| `email` | `email` | `string(180)` | non | **UNIQUE** ; `NotBlank`, `Email`, `Length(max: 180)` ; `#[UniqueEntity('email')]` ; normalisé en minuscules dans le setter |
| `roles` | `roles` | `json` | non | tableau de chaînes ; `ROLE_USER` toujours ajouté par `getRoles()` |
| `password` | `password` | `string(255)` | non | mot de passe **haché** uniquement (jamais le mot de passe en clair) |
| `firstName` | `first_name` | `string(100)` | non | `NotBlank`, `Length(max: 100)` |
| `lastName` | `last_name` | `string(100)` | non | `NotBlank`, `Length(max: 100)` |
| `createdAt` / `updatedAt` | `created_at` / `updated_at` | `datetime_immutable` | non | — |

Relations : `orders` (`OneToMany` inverse vers `Order`, `mappedBy: 'customer'`), sans cascade.
Le mot de passe en clair du formulaire d'inscription transite par un DTO / champ non mappé (étape 7), jamais par l'entité.

## `Category` — table `category`

Hiérarchie **à deux niveaux exactement** : catégories racines (`parent` nul, ex. « Batteries ») et sous-catégories (ex. « Batteries électroniques »). Les produits ne se rattachent **qu'à une sous-catégorie**.

| Propriété | Colonne | Type Doctrine | Null | Contraintes / validation |
| --- | --- | --- | --- | --- |
| `id` | `id` | `integer` | non | PK auto-incrémentée (`#[ORM\GeneratedValue]`) |
| `parent` | `parent_id` | `ManyToOne` → `Category` | oui | FK `ON DELETE RESTRICT` ; nul = racine |
| `name` | `name` | `string(100)` | non | `NotBlank`, `Length(max: 100)` |
| `slug` | `slug` | `string(120)` | non | **UNIQUE** (global) ; `NotBlank`, `Length(max: 120)`, `Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')` ; calculé depuis `name` s'il est vide (écouteur Doctrine, `AsciiSlugger`) |
| `description` | `description` | `string(255)` | oui | `Length(max: 255)` |
| `position` | `position` | `smallint` | non | défaut `0` ; `PositiveOrZero` ; ordre d'affichage entre catégories sœurs |
| `createdAt` / `updatedAt` | `created_at` / `updated_at` | `datetime_immutable` | non | — |

Relations : `children` (`OneToMany` inverse, `mappedBy: 'parent'`, `#[ORM\OrderBy(['position' => 'ASC', 'name' => 'ASC'])]`) ; `products` (`OneToMany` inverse, `mappedBy: 'category'`, `fetch: 'EXTRA_LAZY'`).

Index : `UNIQUE (slug)` ; `INDEX idx_category_parent_position (parent_id, position)`.

Règles d'intégrité (validées par un `#[Assert\Callback]`, et `setParent()` lève une `\InvalidArgumentException` pour les deux premières) :
1. Le parent d'une catégorie doit être une racine (profondeur maximale 2).
2. Une catégorie ne peut pas être son propre parent.
3. Une catégorie qui a des enfants ne peut pas devenir sous-catégorie.
4. Une sous-catégorie qui contient des produits ne peut pas redevenir racine.

**Suppression :** refusée par la base (`RESTRICT`) tant que la catégorie a des sous-catégories ou des produits. Il faut d'abord déplacer ou supprimer son contenu (message explicite à prévoir dans EasyAdmin, étape 11).

Arborescence de démo indicative (étape 5) : Batteries > Batteries acoustiques, Batteries électroniques ; Percussions > Cajóns, Djembés, Congas et bongos ; Cymbales > Crash, Ride, Charleston (hi-hat), Splash et China ; Accessoires > Baguettes, Peaux, Housses et étuis, Pédales.

## `Product` — table `product`

| Propriété | Colonne | Type Doctrine | Null | Contraintes / validation |
| --- | --- | --- | --- | --- |
| `id` | `id` | `uuid` | non | PK, UUIDv7 (utilisé dans l'URL publique) |
| `category` | `category_id` | `ManyToOne` → `Category` | non | FK `ON DELETE RESTRICT` ; `NotNull` ; doit être une **sous-catégorie** (`Assert\Callback`) |
| `name` | `name` | `string(150)` | non | `NotBlank`, `Length(max: 150)` |
| `description` | `description` | `text` | oui | `Length(max: 10000)` |
| `priceInCents` | `price_in_cents` | `integer`, `unsigned` | non | `NotNull`, `Positive` (prix > 0) |
| `stock` | `stock` | `integer`, `unsigned` | non | défaut `0` ; `PositiveOrZero` |
| `imageFilename` | `image_filename` | `string(255)` | oui | nom de fichier seul (géré par Vich, mapping `products`) |
| `imageFile` | — | **non persisté** | — | `#[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]` ; `Image(maxSize: '2M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'])` |
| `brand` | `brand` | `string(100)` | oui | marque (Pearl, Zildjian, Meinl…) ; `Length(max: 100)` ; texte libre, pas d'entité dédiée |
| `isActive` | `is_active` | `boolean` | non | défaut `true` ; un produit inactif disparaît du catalogue sans être supprimé |
| `createdAt` / `updatedAt` | `created_at` / `updated_at` | `datetime_immutable` | non | `updatedAt` aussi modifié par `setImageFile()` (sinon Doctrine ne détecte pas le changement et Vich n'enregistre pas le fichier) |

Index : index sur `category_id` créé automatiquement par la FK (`IDX_D34A04AD12469DE2`) ; `INDEX idx_product_brand (brand)` pour le filtre catalogue par marque ; `INDEX idx_product_active_created (is_active, created_at)` pour la liste du catalogue.

Stock : modifié uniquement par `decreaseStock(int $quantity)` (lève `App\Exception\InsufficientStockException` si le stock est insuffisant) et `increaseStock(int $quantity)`. La colonne `UNSIGNED` empêche en plus tout stock négatif au niveau SQL.

**Suppression :** autorisée par la base (les lignes de commande passent `product_id` à `NULL` et conservent leur snapshot), mais **la désactivation (`isActive = false`) est la pratique recommandée** : voir ADR 0001 (fichiers images conservés).

## `Order` — table `customer_order`

| Propriété | Colonne | Type Doctrine | Null | Contraintes / validation |
| --- | --- | --- | --- | --- |
| `id` | `id` | `uuid` | non | PK, UUIDv7 |
| `customer` | `customer_id` | `ManyToOne` → `User` | non | FK `ON DELETE RESTRICT` |
| `reference` | `reference` | `string(20)` | non | **UNIQUE** ; format `CMD-AAAAMMJJ-XXXXXX` (6 caractères base32 Crockford aléatoires), généré dans le constructeur ; référence lisible pour le client, l'email et le back-office |
| `status` | `status` | `string(20)`, `enumType: OrderStatus::class` | non | défaut `OrderStatus::Cart` ; **modifié uniquement par le workflow `order_process`** |
| `totalInCents` | `total_in_cents` | `integer`, `unsigned` | non | recalculé par l'entité à chaque ajout de ligne ; égal à la somme des lignes |
| `shippingRecipient` | `shipping_recipient` | `string(150)` | oui | snapshot de l'adresse de livraison (voir ci-dessous) |
| `shippingLine1` | `shipping_line1` | `string(255)` | oui | idem |
| `shippingLine2` | `shipping_line2` | `string(255)` | oui | idem, facultatif même hors `cart` |
| `shippingPostalCode` | `shipping_postal_code` | `string(20)` | oui | idem |
| `shippingCity` | `shipping_city` | `string(100)` | oui | idem |
| `shippingCountry` | `shipping_country` | `string(2)`, `fixed: true` | oui | idem ; code ISO 3166-1 alpha-2 en majuscules |
| `shippingPhone` | `shipping_phone` | `string(30)` | oui | idem, facultatif même hors `cart` |
| `paidAt` | `paid_at` | `datetime_immutable` | oui | renseigné par `OrderPaidStockSubscriber` (`completed.pay`, priorité 100) via `markPaidAt()` |
| `shippedAt` | `shipped_at` | `datetime_immutable` | oui | renseigné par `OrderTransitionTimestampSubscriber` (`completed.ship`) via `markShippedAt()` ; migration `Version20261209235748` |
| `refundedAt` | `refunded_at` | `datetime_immutable` | oui | renseigné par `OrderTransitionTimestampSubscriber` (`completed.refund`) via `markRefundedAt()` ; migration `Version20261209235748` |
| `createdAt` / `updatedAt` | `created_at` / `updated_at` | `datetime_immutable` | non | — |

Relations : `items` (`OneToMany` → `OrderItem`, `mappedBy: 'order'`, `cascade: ['persist']`, `orphanRemoval: true`).

Index : `UNIQUE (reference)` ; `INDEX idx_order_status (status)` ; `INDEX idx_order_customer_created (customer_id, created_at)` (historique « Mes commandes »).

Accès au statut :
- `getStatus(): OrderStatus` — lecture pour le code métier et Twig ;
- `getMarking(): OrderStatus` et `setMarking(OrderStatus $marking, array $context = []): void` — **réservés au marking store du workflow** (`marking_store: { type: method, property: marking }`) ;
- **aucune méthode `setStatus()`.**

### Adresse de livraison (snapshot)

Saisie au checkout et **copiée sur la commande** (pas de carnet d'adresses sur `User` pour l'instant). Modélisation : **colonnes à plat `shipping_*` sur `customer_order`**, toutes nullables en base, exposées par l'objet valeur non mappé `App\ValueObject\ShippingAddress` (`final readonly class`).

| Champ de `ShippingAddress` | Obligatoire | Validation |
| --- | --- | --- |
| `recipient` (nom complet) | oui | `NotBlank`, `Length(max: 150)` |
| `line1` | oui | `NotBlank`, `Length(max: 255)` |
| `line2` | non | `Length(max: 255)` |
| `postalCode` | oui | `NotBlank`, `Length(max: 20)`, `Regex('/^[A-Za-z0-9][A-Za-z0-9 -]{1,18}[A-Za-z0-9]$/')` |
| `city` | oui | `NotBlank`, `Length(max: 100)` |
| `country` | oui | `NotBlank`, `Country` (alpha-2), normalisé en majuscules |
| `phone` | non | `Length(max: 30)`, `Regex('/^\+?[0-9 ().-]{6,30}$/')` |

Règle de cycle de vie :
- `Order::setShippingAddress(ShippingAddress $address): void` n'est autorisée qu'à l'état `cart` (sinon `\LogicException`) ; `getShippingAddress(): ?ShippingAddress` reconstruit l'objet (ou `null` si aucune adresse) ; `hasShippingAddress(): bool`.
- L'adresse devient **obligatoire à partir de `pending_payment`** : contrôlée par une **garde du workflow** sur la transition `checkout` (étape 9 : `GuardEvent` sur `workflow.order_process.guard.checkout`, qui bloque si `hasShippingAddress()` est faux ou si la commande n'a aucune ligne). Une fois sortie de `cart`, l'adresse est figée comme les lignes.

Les lignes ne s'ajoutent que via `addProduct(Product $product, int $quantity): OrderItem`, autorisé seulement à l'état `cart` (sinon `\LogicException`).

### Enum `App\Enum\OrderStatus` (`string`)

| Cas | Valeur stockée | Signification |
| --- | --- | --- |
| `Cart` | `cart` | Commande en construction (lignes modifiables) |
| `PendingPayment` | `pending_payment` | Validée, en attente de paiement (lignes figées) |
| `Paid` | `paid` | Payée (stock décrémenté, email envoyé) |
| `Shipped` | `shipped` | Expédiée (simulé) |
| `Cancelled` | `cancelled` | Annulée / abandonnée |
| `Refunded` | `refunded` | Remboursée (simulé) |

Transitions : `checkout`, `pay`, `ship`, `cancel`, `refund` (`config/packages/workflow.yaml`, voir [ADR 0003](decisions/0003-commande-workflow.md)).

## `OrderItem` — table `order_item`

Entité **immuable** : `#[ORM\Entity(readOnly: true)]`, propriétés de snapshot en `private readonly`, aucun setter. Créée uniquement par `Order::addProduct()`.

| Propriété | Colonne | Type Doctrine | Null | Contraintes / validation |
| --- | --- | --- | --- | --- |
| `id` | `id` | `integer` | non | PK auto-incrémentée |
| `order` | `order_id` | `ManyToOne` → `Order` (`inversedBy: 'items'`) | non | FK `ON DELETE CASCADE` |
| `product` | `product_id` | `ManyToOne` → `Product` | oui | FK `ON DELETE SET NULL` ; lien informatif uniquement (« revoir le produit ») ; la décrémentation du stock porte sur les produits au moment du paiement, pas sur ce lien |
| `productName` | `product_name` | `string(150)` | non | **snapshot** de `Product::name` |
| `productImage` | `product_image` | `string(255)` | oui | **snapshot** de `Product::imageFilename` |
| `unitPriceInCents` | `unit_price_in_cents` | `integer`, `unsigned` | non | **snapshot** de `Product::priceInCents` |
| `quantity` | `quantity` | `integer`, `unsigned` | non | `Positive` ; vérifiée dans le constructeur (`\InvalidArgumentException` si < 1) |

Méthode calculée (non persistée) : `getLineTotalInCents(): int` = `unitPriceInCents * quantity`.

Index : `INDEX (order_id)`, `INDEX (product_id)` (créés par les FK).

## Récapitulatif des clés étrangères

| Table.colonne | Référence | `ON DELETE` | Justification |
| --- | --- | --- | --- |
| `category.parent_id` | `category.id` | `RESTRICT` | pas de suppression en cascade d'un arbre |
| `product.category_id` | `category.id` | `RESTRICT` | pas de produit orphelin |
| `customer_order.customer_id` | `app_user.id` | `RESTRICT` | historique comptable conservé |
| `order_item.order_id` | `customer_order.id` | `CASCADE` | une ligne n'existe pas sans sa commande |
| `order_item.product_id` | `product.id` | `SET NULL` | le snapshot suffit à l'historique |

## Points ouverts

- Traduction des données (noms et descriptions de catégories et de produits en anglais, néerlandais, espagnol) : stratégie à décider à l'étape Traduction.
- Pays livrés : résolu à l'étape 9. Enum `App\Enum\ShippingCountry` (BE, FR, NL, ES) ; le code postal est contrôlé par pays, la garde `checkout` refuse les autres pays (ADR 0003, décision 9).
- Expiration automatique des commandes `pending_payment` abandonnées : non implémentée (ADR 0003).
