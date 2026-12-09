# ADR 0003 — Commande et workflow `order_process`

- **Date :** 2026-12-09
- **Statut :** acceptée
- **Étape :** 9 (commande et workflow)
- **Liens :** [ADR 0001](0001-modele-de-donnees.md) (entités `Order` / `OrderItem`, marking store), [ADR 0002](0002-panier.md) (panier en session)

## Contexte

Le panier vit en session (ADR 0002) ; l'entité `Order` (ADR 0001) existe déjà avec ses lignes figées (`Order::addProduct()`, autorisé seulement à l'état `cart`), son adresse de livraison à plat (`setShippingAddress()`, idem), son statut `OrderStatus` écrit par `setMarking()` réservé au workflow, et un test d'architecture interdisant `->setMarking(` et `setStatus(` dans `src/`. `config/packages/workflow.yaml` vaut encore `workflows: null`.

Vérifications faites dans `vendor/` (Symfony 7.4) :

- `MethodMarkingStore` en `single_state` lit une `BackedEnum` (il en prend `->value`) et, à l'écriture, convertit la place par `$type::from()` quand le premier paramètre de `setMarking()` est typé par une `BackedEnum`. La signature actuelle `setMarking(OrderStatus $marking, array $context = [])` convient **sans adaptation**.
- Le service est injectable par `#[Target('order_process')] WorkflowInterface $orderProcess` (alias enregistré par `registerAliasForArgument`).
- Sessions : gestionnaire natif par fichiers (`session: true`), qui **verrouille** la session pendant la requête : deux requêtes concurrentes d'une même session sont sérialisées.
- `wrapInTransaction()` (ORM 3) **ferme l'EntityManager** si une exception traverse la fonction.
- L'attribut `#[IsCsrfTokenValid]` lève une `InvalidCsrfTokenException` (exception d'authentification) : pour un utilisateur connecté, elle se traduit par une redirection vers la connexion, pas par un 403.

Décisions utilisateur (2026-12-09) : **pays livrés BE, FR, NL, ES** (liste fermée, validée côté serveur, libellés français) ; **vérification d'email reportée** (non exigée au checkout).

## Décisions

### 1. Workflow `order_process`

```yaml
framework:
    workflows:
        order_process:
            type: state_machine
            audit_trail:
                enabled: '%kernel.debug%'
            marking_store:
                type: method
                property: marking
            supports:
                - App\Entity\Order
            initial_marking: cart
            places: [cart, pending_payment, paid, shipped, cancelled, refunded]
            transitions:
                checkout: { from: cart,               to: pending_payment }
                pay:      { from: pending_payment,    to: paid }
                ship:     { from: paid,               to: shipped }
                cancel:   { from: pending_payment,    to: cancelled }
                refund:   { from: [paid, shipped],    to: refunded }
```

