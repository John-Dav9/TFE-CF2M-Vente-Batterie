# ADR 0002 — Panier en session et composants Symfony UX Live

- **Date :** 2026-12-09
- **Statut :** acceptée
- **Étape :** 8 (panier)
- **Liens :** [ADR 0001](0001-modele-de-donnees.md) (modèle de données, `Order` à l'état `cart`)

## Contexte

Le cahier des charges (CLAUDE.md §4.2) impose un panier géré par `App\Service\CartService`, stocké en session via `RequestStack::getSession()` sous la forme de paires `[productUuid => quantity]`, et une interface entièrement en composants Live (`CartLiveComponent`, `AddToCartButtonComponent`) sans `fetch()` manuel.

Données d'entrée vérifiées :

- `Product` : UUIDv7, `priceInCents` (`int`), `stock` (`int`, ≥ 0), `isActive`, `isAvailable()` (= actif et stock > 0) ; `ProductRepository::findActiveByIds()` existe déjà.
- Sécurité : pare-feu `main` en `lazy`, `session_fixation_strategy` par défaut (`migrate` : nouvel identifiant de session, **attributs conservés**), `logout.invalidate_session` par défaut (`true` : session détruite). CSRF *stateless* pour `submit`, `authenticate`, `logout`.
- Live Component 3.8 : les requêtes vers `/_components/…` ne sont acceptées que si elles portent `X-Requested-With: XMLHttpRequest` et `Accept: application/vnd.live-component+html` (en-tête non « CORS-safelisted » : une requête intersite déclenche un *preflight* auquel l'application ne répond pas). Aucun jeton CSRF n'est utilisé par les actions Live ; ce contrôle est **désactivé en environnement de test** (`testMode`). Les `LiveProp` non modifiables sont protégées par une somme de contrôle signée avec `kernel.secret`.
- Turbo Drive est actif (`turbo-core`).

## Décisions

### 1. Le panier reste en session, distinct de l'entité `Order`

- Aucun `Order` n'est créé pendant la navigation. Le panier est une donnée de session, sans écriture en base.
- L'étape 9 transformera le panier en commande au checkout (création de l'`Order`, `addProduct()` pour chaque ligne = snapshot, adresse, transition `checkout`, dans une transaction), puis videra le panier de session. La place `cart` du workflow ne sert alors qu'à l'assemblage de la commande ; la forme exacte (commande persistée en `cart` pendant la saisie de l'adresse ou créée d'un bloc) relève de l'ADR de l'étape 9.
- Le panier **ne réserve pas de stock** : la disponibilité est revérifiée au checkout (étape 9) et la décrémentation atomique reste prévue à l'étape 10.

### 2. Stockage et clé de session

- Clé de session unique : `app_cart` (constante `CartService::SESSION_KEY`).
- Valeur : `array<string, int>`, clé = UUID au format RFC 4122 minuscule (`Uuid::fromString($id)->toRfc4122()`), valeur = quantité entière ≥ 1. L'ordre d'insertion est l'ordre d'affichage.
- Toute entrée d'ID est normalisée : chaîne non conforme (`Uuid::isValid()` faux) → refus. Les données relues en session sont revalidées (structure, UUID, entier dans les bornes) et les entrées invalides ignorées.
- **Pas de démarrage de session en lecture** : si aucune session n'existe encore (`!$request->hasPreviousSession()` et session non démarrée), les lectures (`countItems()`, `getCart()`) renvoient un panier vide sans démarrer de session. Un visiteur qui n'a rien ajouté ne reçoit donc pas de cookie de session et les pages du catalogue ne deviennent pas `private` à cause du compteur d'en-tête.

### 3. API de `CartService`

| Méthode | Rôle |
|---|---|
| `add(string\|Uuid $productId, int $quantity = 1): int` | Ajoute (cumule) ; renvoie la quantité effective de la ligne après plafonnement. |
| `setQuantity(string\|Uuid $productId, int $quantity): int` | Fixe la quantité ; `0` supprime la ligne ; renvoie la quantité effective. |
| `remove(string\|Uuid $productId): void` | Supprime la ligne (sans effet si absente ou si l'ID est invalide). |
| `clear(): void` | Vide le panier (supprime la clé de session). |
| `countItems(): int` | Somme des quantités, **lue en session seule**, sans requête (compteur d'en-tête). |
| `getCart(): Cart` | Panier rapproché du catalogue : produits hydratés en une requête (`findActiveByIds`), corrections appliquées et réécrites en session, prix courants. |

Objets de lecture (namespace `App\Cart`, `final readonly class`) :

- `CartLine` : `product` (`Product`), `quantity`, `maxQuantity`, `unitPriceInCents`, `lineTotalInCents` (= prix × quantité, `int`).
- `Cart` : `lines` (`list<CartLine>`), `notices` (`list<string>`, corrections appliquées), `getTotalQuantity()`, `getSubtotalInCents()`, `isEmpty()`.

Aucun `float` ; le sous-total est une somme d'entiers. Pas de frais de port ni de taxe à cette étape.

### 4. Règles métier

- **Bornes de quantité** : minimum 1 ; plafond par ligne = `min(CartService::MAX_QUANTITY_PER_LINE, stock)` avec `MAX_QUANTITY_PER_LINE = 10`. Au-delà : **plafonnement silencieux côté service**, quantité effective renvoyée, et message affiché par le composant (« Quantité limitée à N »).
- **Nombre de lignes** : au plus `CartService::MAX_LINES = 30` produits distincts (borne la taille de la session) ; au-delà, exception.
- **Exceptions métier** (`App\Exception\CartException`, message en français affichable) pour les demandes explicites impossibles : UUID invalide, produit inconnu ou inactif, produit en rupture (stock 0), quantité négative (ou < 1 pour `add`), panier plein. Le composant les intercepte et affiche le message ; elles ne remontent jamais en 500.
- **Corrections silencieuses** lors de `getCart()` : produit supprimé, désactivé ou en rupture → ligne retirée ; quantité supérieure au nouveau plafond → ramenée au plafond. Chaque correction produit une entrée de `Cart::notices` (« « X » n'est plus disponible et a été retiré de votre panier. »), affichée **dans** le composant (pas de message Flash : un rendu Live ne réaffiche pas les Flash du gabarit de base).
- **Prix** : le panier affiche toujours le prix courant du produit. Le figement du prix se fait à la création de la commande (`OrderItem`, étape 9).
- Le compteur d'en-tête (`countItems()`) peut compter brièvement une ligne devenue indisponible jusqu'au prochain `getCart()` : écart accepté au profit d'un en-tête sans requête SQL.

### 5. Panier anonyme, connexion, déconnexion

- **Panier anonyme autorisé** ; la connexion ne sera exigée qu'au checkout (étape 9).
- **Connexion** : la stratégie `migrate` (par défaut, à ne pas modifier) conserve le panier. Le panier du visiteur devient celui du client connecté ; aucun panier n'est persisté par compte, donc pas de fusion à gérer.
- **Déconnexion** : la session est invalidée, le panier est perdu. Accepté (confidentialité sur un poste partagé, cohérent avec un panier non persisté).

### 6. Composants Live

Classes dans `App\Twig\Components`, gabarits dans `templates/components/` ; noms de composant = nom court de la classe (pas d'alias), conformes à CLAUDE.md.

- **`AddToCartButtonComponent`** (fiche produit, emplacement `.cart-slot`) :
  - `#[LiveProp] public Product $product` (non modifiable, hydraté par identifiant, protégé par la somme de contrôle) ;
  - `#[LiveProp(writable: true)] public int $quantity = 1` (sélecteur 1 à `min(10, stock)`) : **seule** donnée modifiable côté client, toujours revalidée et plafonnée par `CartService` ;
  - `#[LiveAction] add()` : appelle `CartService::add()`, intercepte `CartException`, renseigne un message (propriété publique non `LiveProp`, recalculée à chaque requête), émet `cart:updated`, remet `quantity` à 1 ;
  - bouton désactivé et sélecteur masqué si `!product.available` ; lien « Voir mon panier ».
- **`CartLiveComponent`** (page `/panier`) : aucune `LiveProp` (l'état est en session) ; `getCart()` mis en cache par rendu (`computed.cart`) ; actions `increment`, `decrement`, `remove` avec `#[LiveArg] string $productId`, et `clear` ; chaque action intercepte `CartException` et émet `cart:updated`. Aucun prix ni total ne transite du client vers le serveur.
- **`CartCounterComponent`** (en-tête du gabarit de base) : lien vers `app_cart` affichant `countItems()` ; méthode `#[LiveListener('cart:updated')]` vide qui provoque le nouveau rendu.
- Communication uniquement par `emit('cart:updated')` (`ComponentToolsTrait`) ; aucun `fetch()`, aucun contrôleur Stimulus maison.
- **Cartes du catalogue** : pas de bouton à cette étape (la carte entière est un lien `<a>`, un bouton imbriqué serait du HTML invalide). Amélioration possible plus tard en sortant le bouton du lien.

### 7. Sécurité des actions Live

- Protection intersite assurée par la vérification d'en-têtes de Live Component (voir Contexte) ; **pas de jeton CSRF** à ajouter, aucune interaction avec la configuration CSRF *stateless*. Condition : ne jamais ouvrir de CORS sur `/_components` (aucun bundle CORS installé ; à garder ainsi).
- Arguments : `productId` en `string`, validé par `CartService` (UUID) ; quantités converties en `int` par Live et bornées par le service.
- Aucune limitation de débit dédiée : les bornes (`MAX_LINES`, `MAX_QUANTITY_PER_LINE`) limitent la taille de la session, et rien n'est écrit en base. À réévaluer par `auditeur-securite`.
- Le contrôleur `CartController` (`GET /panier`, route `app_cart`) se limite au rendu du gabarit ; pas d'accès restreint.

### 8. Sans JavaScript et Turbo

- **Sans JavaScript** : la page `/panier` reste lisible (rendu serveur complet), mais les boutons sont inopérants. Dégradé accepté pour un démonstrateur qui dépend déjà de Stimulus et Turbo.
- **Turbo Drive** : le compteur d'en-tête est rendu par le serveur à chaque visite et mis à jour par `cart:updated` sur la page courante. Un retour arrière (visite de restauration depuis le cache Turbo) peut montrer un compteur périmé jusqu'à la visite suivante : écart cosmétique accepté. La page `/panier` est exclue du cache Turbo (`<meta name="turbo-cache-control" content="no-cache">`).

## Alternatives écartées

- **Panier persisté en base (`Order` à l'état `cart` dès le premier ajout)** : écritures en base à chaque clic, commandes orphelines à nettoyer, gestion des paniers anonymes et de leur fusion à la connexion ; contraire à CLAUDE.md §4.2.
- **Stocker produit, prix ou nom en session** : données dupliquées et périmées ; seule la paire UUID / quantité est conservée.
- **Plafond par le stock seul** : un client pourrait bloquer virtuellement tout un stock dans son affichage ; un plafond fixe de 10 par ligne est plus lisible.
- **Exceptions pour tout dépassement de quantité** : un plafonnement avec message est plus agréable qu'un refus ; les exceptions sont réservées aux demandes impossibles.
- **Messages Flash depuis les actions Live** : ils ne s'afficheraient qu'au chargement de page suivant ; messages intégrés au composant.
- **Compteur calculé par `getCart()`** : une requête SQL et une réécriture éventuelle de session à chaque page ; `countItems()` lit la session seule.
- **`data-turbo-permanent` sur le compteur** : resterait figé après une déconnexion (session invalidée) parce que Turbo conserverait l'ancien élément.
- **`#[LiveProp(writable: true)]` sur des lignes ou montants du panier** : le client pourrait proposer des valeurs ; l'état vient exclusivement de la session.
- **Repli sans JavaScript (formulaires POST classiques)** : double chemin de code et jetons CSRF supplémentaires pour un bénéfice faible ici.
- **Conservation du panier à la déconnexion** (stratégie `invalidate_session: false` ou recopie) : fuite possible du contenu sur un poste partagé.

## Conséquences

- `dev-symfony` crée `CartService`, `Cart`, `CartLine`, `CartException`, les trois composants et leurs gabarits, `CartController`, `templates/cart/index.html.twig`, et modifie `base.html.twig` (compteur, bloc de métadonnées) et `catalogue/show.html.twig` (bouton). Aucune migration.
- `testeur` couvre le service (session simulée), les composants (`InteractsWithLiveComponents`) et la page `/panier`. Le contrôle d'en-têtes de Live Component n'étant pas actif en test, il est vérifié manuellement (ou par `auditeur-securite`).
- L'étape 9 consomme `CartService::getCart()` (lignes rapprochées) pour créer la commande, puis appelle `clear()`.

## Points ouverts

- Bouton d'ajout sur les cartes du catalogue (refonte du gabarit de carte) : plus tard.
- Traduction des messages du panier : avec l'étape Traduction.
