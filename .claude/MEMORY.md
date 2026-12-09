# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-09** — Branche `feature/14-commande`. Étape 9 close : workflow `order_process` (ADR 0003), checkout transactionnel `/commande` (pays BE, FR, NL, ES), « Mes commandes » `/compte/commandes`, annulation, `OrderVoter`, `OrderFactory`. 328 tests verts. Prochaine étape : étape 10 (paiement factice, `PaymentGatewayInterface`, subscriber `completed.pay` : stock + email Mailpit ; agents `dev-symfony` → `testeur` → `auditeur-securite`).

## À faire

- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **batterie et percussions** (choix reporté depuis le `README.md`) (2026-12-03).
- Public cible : **passionnés de musique, de batterie et de percussions** (choix reporté depuis le `README.md`) (2026-12-03).
- Langues : **français** (langue principale) ; traduction ultérieure en **anglais, néerlandais, espagnol** (2026-12-03).
- Nommage des branches : `feature/NN-description` en minuscules (ex. `feature/06-symfony`) ; exception assumée : `Feature/05docker` conservée telle quelle (2026-12-03).
- Modèle de données (ADR 0001) : catégories avec sous-catégories, `Category` auto-référencée sur 2 niveaux maximum, clé entière, slug unique, `position` ; un produit se rattache uniquement à une sous-catégorie ; suppressions de catégorie en `RESTRICT` (2026-12-03).
- Clés : UUIDv7 affecté dans le constructeur (`BINARY(16)`) pour `User`, `Product`, `Order` ; entier auto-incrémenté pour `Category` et `OrderItem` ; tables `customer_order` et `app_user` ; référence lisible `CMD-AAAAMMJJ-XXXXXX` (ADR 0001, 2026-12-03).
- `OrderItem` immuable (`readOnly: true`, `readonly`, créée par `Order::addProduct()` à l'état `cart` seulement) ; `product_id` en `SET NULL` ; Vich `delete_on_update` / `delete_on_remove` à `false` pour garder les images des snapshots ; désactivation (`isActive`) préférée à la suppression de produit (ADR 0001, 2026-12-03).
- Statut de commande : `OrderStatus` (enum string) stocké dans `status`, écrit par le workflow via `marking_store: { type: method, property: marking }` (`getMarking()` / `setMarking()` réservés au workflow) ; aucune méthode `setStatus()` ; test d'architecture interdisant `->setMarking(` dans `src/` (ADR 0001, 2026-12-03).
- Commande : compte obligatoire (`customer` non nul) ; adresse de livraison saisie au checkout et copiée sur `customer_order` (colonnes `shipping_*` nullables + objet valeur `ShippingAddress`), modifiable seulement en `cart`, exigée par une garde du workflow sur `checkout` ; pas de carnet d'adresses ; `User` avec prénom / nom obligatoires ; `Product::brand` texte indexé, sans entité `Brand` (ADR 0001, 2026-12-03).
- Commandes dans le conteneur : toujours `docker compose exec -u app php ...` (sans `-u app`, exec tourne en root et crée des fichiers appartenant à root) (2026-12-03).
- `declare(strict_types=1);` : dérogation pour les fichiers régénérés par Flex (`config/bundles.php`, `config/preload.php`, `config/reference.php`) ; obligatoire partout ailleurs (2026-12-03).
- Recettes Flex `recipes-contrib` non autorisées : la configuration de Vich et Liip est écrite à la main (`config/bundles.php`, `config/packages/`, `config/routes/`) (2026-12-03).
- Base de test `app_test` : créée par `docker/database/init/01-test-db.sql` (monté dans `/docker-entrypoint-initdb.d`, droits de `app` limités à `app_test`) ; sur un volume déjà initialisé, appliquer le script à la main (2026-12-03).
- Données de démo : stories Foundry déterministes dans `src/Story/` (`AppStory` → `CatalogStory`, `UserStory`), images générées avec GD au chargement (aucune image téléchargée ni versionnée), `AppFixtures` réduite à l'appel de `AppStory` ; comptes `admin@demo.test` (ROLE_ADMIN) et clients `claire|thomas|amina@demo.test`, mot de passe factice `demo1234` (2026-12-07).
- Purge des fixtures : purger dev/test suspendant `FOREIGN_KEY_CHECKS` (décoration du purger du bundle) à cause de la FK auto-référencée `category.parent_id` ; `--purge-with-truncate` inutilisable (2026-12-07).
- Miniatures : nginx `location ^~ /media/cache/` vers Symfony ; WebP natif Liip (`webp.generate: true`, pas de `format` dans les filter sets) ; dans Twig : `('uploads/products/' ~ imageFilename)|imagine_filter('product_thumb')` (2026-12-07).
- Fin de chaque étape : la session principale fournit toujours, en plus du message de commit, le bloc complet de commandes pour mettre en ligne et tout synchroniser (commit, push, pull request, mise à jour de `main` après fusion, nettoyage des branches, nouvelle branche, synchronisation de l'environnement Docker)) ; **ne jamais supprimer la branche distante avant la fusion** (sa suppression ferme la PR sans fusion, incident PR #6 du 2026-12-07) : fusionner d'abord (`gh pr merge --merge --delete-branch` ou sur GitHub), vérifier `gh pr view --json state` = `MERGED`, puis seulement mettre à jour `main` et nettoyer (2026-12-07).
- Catalogue : routes `app_home`, `app_catalogue`, `app_catalogue_category`, `app_product_show` ; pagination sans dépendance (`Doctrine Paginator` → `App\Catalogue\ProductPage`) ; paramètres de requête invalides (DTO `CatalogueQuery`) → 400 ; produit inactif → 404 ; nom affiché du site : « Rythme & Frappe » (2026-12-07).
- Workflow `order_process` (ADR 0003) : `state_machine`, marking `method` / `marking` sur l'enum `OrderStatus` (géré nativement par Symfony 7.4) ; transitions `checkout` (cart → pending_payment), `pay` (pending_payment → paid), `ship` (paid → shipped), `cancel` (pending_payment → cancelled), `refund` (paid, shipped → refunded) ; garde de `checkout` par `OrderCheckoutGuardSubscriber` (lignes, adresse, pays livré, total > 0), aucune garde liée à l'utilisateur (autorisation par `OrderVoter`) (2026-12-09).
- Checkout (ADR 0003) : commande créée d'un bloc à la validation par `CheckoutService` (relecture du panier, empreinte `Cart::fingerprint()`, snapshot, `can()` avant `wrapInTransaction()`, `apply('checkout')`), jamais persistée en `cart` ; panier vidé après la transaction ; stock vérifié sans réservation ; plusieurs `pending_payment` tolérées, double soumission redirigée vers la commande récente (< 5 min) (2026-12-09).
- Pays livrés : enum `ShippingCountry` (BE, FR, NL, ES, libellés français, code postal par pays) ; formulaire Symfony + DTO mutable `CheckoutAddressData` (pas de `MapRequestPayload` pour les formulaires HTML) ; vérification d'email non exigée (2026-12-09).
- Commandes client (ADR 0003) : routes `app_checkout` (`/commande`), `app_account_orders`, `app_account_order_show`, `app_account_order_cancel` (URL par UUID) ; commande d'autrui → 404 ; annulation client des `pending_payment` via `OrderService::cancel()` (verrou pessimiste), réutilisé par l'abandon de l'étape 10 ; aucune migration (2026-12-09).
- Panier (ADR 0002) : session seule, clé `app_cart` = `[uuid RFC 4122 minuscule => quantité]`, distinct de `Order` jusqu'au checkout (étape 9), sans réservation de stock ; panier anonyme autorisé, conservé à la connexion (`migrate`), perdu à la déconnexion ; lecture sans démarrer de session ; objets `App\Cart\Cart` / `CartLine` en centimes `int`, prix courant affiché (2026-12-09).
- Règles du panier (ADR 0002) : quantité 1 à `min(10, stock)` par ligne, plafonnement avec message ; 30 lignes maximum ; `CartException` pour les demandes impossibles, corrections silencieuses avec `notices` dans `getCart()` ; messages affichés dans les composants, pas de Flash (2026-12-09).
- Composants du panier (ADR 0002) : `AddToCartButtonComponent` (fiche produit seulement, `product` non modifiable, `quantity` seule prop modifiable), `CartLiveComponent` (sans LiveProp, `/panier` route `app_cart`), `CartCounterComponent` (en-tête, `#[LiveListener('cart:updated')]`) ; protection intersite par les en-têtes Live (pas de jeton CSRF, pas de CORS sur `/_components`) ; pas de repli sans JS (2026-12-09).
- Authentification : provider entité `email` ; `form_login` + CSRF stateless (`authenticate`), logout POST + CSRF (`logout`) ; `remember_me` 1 semaine ; `login_throttling` 5 / 15 min avec `symfony/lock` (`LOCK_DSN=flock`) ; limiteur `registration` 5 / heure / IP (1000 en test) → 429 ; `ROLE_ADMIN` → `ROLE_USER` ; `access_control` + `#[IsGranted]` en défense en profondeur ; mot de passe 12–4096 + `PasswordStrength` medium, pas de `NotCompromisedPassword` (appel externe) ; `default_locale: fr` (2026-12-09).
- Tests CSRF : `tests/Functional/CsrfAwareTrait.php` (en-tête `Origin` same-origin + champ `csrf-token`) à réutiliser pour les formulaires suivants (2026-12-09).
- nginx : en-têtes de sécurité via `docker/nginx/security-headers.conf` (inclus dans `server` ; un `location` qui déclare son propre `add_header` doit refaire l'include) ; `location ^~ /assets/` vers Symfony en dev (2026-12-09).
- Tests Live : un seul `KernelBrowser` créé en `setUp()` et passé à `createLiveComponent()` (sinon la session est perdue) ; recréer le composant après l'action d'un autre composant (checksum) ; re-`find()` les entités Foundry après reboot du noyau ; PHPUnit 13 : `#[DataProvider]` en attribut, `createStub` sans attente (2026-12-09).
- Identité visuelle : ambiance **énergique et colorée** (couleurs franches et contrastées, formes arrondies, ton jeune et dynamique) ; refonte dédiée juste après l'étape 8, avant la commande ; CSS écrit à la main (AssetMapper, sans Node ni framework CSS) ; réalisée : variables dans `assets/styles/app.css`, dégradés violet clair (texte blanc ≥ 4,5:1 sur chaque arrêt), polices OFL Fredoka (titres) / Nunito (texte) dans `assets/fonts/`, **aucun emoji** (demande de l'utilisateur, « trop foncé » corrigé), en-tête deux rangées en bureau, sous-menus ciblés par `.main-nav .submenu` (ne jamais styler `.main-nav ul` en bloc) (2026-12-09).

## Points ouverts

- `imagick` non installé (PECL incertain sur PHP 8.5) : `gd` avec webp suffit pour LiipImagine ; à réévaluer si besoin.
- Image Mailpit en `axllent/mailpit:latest` : à épingler sur une version précise (reproductibilité, CI).
- `composer.json` : `name` / `description` non renseignés (`composer validate` en mode publication) — sans gravité.
- `config/routes/easyadmin.yaml` charge `easyadmin.routes` sans Dashboard : aucune route exposée pour l'instant, à revérifier à l'étape 11.
- Traduction des données (noms / descriptions de catégories et produits en en, nl, es) : stratégie à décider à l'étape Traduction (ADR 0001).
- `Product::initializeStock(int)` (ajoutée par `dev-symfony`) permet de fixer librement le stock (≥ 0) : équivaut à un `setStock`, à confirmer ou restreindre à l'étape 11 (EasyAdmin).
- Umask : php-fpm écrit en 0666 (le CLI `-u app` est déjà en 0022) ; `process.umask` refusé par FPM, `auto_prepend_file` sans effet, et Liip force ses dossiers en 0777. Piste : entrypoint lançant php-fpm après `umask 0022` (agent `devops`). Risque faible (fichiers ignorés par git, dev).
- Dépréciations LiipImagine 2.19 (`FilterExtension`, `FilterTrait`) visibles en prod : à surveiller lors des mises à jour.
- `docs/devops/docker-setup.md` devra documenter le script d'init de la base de test et la commande manuelle pour un volume existant.
- Redirection Liip dépendante de l'en-tête `Accept` : vérifier / ajouter `Vary: Accept` si un cache partagé (CDN, proxy) est placé devant (préproduction).
- `CatalogueController::show()` teste `isActive()` lui-même (petite exception aux contrôleurs maigres) : envisager un `MapEntity(expr: ...)` ou une méthode de repository `findActive()` si d'autres règles de visibilité apparaissent.
- Vérification d'email (audit B3) : **reportée** par l'utilisateur à l'étape 9 (non exigée au checkout) ; à ajouter avant la préproduction (`isVerified`, ex. `symfonycasts/verify-email-bundle`).
- Avant la préproduction (étape 13), bloquants de l'audit : P1 `trusted_proxies` / `trusted_headers` ; P2 `APP_ENV=prod`, `APP_DEBUG=0`, `--no-dev` (le profiler stocke les mots de passe) ; P3 jamais de fixtures (`admin@demo.test` public) ; P4 `trusted_hosts`, `server_name`, HSTS, CSP. Lier MariaDB / phpMyAdmin / Mailpit à `127.0.0.1` si réseau partagé.
- Réinitialisation de mot de passe (`symfonycasts/reset-password-bundle`) et pages CGU / confidentialité (case `agreeTerms` sans lien) : avant la préproduction.
- Étape 11 : ajouter les tests 403 / redirection de connexion sur `/admin` (aujourd'hui 404, aucune route) et `#[IsGranted('ROLE_ADMIN')]` sur le Dashboard.
- Préfixe de langue (étape Traduction) : réécrire les motifs `access_control` (`^/compte`, `^/admin`).
- Énumération de comptes (« existe déjà » à l'inscription, délai de réponse du login) acceptée pour la démo, atténuée par les limiteurs.
- Base `app_test` partagée : ne jamais lancer deux suites PHPUnit en parallèle (agents simultanés) ; si elle est corrompue (« Unknown database », « Table already exists ») : `doctrine:database:drop --force --if-exists`, `doctrine:database:create`, `doctrine:migrations:migrate -n`, tous en `--env=test`.
- Bouton « Ajouter au panier » sur les cartes du catalogue : reporté (refonte de la carte, bouton dans un `<a>` invalide).
- Contrôle d'en-têtes des requêtes Live (`X-Requested-With`) désactivé en test : vérifié seulement à la main (404) ; à revoir par `auditeur-securite` (avec une éventuelle limitation de débit des actions Live) avant la préproduction.
- Expiration des commandes `pending_payment` abandonnées (aucune annulation automatique pour l'instant, ADR 0003).
- Commandes de démo dans les fixtures (après l'étape 10, via les transitions du workflow).
- Étape 10 : « Simuler Échec » renvoie à la page de la commande / du paiement (le panier est déjà vidé au checkout), « Simuler Abandon » réutilise `OrderService::cancel()` ; la fin du checkout redirigera vers la page de paiement (ADR 0003).
- Étape 10 : `OrderFactory` (src/Factory) atteint les états par les transitions ; une fois le subscriber `completed.pay` en place, `OrderFactory::createOne(['status' => Paid|Shipped|Refunded])` décrémentera le stock et enverra l'email : adapter les tests concernés.