- Places écrites en chaînes (lisibles dans `workflow:dump`) ; un test vérifie qu'elles correspondent exactement aux cas de `OrderStatus`.
- `events_to_dispatch` non renseigné : **tous les événements** sont émis (l'étape 10 écoute `workflow.order_process.completed.pay`).
- **`cancel` depuis `pending_payment` seulement** : une commande n'est jamais persistée à l'état `cart` (décision 2), la transition `cart → cancelled` serait morte. Une commande payée ne s'annule pas : elle se rembourse (`refund`).
- L'échec de paiement (étape 10) ne déclenche **aucune** transition : la commande reste en `pending_payment` et peut être repayée ou annulée.

### 2. Gardes : un subscriber de `GuardEvent`, pas d'expressions

`App\EventSubscriber\OrderCheckoutGuardSubscriber` écoute `workflow.order_process.guard.checkout` et ajoute un `TransitionBlocker` (message français, code constant) si :

- la commande n'a aucune ligne ;
- l'adresse de livraison est absente (`!hasShippingAddress()`) ;
- le pays n'appartient pas à `ShippingCountry` (invariant redondant avec le formulaire, mais garanti au niveau du domaine) ;
- le total est nul.

**Pas de garde « client propriétaire » dans le workflow** : l'autorisation relève de la sécurité (`OrderVoter`, décision 6) ; une garde liée à l'utilisateur connecté casserait les transitions déclenchées sans utilisateur (webhook Stripe de l'étape 10, commandes console, back-office). Le client est par construction non nul (`Order::__construct(User)`), et `CheckoutService` crée toujours la commande pour l'utilisateur connecté. Les gardes de `pay`, `ship`, `refund` relèvent des étapes 10 et 11.

### 3. Création de la commande : d'un bloc à la validation

- Aucun `Order` n'est écrit pendant la saisie de l'adresse. À la soumission valide, `App\Service\CheckoutService::placeOrder(User, ShippingAddress, string $cartFingerprint): Order` :
  1. relit le panier (`CartService::getCart()`) ; panier vide → `CheckoutException::emptyCart()` ; corrections (`notices` non vides), empreinte différente de celle affichée ou quantité supérieure au stock → `CheckoutException::cartChanged()` ;
  2. construit en mémoire `new Order($customer)`, `addProduct()` pour chaque ligne (**snapshot** nom / image / prix courant), `setShippingAddress()` ;
  3. vérifie `$orderProcess->can($order, 'checkout')` **avant** la transaction (messages des `TransitionBlocker` → `CheckoutException`) : aucune exception métier ne traverse `wrapInTransaction()` (qui fermerait l'EntityManager) ;
  4. `wrapInTransaction()` : `persist($order)` puis `apply($order, 'checkout')` (le flush est fait par `wrapInTransaction`) ; les écouteurs éventuels de la transition s'exécutent dans la même transaction ; la base ne voit jamais l'état `cart` ;
  5. **après validation de la transaction**, `CartService::clear()`.
- **Stock vérifié sans réservation** (plafonnement de `getCart()` + contrôle explicite) ; la décrémentation atomique reste à l'étape 10.
- **Empreinte du panier** (`Cart::fingerprint()`, hachage des triplets UUID / quantité / prix unitaire) transmise dans un champ caché : si les prix ou quantités ont changé entre l'affichage et la soumission, le client revoit le récapitulatif au lieu de commander à un montant non vu.

### 4. Vidage du panier : après le checkout

Le panier est vidé dès que la commande existe en `pending_payment`. La commande devient la source de vérité (prix figés) ; le paiement, l'échec de paiement et l'abandon portent sur cette commande. Vider après le paiement permettrait de repasser commande avec le même panier et de créer des doublons.

Conséquence pour l'étape 10 : « Simuler Échec … retour au checkout » doit s'entendre comme un **retour à la page de la commande / du paiement** (le panier est déjà vide), avec message Flash.

### 5. Double soumission et commandes abandonnées

- Les requêtes d'une même session sont sérialisées par le verrou de session : la seconde soumission trouve un panier vide.
- Sur `emptyCart` en POST, si le client possède une commande `pending_payment` créée depuis moins de 5 minutes (`CheckoutService::findJustPlacedOrder()`, horloge `ClockInterface`), il est redirigé vers elle (« Votre commande … est déjà enregistrée ») au lieu du message « panier vide » (cas du double clic, où le navigateur affiche la réponse de la seconde requête).
- Plusieurs commandes `pending_payment` peuvent coexister pour un client : aucun stock n'est réservé, elles sont sans effet. Le client peut les annuler (décision 7). **Aucune annulation automatique** à l'étape 9 ; une expiration planifiée est un point ouvert.

### 6. Parcours, routes et autorisations

| Route | Chemin | Méthodes | Rôle |
|---|---|---|---|
| `app_checkout` | `/commande` | GET, POST | Récapitulatif + formulaire d'adresse ; POST → `placeOrder()` |
| `app_account_orders` | `/compte/commandes` | GET | « Mes commandes » |
| `app_account_order_show` | `/compte/commandes/{id}` (UUID) | GET | Détail d'une commande |
| `app_account_order_cancel` | `/compte/commandes/{id}/annuler` (UUID) | POST | Transition `cancel` |

- Connexion obligatoire : règle `access_control` `^/commande` → `ROLE_USER`, plus `#[IsGranted('ROLE_USER')]` sur les contrôleurs (même défense en profondeur que `/compte`). Un anonyme est redirigé vers la connexion ; le pare-feu mémorise la cible (GET) et y revient après connexion (`always_use_default_target_path: false`, déjà en place). Vérification d'email non exigée.
- URL de commande par **UUIDv7** (pas par référence lisible, 30 bits aléatoires seulement).
- `App\Security\Voter\OrderVoter` : `ORDER_VIEW` (client de la commande = utilisateur connecté) et `ORDER_CANCEL` (`ORDER_VIEW` et `can($order, 'cancel')`, pour l'affichage du bouton). La commande d'un autre client répond **404** (`#[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: 404)]`) : on ne révèle pas son existence. Pas d'accès administrateur par ces pages (back-office à l'étape 11).
- Après le checkout : redirection 303 vers `app_account_order_show` avec message Flash « Commande … enregistrée, en attente de paiement ». La page affiche un encart « Paiement disponible prochainement » ; l'étape 10 remplacera la cible de redirection et l'encart par la page de paiement factice. **Aucune route de paiement n'est créée à l'étape 9.**
- Bouton « Commander » : simple lien `<a class="btn btn--cta">` vers `app_checkout` dans la branche « panier non vide » de `CartLiveComponent` (navigation GET, pas une `LiveAction`).

### 7. Annulation par le client

Autorisée pour une commande `pending_payment` depuis son détail (formulaire POST, bouton « Annuler la commande »). `App\Service\OrderService::cancel(Order)` : contrôle rapide `can()`, puis dans `wrapInTransaction()` relecture verrouillée (`refresh($order, LockMode::PESSIMISTIC_WRITE)`), nouveau contrôle `can()`, `apply($order, 'cancel')`. Ce service sera réutilisé tel quel par « Simuler Abandon » (étape 10), qui n'élargit donc pas son périmètre. Annulation impossible (déjà payée, déjà annulée) → `OrderTransitionException`, message Flash, redirection vers le détail.

### 8. Formulaire Symfony plutôt que `#[MapRequestPayload]`

- Formulaire `CheckoutAddressType` (`csrf_token_id: submit`, jeton *stateless* existant) adossé au DTO **mutable** `App\Dto\CheckoutAddressData`, converti en `ShippingAddress` (`toShippingAddress()`). Même schéma que l'inscription (`RegistrationData`).
- `#[MapRequestPayload]` est conçu pour des API : en cas d'erreur il lève une 422 sans réaffichage du formulaire, sans erreurs par champ, sans valeurs reprises, et le CSRF devrait être vérifié à part. Un DTO `readonly` ne peut pas être hydraté par le composant Form (écriture propriété par propriété) : l'écart à la règle « DTO `readonly` » de CLAUDE.md §5 est limité aux DTO de formulaire HTML, comme pour l'inscription.
- Annulation : formulaire écrit à la main (`csrf_token('submit')`), contrôlé par `isCsrfTokenValid('submit', …)` dans le contrôleur ; jeton invalide → `AccessDeniedHttpException` (403). `#[IsCsrfTokenValid]` est écarté parce qu'il redirige vers la connexion (voir Contexte).

### 9. Pays livrés et adresse

- `App\Enum\ShippingCountry: string` : `BE`, `FR`, `NL`, `ES`, avec `label()` (« Belgique », « France », « Pays-Bas », « Espagne ») et `postalCodePattern()` (BE `^\d{4}$`, FR et ES `^\d{5}$`, NL `^\d{4} ?[A-Za-z]{2}$`, mis en majuscules par `toShippingAddress()`). Champ `EnumType` sans valeur présélectionnée.
- Destinataire prérempli avec « prénom nom » de l'utilisateur ; téléphone facultatif (même motif que `ShippingAddress`) ; longueurs alignées sur les colonnes.
- `ShippingAddress` reste inchangé (`Assert\Country` générique) : la liste fermée est portée par le formulaire **et** par la garde du workflow.

### 10. Schéma

Aucune migration : `customer_order` (statut, total, colonnes `shipping_*`, index `customer_id, created_at` pour « Mes commandes ») et `order_item` suffisent. Pas de colonne de version : le verrou pessimiste couvre les transitions concurrentes.

## Alternatives écartées

- **Commande persistée en `cart` pendant la saisie de l'adresse** : commandes orphelines, double source de vérité avec la session, synchronisation panier / commande à chaque retour en arrière.
- **Vider le panier après le paiement** : doublons de commandes, panier et commande divergents.
- **Annulation automatique des anciennes `pending_payment` au checkout** : surprenant avec plusieurs onglets et concurrent d'un paiement en cours ; sans utilité puisqu'aucun stock n'est réservé.
- **Gardes en expressions YAML** : messages génériques en anglais, pas de test unitaire simple ; l'expression sur `user` dépend d'un jeton de sécurité.
- **Garde « propriétaire » dans le workflow** : mélange autorisation et domaine, bloque les transitions sans utilisateur (webhook, console).
- **`cancel` depuis `cart`** : transition inatteignable.
- **`places: 'App\Enum\OrderStatus::*'`** (motif de classe accepté par la configuration) : moins lisible ; la liste explicite et un test d'équivalence suffisent.
- **Jeton anti-rejeu dédié (nonce en session)** : le verrou de session et le panier vidé suffisent pour un démonstrateur.
- **Réservation de stock au checkout** : demande une expiration et une libération ; reportée (la décrémentation se fait au paiement, étape 10).
- **Réponse 403 pour la commande d'autrui** : confirme l'existence de la ressource ; 404 préféré.
- **Route de paiement provisoire** : créerait une route à reprendre à l'étape 10.

## Conséquences

- `dev-symfony` : `workflow.yaml`, `ShippingCountry`, `CheckoutAddressData`, `CheckoutAddressType`, `CheckoutException`, `OrderTransitionException`, `Cart::fingerprint()`, `CheckoutService`, `OrderService`, `OrderCheckoutGuardSubscriber`, `OrderVoter`, `OrderRepository` (requêtes « Mes commandes » et commande récente), `CheckoutController`, `OrderController`, `AccountController` (dernières commandes), gabarits, règle `access_control`, lien « Commander ».
- `testeur` : configuration du workflow, garde, service (transaction, snapshot, empreinte, panier vide ou modifié), voter, parcours fonctionnels, `workflow:dump`.
- Étape 10 : `pay` (et sa garde éventuelle), décrémentation atomique du stock et `paidAt` dans le subscriber de `completed.pay`, redirection du checkout vers le paiement factice, réutilisation de `OrderService::cancel()` pour l'abandon.

## Points ouverts

- Expiration des commandes `pending_payment` abandonnées (commande planifiée ou `Scheduler`) : non traitée.
- Vérification d'email avant commande : reportée (décision utilisateur).
- Pagination de « Mes commandes » : non nécessaire au volume d'un démonstrateur.
- Préremplissage de l'adresse depuis la dernière commande : amélioration possible.
- Commandes de démonstration dans les fixtures : à créer avec le workflow quand `pay` existera (étape 10 ou 11).
- Traduction des libellés (pays, statuts, messages) : étape Traduction.
