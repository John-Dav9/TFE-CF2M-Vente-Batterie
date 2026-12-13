# ADR 0005 — CI, durcissement et préproduction (démo publique)

- **Date :** 2026-12-11
- **Statut :** acceptée (arbitrages de l'utilisateur du 2026-12-11 : architecture, découpage, Caddy, GHCR, déploiement avec approbation, secrets serveur validés ; Resend + Mailpit protégé ; administrateur de démo complet ; décisions 8 à 15 du compte rendu validées implicitement)
- **Amendement :** [amendement 1 — VPS partagé](#amendement-1--vps-partagé-2026-12-13) (2026-12-13)
- **Étape :** 13 (CI et préproduction)
- **Liens :** [ADR 0001](0001-modele-de-donnees.md) (UUIDv7, snapshots), [ADR 0003](0003-commande-workflow.md) (workflow, `OrderService::cancel()`, commandes abandonnées), [ADR 0004](0004-back-office.md) (back-office, auteur des transitions), Points ouverts de `.claude/MEMORY.md` (audits étapes 7, 9–10 et 12 : H1, M1, M2, B1, B3, B4, P1–P4, M-B, B-D, B-E)

## Contexte

L'application est fonctionnellement complète pour une démo (catalogue, panier Live, commande, paiement factice, back-office, 503 tests, PHPStan niveau 8). Elle ne tourne qu'en dev : `compose.yaml` publie tous les ports sur toutes les interfaces, l'image PHP embarque Composer et les dépendances de dev, Messenger est en `sync://`, Mailpit capture les emails, aucune CI n'existe.

Arbitrages de l'utilisateur (2026-12-11) :

- un **VPS (SSH) et un nom de domaine** sont disponibles : on déploie réellement ; les informations du serveur viendront plus tard ; **aucun secret dans le dépôt** ;
- la préproduction est une **démo publique** (jury, formateurs) : paiement factice actif mais **activé explicitement par variable d'environnement** (désactivé par défaut), données de démo **remises à zéro chaque nuit**, comptes de démo présentés sur une page dédiée ;
- à traiter dans l'étape : configuration prod et durcissement, vérification d'email obligatoire avant commande, mot de passe oublié, pages légales, expiration des `pending_payment` après 24 h, gestion des secrets.

Constats techniques qui pèsent sur la conception :

- `doctrine-fixtures-bundle` et `zenstruck/foundry` sont en `require-dev` et enregistrés pour `dev` / `test` seulement (`config/bundles.php`), tout comme le purger `ForeignKeyChecksPurgerFactory` : une image `--no-dev` ne peut pas recharger la démo.
- `OrderStory` déclenche les transitions du workflow, donc **envoie des emails** (paiement, expédition, remboursement) aux adresses `@demo.test` : avec un vrai relais SMTP, ils seraient refusés ou rebondiraient (réputation du domaine).
- Aucun gabarit ne sert les originaux d'images : la boutique et le back-office n'affichent que les miniatures Liip (`imagine_filter`), qui lisent le disque. `/uploads/products/` n'a donc pas besoin d'être servi par HTTP.
- `.env` contient `DATABASE_URL` figé avec le mot de passe de dev, tandis que `compose.yaml` rend `MARIADB_PASSWORD` surchargeable : changer l'un casse l'autre.
- `monolog` en prod : `fingers_crossed` au niveau `error` ; un journal d'audit au niveau `info` serait perdu sans gestionnaire dédié.
- `framework.workflows.order_process.audit_trail` est lié à `%kernel.debug%` et ne trace pas l'auteur d'une transition.
- Les URL des emails rendus par le worker Messenger dépendent de `DEFAULT_URI` (contexte de routage hors requête).

## Décisions

### 1. Découpage en quatre pull requests

L'étape est trop large pour une seule revue. Ordre retenu (chaque PR se termine par `verificateur`) :

| PR | Branche | Contenu |
|----|---------|---------|
| 13a | `feature/18-ci-preprod` (branche actuelle) | CI GitHub Actions + pcov : protège toutes les PR suivantes |
| 13b | `feature/19-comptes` | vérification d'email, mot de passe oublié, pages légales, comptes de démo (marqueur `ROLE_DEMO`, page `/demo`), Resend et routage des emails de démo vers Mailpit |
| 13c | `feature/20-durcissement` | flag du paiement factice, limiteurs, expiration des commandes (Scheduler), images, journaux d'audit, configuration prod (proxies, hôtes, CSP), compose de dev durci, nginx `limit_req` |
| 13d | `feature/21-deploiement` | image de prod multi-stage, `compose.prod.yaml`, Caddy, scripts de déploiement / remise à zéro / sauvegarde, workflow `deploy`, `docs/devops/vps-preprod.md`, premier déploiement réel |

Le détail des lots est en fin de document (« Plan d'implémentation »).

### 2. Architecture de déploiement

> **Modifiée par l'[amendement 1](#amendement-1--vps-partagé-2026-12-13) (2026-12-13)** : voir en fin de document.

Docker Compose de production sur le VPS (`compose.prod.yaml`, distinct de `compose.yaml` de dev) :

```
Internet ──443/80──▶ caddy (TLS Let's Encrypt, HSTS)
                        │ réseau interne « edge »
                        ▼
                     nginx (image prod : public/ compilé ; règles media/cache, limit_req, /uploads interdit)
                        │ réseau interne « app » (sous-réseau fixe, ex. 172.30.0.0/24)
                        ▼
                     php (php-fpm, image prod --no-dev)   worker (même image : messenger:consume async scheduler_default)
                        │
                     database (MariaDB 11.4, aucun port publié)      mailpit (optionnel, voir décision 6)
                     seeder (profil « demo », lancé seulement par la remise à zéro nocturne)
```

- **Seul `caddy` publie des ports** (80, 443, 443/udp). MariaDB, nginx, php, Mailpit ne sont joignables que sur les réseaux Docker internes. phpMyAdmin n'existe pas en prod : accès base par `docker compose exec database mariadb` ou tunnel SSH.
- Volumes nommés : `database_data`, `uploads` (`public/uploads/products`, partagé php / worker / seeder ; nginx n'en a pas besoin puisque `/uploads/` n'est plus servi), `media_cache` (`public/media/cache`, partagé php / nginx / seeder), `caddy_data`, `caddy_config`.
- Journaux Docker en `json-file` avec rotation (`max-size: 10m`, `max-file: 5`) ; `restart: unless-stopped` partout sauf `seeder`.

**Reverse proxy TLS : Caddy** (validé). Certificats Let's Encrypt obtenus et renouvelés automatiquement, HTTP/2 et HTTP/3, redirection HTTP → HTTPS et en-tête HSTS en trois lignes de `Caddyfile`. nginx reste derrière Caddy parce qu'il porte déjà des règles éprouvées (liste blanche `/media/cache/`, FastCGI) et que `limit_req` est natif dans nginx (Caddy demande un module tiers pour la limitation de débit). Le double saut local coûte moins d'une milliseconde.

**Adresse client derrière deux proxys (P1).** Caddy remplace `X-Forwarded-For` par l'IP du client (il ne fait pas confiance aux en-têtes entrants par défaut) et pose `X-Forwarded-Proto: https`.
- nginx : module `realip` (`set_real_ip_from <sous-réseau edge>`, `real_ip_header X-Forwarded-For`) pour que `limit_req` et les journaux voient le vrai client ; il transmet à PHP `fastcgi_param REMOTE_ADDR $realip_remote_addr` (l'adresse de Caddy) et laisse passer les en-têtes `X-Forwarded-*`.
- Symfony (`when@prod`) : `framework.trusted_proxies: '%env(TRUSTED_PROXIES)%'` (sous-réseau fixe des réseaux Docker), `trusted_headers: ['x-forwarded-for', 'x-forwarded-proto', 'x-forwarded-port']` (**pas** `x-forwarded-host` : Caddy transmet l'en-tête `Host` d'origine), `trusted_hosts: '%env(TRUSTED_HOSTS)%'` (ex. `^demo\.exemple\.be$`).
- Conséquences : `Request::getClientIp()` (limiteurs, `login_throttling`) voit le client réel, `isSecure()` est vrai, les cookies `secure: auto` (session, remember-me) partent avec `Secure`, les URL générées sont en `https`.

### 3. Images Docker (multi-stage)

> **Modifiée par l'[amendement 1](#amendement-1--vps-partagé-2026-12-13) (2026-12-13)** : voir en fin de document.

Un seul `docker/php/Dockerfile` à plusieurs cibles :

| Cible | Contenu | Usage |
|-------|---------|-------|
| `base` | `php:8.5-fpm` + `intl`, `pdo_mysql`, `zip`, `gd` (webp, jpeg, freetype) | commune |
| `dev` | `base` + Composer, git, **pcov**, utilisateur à l'UID de l'hôte, `zz-dev.ini` | `compose.yaml` (inchangé pour l'usage) |
| `vendor` | `composer install --no-dev --no-scripts --prefer-dist --classmap-authoritative` | intermédiaire |
| `prod` | `base` + code + `vendor` ; `composer dump-env prod` (valeurs non secrètes de `.env`), `importmap:install`, `asset-map:compile`, `assets:install public`, `cache:warmup` (variables factices de build) ; `php.prod.ini` : `opcache.validate_timestamps=0`, `opcache.preload` sur `config/preload.php`, `display_errors=Off`, `expose_php=Off` ; utilisateur non root `www-data` ; `var/` seul inscriptible | php, worker |
| `nginx-prod` | `nginx:1.27-alpine` + `public/` copié depuis `prod` (assets compilés, `bundles/`) + `default.prod.conf` | nginx |
| `seeder` | `prod` + `composer install` **avec** dev (fixtures, Foundry) | remise à zéro nocturne uniquement |

- Les images sont **construites par la CI** (validé), étiquetées par le SHA du commit et poussées sur **GHCR** (`ghcr.io/<compte>/<dépôt>-php|-nginx|-seeder`) avec le `GITHUB_TOKEN` (aucun secret supplémentaire). Le serveur ne fait que `docker compose pull`. À valider : paquets GHCR publics (aucun identifiant sur le serveur) ou privés (jeton `read:packages` saisi par l'utilisateur sur le serveur via `docker login`).
- `.dockerignore` : `.git`, `.env.local*`, `var/`, `vendor/`, `public/uploads/`, `public/media/`, `documentation-dev/`, `.claude/`, `tests/` (sauf pour `seeder` qui n'en a pas besoin non plus).
- Aucune variable secrète n'est passée en `ARG` / `ENV` de build : le `cache:warmup` de build utilise des valeurs factices (`APP_SECRET=build`, `DATABASE_URL` factice) ; les `%env()%` sont résolus à l'exécution.

### 4. Configuration prod et durcissement

> **Modifiée par l'[amendement 1](#amendement-1--vps-partagé-2026-12-13) (2026-12-13)** : voir en fin de document.

- `APP_ENV=prod`, `APP_DEBUG=0`, dépendances `--no-dev` : le profiler (qui stockait les mots de passe soumis, P2) et `/_profiler` n'existent pas dans l'image.
- **Paiement factice (H1)** : variable `APP_FAKE_PAYMENT_ENABLED` (booléen), **`0` dans `.env`**, `1` dans `.env.dev` et `.env.test`, `1` dans l'environnement du serveur de démo. `PaymentGatewayInterface` gagne `isAvailable(): bool` ; `FakePaymentGateway::isAvailable()` renvoie le flag. `CheckoutService::placeOrder()` refuse avant toute écriture (`CheckoutException::paymentUnavailable()`), la page `/commande` affiche « Commandes fermées », `FakePaymentController` répond 404 si le flag est faux. Le futur adaptateur Stripe implémentera la même méthode : les contrôleurs ne changent pas.
- **Limiteurs Symfony (M1)** dans `rate_limiter.yaml` : `checkout` (10 soumissions / 10 min / utilisateur), `payment` (20 POST de simulation / 10 min / utilisateur), `verification_email` (3 envois / heure, clé utilisateur + IP), `password_reset` (5 demandes / heure / IP). Réponse 429 avec message dans la page, comme l'inscription. Valeurs larges en `when@test`.
- **nginx `limit_req` (M1, B-E)** dans la configuration de prod, clé `$binary_remote_addr` (IP réelle grâce à `realip`), `limit_req_status 429` : zone `live` sur `^/_components/` (10 r/s, rafale 20), zone `sensible` sur `^/(commande|paiement|connexion|inscription|mot-de-passe-oublie|verification-email)` (2 r/s, rafale 10), zone `media` sur `^/media/cache/resolve/` (5 r/s, rafale 20).
- **Originaux d'images (B-D)** : nginx répond **404 sur `^/uploads/`** (les originaux ne sont lus que par Liip, sur disque) ; namer Vich `UniqidNamer` à la place de `SmartUniqueNamer` (plus de nom d'origine) ; sanitisation au `vich_uploader.pre_upload` (`ProductImageSanitizer`) : réencodage GD dans le même format, ce qui supprime EXIF / GPS et les charges polyglottes. Limite connue : l'orientation EXIF est perdue (l'extension `exif` n'est pas installée), acceptable pour des photos produit préparées.
- **CSP (P4)** émise par Symfony avec `nelmio/security-bundle` (configuration écrite à la main, recette contrib non autorisée) pour disposer de nonces : `default-src 'self'; script-src 'self' 'nonce-…'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'`. `{{ importmap('app', {nonce: csp_nonce('script')}) }}` et `<meta name="csp-nonce">` pour Turbo. Déploiement en **Report-Only** d'abord (journal des violations), puis application après une navigation complète, back-office compris (si EasyAdmin contient des scripts en ligne, ajouter leurs empreintes `sha256`). `'unsafe-inline'` sur les styles est un compromis assumé (barre de progression Turbo, attributs `style`).
- **HSTS (P4)** posé par Caddy : `max-age=86400` la première semaine, puis `31536000`, sans `includeSubDomains` ni `preload` (le domaine peut héberger autre chose). Les autres en-têtes (`nosniff`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`) restent dans `docker/nginx/security-headers.conf`, inclus par les deux configurations.
- **nginx factorisé** : les blocs communs (media/cache, assets, statiques, FastCGI, refus des autres `.php`) passent dans `docker/nginx/app-locations.conf`, inclus par `default.conf` (dev) et `default.prod.conf` (prod : `server_name` du domaine, `realip`, `limit_req`, `/uploads/` en 404, `/assets/` servi en fichiers statiques avec `expires 1y` immuable). `Vary: Accept` ajouté sur `/media/cache/resolve/` (point ouvert de la redirection WebP).
- **Compose de dev (B-E)** : ports liés à `127.0.0.1` (`127.0.0.1:8000:80`, `:8080`, `:8025`, `:3306`, `:1025`) ; `DATABASE_URL` injecté par Compose dans `php` à partir de `MARIADB_*` (une seule source) ; Mailpit épinglé sur une version précise. À vérifier par `devops` : accès depuis le navigateur Windows via le transfert `localhost` de WSL2.
- **Messenger (B1)** : transport `async` Doctrine en prod (valeur actuelle de `.env`), jamais `sync://` ; service `worker` : `messenger:consume async scheduler_default --time-limit=3600 --memory-limit=128M` ; redémarré par chaque déploiement (nouvelle image).
- **File `failed` (B4)** : vidée par la remise à zéro nocturne (`DELETE FROM messenger_messages`). En vraie production (plus tard), tâche planifiée supprimant les messages `failed` de plus de 7 jours.
- **Journaux (B3, ADR 0004)** : canaux Monolog `payment` et `audit`.
  - `PaymentService` journalise chaque issue (`info`) : référence de commande, issue, montant en centimes ; jamais d'email ni d'adresse.
  - `App\EventSubscriber\OrderAuditSubscriber` écoute `workflow.order_process.completed` (toutes les transitions) et journalise référence, transition, état d'origine et d'arrivée, **auteur** (UUID de l'utilisateur connecté, ou `système` en CLI / Scheduler / worker). L'UUID plutôt que l'email : pas de donnée personnelle en clair dans les journaux.
  - `audit_trail` du workflow reste lié à `%kernel.debug%` : il ne connaît pas l'auteur et doublonnerait.
  - `monolog` `when@prod` : gestionnaire `audit` (`stream` vers `php://stderr`, JSON, niveau `info`, canaux `audit`, `payment`, `security`) en plus du `fingers_crossed` existant, dont ces canaux sont exclus.
- **`DEFAULT_URI`** = `https://<domaine>` en prod (liens des emails rendus par le worker et le Scheduler) ; **`MAILER_FROM`** devient une variable d'environnement (paramètre `app.mailer_from`).

### 5. Comptes : vérification d'email, mot de passe oublié, pages légales

**Vérification d'email (B3, M-B)** — `symfonycasts/verify-email-bundle` :
- `User::$isVerified` (`bool`, défaut `false`) et `markEmailVerified()` ; aucun setter libre.
- À l'inscription : connexion immédiate (comportement actuel conservé) et envoi d'un lien signé (validité 1 h). Le lien contient l'UUID de l'utilisateur et se valide **sans être connecté** (lien ouvert sur un autre appareil) : `validateEmailConfirmationFromRequest()`.
- **Seule la commande est bloquée** tant que l'email n'est pas vérifié : la navigation, le panier et l'espace client restent accessibles. Attribut `#[RequireVerifiedEmail]` sur `CheckoutController` et `FakePaymentController`, appliqué par un écouteur `kernel.controller_arguments` qui redirige vers `/compte/verification` (page « vérifiez votre email » + bouton de renvoi POST + CSRF + limiteur). Défense en profondeur : `CheckoutService::placeOrder()` lève `CheckoutException::emailNotVerified()`. La vérification n'est **pas** une garde du workflow (principe de l'ADR 0003 : aucune garde liée à l'utilisateur).
- Contenu des emails de vérification et de réinitialisation **sans prénom** ni autre texte saisi par un tiers (M-B : l'inscription envoie un email à une adresse arbitraire) ; `Assert\Regex` sur prénom / nom (lettres, espaces, apostrophes, tirets, points) pour empêcher URL et texte libre dans les emails de commande.
- Comptes existants au moment de la migration : marqués vérifiés (ils précèdent la fonctionnalité). `UserFactory` crée par défaut des comptes vérifiés (les tests existants restent valides) ; un état `unverified()` sert aux nouveaux tests.

**Mot de passe oublié** — `symfonycasts/reset-password-bundle` :
- Entité `ResetPasswordRequest` (clé entière, `user_id` `BINARY(16)` en `ON DELETE CASCADE`, sélecteur, jeton haché, dates), validité 1 h, une demande par heure et par compte (`throttle_limit`), ramasse-miettes activé.
- Routes `/mot-de-passe-oublie` (`app_forgot_password_request`), `/mot-de-passe-oublie/email-envoye` (`app_check_email`), `/mot-de-passe-oublie/reinitialiser/{token}` (`app_reset_password`) ; lien sur la page de connexion. Réponse identique que le compte existe ou non (énumération).
- Nouveau mot de passe : mêmes contraintes que l'inscription (12–4096, `PasswordStrength` medium) ; une réinitialisation réussie **marque l'email vérifié** (preuve de possession de la boîte) et invalide sessions et remember-me (empreinte du mot de passe, déjà en place).
- **Comptes de démo exclus** (marqueur `ROLE_DEMO`, décision 7) : la demande est ignorée silencieusement (même réponse), pour qu'aucun visiteur ne verrouille un compte public.

**Pages légales** — gabarits Twig servis par `TemplateController` (routes déclarées dans `config/routes/legal.yaml`, aucun contrôleur à écrire) : `/conditions-generales` (`app_legal_terms`), `/confidentialite` (`app_legal_privacy`), `/mentions-legales` (`app_legal_notice`). Liens dans le pied de page ; libellé de la case `agreeTerms` avec lien vers les CGU (`label_html: true`, texte statique). La politique de confidentialité indique : site de démonstration, aucune vente réelle, données effacées chaque nuit, cookies strictement nécessaires seulement (session, remember-me sur demande ; polices locales, aucun traceur) — donc **pas de bandeau de consentement**. Le contenu juridique (identité de l'éditeur, contact, hébergeur) est **à fournir par l'utilisateur** ; les gabarits portent des marqueurs `[À COMPLÉTER]`.

**Expiration des commandes (M2)** — `symfony/scheduler` :
- `App\Scheduler\MainSchedule` (`#[AsSchedule('default')]`) : `RecurringMessage::every('15 minutes', new ExpirePendingOrders())`.
- `App\Service\PendingOrderExpirer::expire(\DateTimeImmutable $now): int` : `OrderRepository::findPendingPaymentCreatedBefore($now - 24 h, limit 100)`, puis `OrderService::cancel()` pour chacune (verrou pessimiste, transition `cancel` du workflow) ; `OrderTransitionException` ignorée (commande payée entre-temps) ; durée en paramètre `app.pending_order_ttl` (`PT24H`). Aucune remise en stock (le stock n'est pas réservé, ADR 0003) ; aucun email d'annulation.
- Commande `app:orders:expire-pending` appelant le même service (exécution manuelle, tests). Consommé par le `worker` (`scheduler_default`) en prod ; en dev, lancer la commande ou `messenger:consume scheduler_default` à la main.

### 6. Emails en démo publique — Resend + Mailpit protégé (validé le 2026-12-11)

> **Modifiée par l'[amendement 1](#amendement-1--vps-partagé-2026-12-13) (2026-12-13)** : voir en fin de document.

Il faut un vrai relais pour les emails de vérification et de réinitialisation des visiteurs, mais les comptes `@demo.test` ne doivent rien envoyer à l'extérieur.

- **Relais : Resend**, par le pont officiel **`symfony/resend-mailer`** (`7.4.*` : la branche 7.4 exige `symfony/mailer ^7.2|^8.0`, compatible ; pont disponible depuis Symfony 7.2). Transport **API** retenu : `MAILER_DSN=resend+api://CLE_API@default` (HTTPS sortant sur 443, insensible au blocage des ports SMTP fréquent chez les hébergeurs de VPS ; s'appuie sur `symfony/http-client`, déjà installé). Repli possible : `resend+smtp://resend:CLE_API@default`. La clé API (permission « envoi seul », restreinte au domaine) n'existe que dans `app.env` sur le serveur.
- **DNS** : ajouter le domaine dans Resend (choisir la région **UE** si proposée, RGPD) et créer les enregistrements qu'il fournit : DKIM (TXT `resend._domainkey`), SPF et MX de retour sur le sous-domaine d'envoi (`send.<domaine>`), puis **DMARC** (`_dmarc`, `p=none` au départ). L'envoi n'est possible qu'une fois le domaine **vérifié** dans Resend. Expéditeur : `MAILER_FROM=boutique@<domaine>`.
- **Plan gratuit** (à revérifier à l'inscription, les conditions évoluent) : environ 3 000 emails / mois, **100 / jour**, un domaine. Largement suffisant pour une démo ; les limiteurs `registration`, `verification_email` et `password_reset` empêchent un visiteur d'épuiser le quota journalier. Un quota atteint fait échouer l'envoi dans le worker (message en `failed`, aucun impact sur la commande ou l'inscription).
- **Routage des adresses de démo** : `framework.mailer.transports` : `main: '%env(MAILER_DSN)%'` et `demo: '%env(DEMO_MAILER_DSN)%'`. `App\EventSubscriber\DemoRecipientTransportSubscriber` (`MessageEvent`) pose l'en-tête `X-Transport: demo` quand tous les destinataires sont en `@demo.test`. En préproduction, `DEMO_MAILER_DSN=smtp://mailpit:1025` : **Mailpit protégé par mot de passe** (authentification basique de Caddy sur `mail.<domaine>`, port SMTP non publié, aucun relais sortant configuré) montre au jury les emails de commande des comptes de démo.
- Conséquences de sécurité : les comptes `@demo.test` sont exclus de la réinitialisation de mot de passe (décision 7), donc Mailpit ne contient jamais de lien sensible ; l'**inscription avec une adresse `@demo.test` est refusée** (sinon un visiteur pourrait faire arriver ses propres liens dans Mailpit).
- La politique de confidentialité mentionne Resend comme sous-traitant d'envoi des emails.
- **Écarté : Mailpit seul exposé publiquement.** Les liens de vérification et de réinitialisation de n'importe quel visiteur y seraient lisibles (prise de contrôle de compte).
- Écartés : Brevo, Mailjet, SMTP de l'hébergeur (choix de l'utilisateur pour Resend) ; désactiver la vérification d'email en démo (contraire à l'arbitrage du 2026-12-11).

### 7. Comptes de démonstration et administrateur de démo complet (validé le 2026-12-11)

**Choix de l'utilisateur : l'administrateur de démo dispose de tous les droits du back-office**, la remise à zéro nocturne (décision 8) étant la seule remise en état. Aucune restriction d'action n'est ajoutée (pas de liste blanche, pas de `DemoAccountGuardSubscriber`).

**Risque accepté, en clair.** Les identifiants `admin@demo.test` / `demo1234` étant publics, n'importe quel visiteur peut, **jusqu'à la remise à zéro de 04:00** (au pire près de 24 h) :
- téléverser des images illicites ou choquantes, affichées en miniatures sous le domaine de l'utilisateur (qui en est l'hébergeur au sens juridique) ;
- renommer ou décrire produits et catégories avec un contenu injurieux ou publicitaire (repris dans les emails de commande envoyés aux visiteurs) ;
- désactiver tout le catalogue, supprimer les catégories vides, vider les stocks par ajustement ;
- promouvoir n'importe quel compte inscrit au rang d'administrateur, renommer les comptes des autres visiteurs, annuler ou rembourser leurs commandes.
Les données détruites ne sont pas des données réelles ; l'enjeu est la **réputation et la responsabilité éditoriale** pendant la fenêtre d'exposition, notamment le jour d'une présentation.

**Atténuations légères, sans restreindre aucune action :**
- remise à zéro nocturne qui **recrée tous les comptes** (rôles d'origine, administrateurs promus supprimés), **purge** `public/uploads/products/` et `public/media/cache/`, et vide la base et la file Messenger (décision 8) ;
- **remise à zéro à la demande** : `deploy/reset-demo.sh` lançable à tout moment en SSH par l'utilisateur (réponse à un abus, ou juste avant une présentation) ;
- **journal `audit`** des actions d'administration : `App\EventSubscriber\AdminAuditSubscriber` sur les événements EasyAdmin `AfterEntityPersistedEvent`, `AfterEntityUpdatedEvent`, `AfterEntityDeletedEvent` (entité, identifiant, auteur par UUID, IP), en plus des transitions (`OrderAuditSubscriber`) et de l'ajustement de stock : permet d'identifier un abus et de le signaler ;
- **limitation de débit des écritures du back-office** : limiteur `admin_write` (ex. 60 requêtes POST / 10 min par utilisateur et IP) sur `^/admin`, et zone nginx dédiée ; il freine un script de saccage sans gêner une démonstration manuelle ;
- originaux jamais servis (`/uploads/` en 404, décision 4), réencodage GD des images, `Assert\Image` existant (2 Mo, 4000 × 4000) ;
- `Assert\Regex` sur prénom / nom porté par l'**entité `User`** (et non seulement par le DTO d'inscription), donc appliqué aussi à l'édition dans le back-office ;
- adresse de contact pour signaler un abus dans les mentions légales.

**Rôle `ROLE_DEMO` conservé comme simple marqueur** (aucun effet sur les droits du back-office), posé par `UserStory` sur les quatre comptes de démo, pour :
- exclure ces comptes de la réinitialisation de mot de passe (demande ignorée silencieusement, même réponse) : sans cela, un visiteur pourrait changer le mot de passe public de l'administrateur de démo depuis Mailpit et verrouiller la démo jusqu'à la nuit ;
- distinguer les comptes de démo dans le journal `audit`.

Autres points :
- Clients de démo : peuvent commander et payer (factice).
- Page **`/demo`** (`app_demo`, active seulement si `APP_DEMO_MODE=1`, sinon 404 ; elle ne dépend pas de `ROLE_DEMO`) : présentation, identifiants des comptes (`demo1234`), heure de remise à zéro, lien et identifiants de Mailpit, rappel que toute modification est publique et effacée chaque nuit. Bandeau « Site de démonstration — aucun paiement réel » sur toutes les pages quand `APP_FAKE_PAYMENT_ENABLED=1`.
- **Pas d'administrateur réel en préproduction** : la maintenance se fait en SSH / console.
- P3 (« jamais de fixtures en prod ») reste vrai pour une future **production** : le profil `demo` et le service `seeder` n'y existeront pas. La préproduction déroge sciemment parce qu'elle **est** la démo.

### 8. Remise à zéro nocturne

> **Modifiée par l'[amendement 1](#amendement-1--vps-partagé-2026-12-13) (2026-12-13)** : voir en fin de document.

Timer systemd sur l'hôte (`rythme-demo-reset.timer`, 04:00 Europe/Brussels, `Persistent=true`) lançant `deploy/reset-demo.sh` :

1. refuse de s'exécuter si `APP_DEMO_MODE` n'est pas `1` dans le fichier d'environnement ;
2. active la page de maintenance (fichier témoin dans un volume lu par nginx → 503 + `Retry-After`) ;
3. `docker compose stop worker` ;
4. `DELETE FROM messenger_messages` (files `default` et `failed`, B4 ; emails en attente vers des comptes supprimés) ;
5. vide `public/uploads/products/` et `public/media/cache/` ;
6. `docker compose --profile demo run --rm seeder` : `doctrine:fixtures:load -n` avec `APP_ENV=dev`, `APP_DEBUG=0`, `MESSENGER_TRANSPORT_DSN=sync://`, `MAILER_DSN=null://null` (aucun email au chargement) et la `DATABASE_URL` du serveur ;
7. `docker compose start worker`, retrait de la page de maintenance, ligne de journal (succès ou échec, durée).

Le purger supprime aussi les comptes, commandes et demandes de réinitialisation des visiteurs : la promesse « données effacées chaque nuit » de la politique de confidentialité est tenue. Les sessions de fichiers deviennent orphelines (déconnexion), les remember-me sont invalidés (empreinte de mot de passe changée).

### 9. Secrets — stratégie

> **Modifiée par l'[amendement 1](#amendement-1--vps-partagé-2026-12-13) (2026-12-13)** : voir en fin de document.

- **Source unique sur le serveur** : `/etc/rythme-et-frappe/app.env` (propriétaire `deploy`, droits `600`), hors du dépôt cloné, lu par `docker compose --env-file` (interpolation) et `env_file:` (conteneurs). Contenu : `APP_SECRET`, `MARIADB_PASSWORD`, `MARIADB_ROOT_PASSWORD`, `MAILER_DSN`, `DEMO_MAILER_DSN`, `MAILER_FROM`, `DEFAULT_URI`, `TRUSTED_HOSTS`, `TRUSTED_PROXIES`, `APP_FAKE_PAYMENT_ENABLED`, `APP_DEMO_MODE`, identifiants de l'authentification basique de Mailpit (empreinte bcrypt). `DATABASE_URL` est **composé** par `compose.prod.yaml` à partir de `MARIADB_USER` / `MARIADB_PASSWORD` / `MARIADB_DATABASE` (une seule source) ; mots de passe générés en hexadécimal (`openssl rand -hex 32`) pour rester sûrs dans une URL.
- Le dépôt contient seulement `deploy/app.env.example` (noms des variables, commentaires, **aucune valeur**).
- L'utilisateur crée le fichier lui-même sur le serveur (`sudoedit`) ; aucun secret ne transite par la conversation, la CI ou les journaux.
- **GitHub Actions** : uniquement les secrets de l'environnement protégé `preprod` — `PREPROD_SSH_HOST`, `PREPROD_SSH_USER`, `PREPROD_SSH_PORT`, `PREPROD_SSH_KEY` (clé ed25519 dédiée), `PREPROD_SSH_KNOWN_HOSTS` (empreinte de l'hôte épinglée) — saisis par l'utilisateur avec `gh secret set --env preprod`. Côté serveur, la clé est restreinte dans `authorized_keys` (`restrict,command="/srv/rythme-et-frappe/deploy/deploy-gate.sh"`) : elle ne peut lancer que le déploiement d'un SHA validé par expression régulière.
- **Rotation** documentée dans `docs/devops/vps-preprod.md` : `APP_SECRET` (invalide sessions, remember-me, liens de vérification et de réinitialisation en cours — acceptable), mot de passe MariaDB (`ALTER USER` puis fichier puis redémarrage), clé SSH de CI (nouvelle clé, `gh secret set`, retrait de l'ancienne), clé API Resend (nouvelle clé, `app.env`, redémarrage de php et worker, révocation de l'ancienne).
- **Écarté : coffre Symfony (`secrets:set`, clé de déchiffrement sur le serveur).** Pour un seul serveur, il ne déplace pas la frontière de confiance (la clé privée est au même endroit que le fichier d'environnement) et chaque rotation demande un commit et un déploiement. À reconsidérer s'il y a plusieurs serveurs ou plusieurs personnes.

### 10. CI GitHub Actions (`.github/workflows/ci.yml`)

Déclenchée sur `push` et `pull_request` ; `permissions: contents: read` par défaut ; `concurrency` par branche avec annulation ; actions épinglées par SHA (Dependabot `github-actions` les tient à jour). Aucun secret n'est utilisé par les jobs de test.

- **`qualite`** (sans base) : `shivammathur/setup-php` (PHP 8.5, `intl`, `pdo_mysql`, `gd`, `zip`), cache Composer ; `composer validate --no-check-publish` (renseigner `name` / `description` au passage) ; `composer install` ; `composer audit --locked` ; `importmap:audit` ; `lint:container`, `lint:twig templates/`, `lint:yaml config/` ; `doctrine:schema:validate --skip-sync` ; `APP_ENV=test cache:warmup` puis `composer phpstan` ; `composer cs-check`.
- **`tests`** : service `mariadb:11.4` (healthcheck, base `app_test`, utilisateur limité à cette base) ; `doctrine:migrations:migrate -n --env=test` puis `doctrine:schema:validate --env=test` (migrations ↔ mapping) ; `bin/phpunit` avec **pcov** : `--coverage-text` dans le résumé du job et `--coverage-clover` en artefact, **sans seuil bloquant** au départ. Une seule suite à la fois (base partagée).
- **`image`** (13d) : construction des cibles `prod`, `nginx-prod`, `seeder` ; sur PR, construction seule + test de fumée (`bin/console about`, `lint:container` en `prod` dans l'image) ; sur `main`, push GHCR étiqueté par SHA (`packages: write` limité à ce job).
- Choix de `setup-php` plutôt que d'exécuter les jobs dans l'image de dev : plus rapide (cache), pcov intégré ; la parité avec l'image réelle est vérifiée par le job `image`.

### 11. Déploiement

> **Modifiée par l'[amendement 1](#amendement-1--vps-partagé-2026-12-13) (2026-12-13)** : voir en fin de document.

- **Workflow `.github/workflows/deploy.yml`** : déclenché par `workflow_run` (CI réussie sur `main`) et `workflow_dispatch` (entrée `version` = SHA, pour redéployer ou revenir en arrière). Job dans l'environnement **`preprod` protégé** (approbation manuelle de l'utilisateur). Il se connecte en SSH avec la clé restreinte et transmet le SHA.
- **Côté serveur** : `deploy-gate.sh` valide le SHA (`^[0-9a-f]{40}$`), fait `git fetch` + `git checkout --detach <sha>` dans `/srv/rythme-et-frappe` (seuls `compose.prod.yaml`, `docker/caddy/`, `deploy/` y sont utiles : le code est dans l'image), puis `deploy/deploy.sh <sha>` :
  1. `docker compose pull` (images `:<sha>`) ;
  2. sauvegarde de la base (`deploy/backup-db.sh`) ;
  3. `docker compose run --rm php bin/console doctrine:migrations:migrate -n --allow-no-migration` ;
  4. `docker compose up -d --remove-orphans` (worker compris) ;
  5. contrôle de santé (`curl -fsS https://<domaine>/` et page de connexion) ; en cas d'échec, retour automatique au SHA précédent ;
  6. écrit `deploy/.current` et `deploy/.previous`, nettoie les images au-delà des trois dernières.
- Le script est aussi utilisable à la main en SSH (repli si GitHub est indisponible).
- **Retour arrière** : `workflow_dispatch` (ou `deploy.sh`) avec le SHA précédent. Les migrations doivent rester **compatibles avec la version N-1** (ajouts de colonnes nullables, suppressions différées d'une version) ; si une migration est incompatible, restaurer la sauvegarde prise à l'étape 2. En démo, la remise à zéro nocturne limite l'enjeu.
- **Écarté : build sur le serveur par `git pull`** (outils de build, dépendances de dev et accès réseau aux registres sur le serveur ; artefact déployé différent de celui testé).
- **Écarté : déploiement automatique sans approbation** (une démo devant un jury ne doit pas changer pendant une présentation).

### 12. Sauvegarde et exploitation

> **Modifiée par l'[amendement 1](#amendement-1--vps-partagé-2026-12-13) (2026-12-13)** : voir en fin de document.

- Les données de démo sont éphémères : **pas de sauvegarde hors site**. `deploy/backup-db.sh` (`mariadb-dump --single-transaction` compressé, conservé 7 jours dans `/srv/rythme-et-frappe-backups/`) sert au retour arrière d'un déploiement.
- À sauvegarder par l'utilisateur hors du serveur : le contenu de `app.env` (gestionnaire de mots de passe).
- Surveillance minimale : `docker compose ps`, `docker compose logs` (JSON), journal du timer (`journalctl -u rythme-demo-reset`) ; une sonde externe gratuite (ex. UptimeRobot) est facultative.
- Sessions PHP en fichiers dans le conteneur : un déploiement déconnecte les visiteurs et vide les paniers (acceptable pour une démo ; une session en base serait une évolution).

## Invariants préservés

- Montants en centimes `int` : aucun nouveau montant ; les journaux `payment` écrivent des centimes.
- UUIDv7 pour `User`, `Product`, `Order` inchangés ; `ResetPasswordRequest` a une clé entière (hors liste des entités à UUID, comme `OrderItem`), son lien `user_id` est en `BINARY(16)`.
- Snapshot `OrderItem` intact ; images des snapshots conservées (`delete_on_update` / `delete_on_remove` restent à `false`), même avec le nouveau namer.
- Transitions uniquement par le workflow : l'expiration passe par `OrderService::cancel()` ; la remise à zéro par `OrderFactory` (inchangé) ; le test d'architecture contre `->setMarking(` reste valable.
- `PaymentGatewayInterface` reste le seul point de contact des contrôleurs ; elle gagne `isAvailable()`.

## Alternatives écartées (complément)

- **Traefik** : découverte par étiquettes Docker et tableau de bord utiles pour plusieurs services, superflus pour une application ; configuration plus verbeuse que Caddy.
- **nginx + certbot** (retenu finalement pour le nginx de l'hôte, voir amendement 1) : configuration connue, mais renouvellement par tâche planifiée et rechargement à orchestrer, plus de pièces mobiles.
- **Caddy seul (sans nginx)** : réécrire les règles `/media/cache/` et perdre `limit_req` natif.
- **Fixtures en `require` et bundles actifs en prod** : Foundry, Faker et le chargeur de fixtures dans l'image servie au public, risque de purge accidentelle de la base.
- **Instantané SQL + archive d'images versionnés comme base de démo** : rapide et sans dépendances de dev, mais à régénérer à chaque migration et images binaires à stocker ; l'image `seeder` reste reproductible à partir du code.
- **Vérification d'email bloquant la connexion** : pénalise la découverte du site ; seule l'action à risque (commande, emails de commande) est bloquée.
- **Vérification d'email comme garde du workflow `checkout`** : mélange autorisation et règles de commande (ADR 0003).
- **`audit_trail` seul** comme journal d'audit : sans auteur.
- **Mot de passe de démo différent chaque nuit** : contraire à une page de démo publique.
- **Administrateur de démo restreint** (`DemoAccountGuardSubscriber`, liste blanche de routes, actions masquées pour `ROLE_DEMO`) : proposé puis écarté par l'utilisateur le 2026-12-11 au profit d'un administrateur complet, risque accepté (décision 7).
- **Seuil de couverture bloquant dès maintenant** : la couverture n'a jamais été mesurée ; fixer un seuil après une première mesure.

## Conséquences

- Nouvelles dépendances : `symfony/resend-mailer`, `symfonycasts/verify-email-bundle`, `symfonycasts/reset-password-bundle`, `symfony/scheduler`, `nelmio/security-bundle` (configurations écrites à la main si leurs recettes sont dans `recipes-contrib`).
- Deux migrations (13b) : colonne `app_user.is_verified` (`TINYINT(1) NOT NULL DEFAULT 0`, puis `UPDATE app_user SET is_verified = 1` pour les comptes existants) ; table `reset_password_request`. Aucune migration en 13c (index composite `customer_order (status, created_at)` facultatif, inutile à l'échelle de la démo).
- Nouvelles variables d'environnement : `APP_FAKE_PAYMENT_ENABLED`, `APP_DEMO_MODE`, `MAILER_FROM`, `DEMO_MAILER_DSN`, `TRUSTED_PROXIES`, `TRUSTED_HOSTS` (valeurs non secrètes par défaut dans `.env` / `.env.dev` / `.env.test`).
- Les points ouverts H1, M1, M2, B1, B3, B4, B-D, B-E, M-B, P1–P4, vérification d'email, mot de passe oublié, CGU, `DATABASE_URL`, pcov, épinglage de Mailpit, `Vary: Accept` et auteur des transitions (ADR 0004) sont clos par la réalisation des PR 13a–13d.

## Plan d'implémentation

Chaque lot se termine par `verificateur` ; les tests sont écrits par `testeur` dans la même PR. Les commandes s'exécutent avec `docker compose exec -u app php ...`.

### PR 13a — CI (`feature/18-ci-preprod`)

**Lot 1 — `devops`**
- `docker/php/Dockerfile` : pcov dans l'image de dev (désactivé par défaut, `pcov.enabled=0`, activé à la demande pour la couverture) ; `compose.yaml` inchangé.
- `.github/workflows/ci.yml` (jobs `qualite`, `tests`, décision 10) ; `.github/dependabot.yml` (composer, github-actions, docker ; hebdomadaire).
- `composer.json` : `name`, `description`.
- Si `composer audit` échoue sur une alerte existante : la traiter (mise à jour) plutôt que l'ignorer ; sinon `audit.ignore` commenté avec date.

**Lot 2 — `redacteur-docs`** : `docs/devops/github-actions.md` ; badge CI dans `README.md`.

Vérification : un push de l'utilisateur sur la branche rend la CI verte (PR ouverte).

### PR 13b — Comptes (`feature/19-comptes`)

**Lot 3 — `dev-symfony` : vérification d'email**
- `composer require symfonycasts/verify-email-bundle` (+ `config/packages/verify_email.yaml` si nécessaire, `lifetime: 3600`).
- `src/Entity/User.php` : `isVerified`, `markEmailVerified()`.
- `src/Security/EmailVerifier.php` (génération du lien signé, envoi du `TemplatedEmail`, validation), `src/Controller/VerifyEmailController.php` (`app_verify_email` GET `/verification-email`, `app_verify_email_pending` GET `/compte/verification`, `app_verify_email_resend` POST `/compte/verification/renvoyer`, CSRF + limiteur `verification_email`).
- `src/Security/Attribute/RequireVerifiedEmail.php` + `src/EventListener/RequireVerifiedEmailListener.php` ; attribut posé sur `CheckoutController` et `FakePaymentController`.
- `src/Service/CheckoutService.php` : refus `CheckoutException::emailNotVerified()`.
- `src/Controller/RegistrationController.php` / `src/Service/UserRegistration.php` : envoi après inscription.
- `src/Dto/RegistrationData.php` : `Assert\Regex` prénom / nom.
- `templates/emails/verify_email.{html,txt}.twig` (sans prénom), `templates/registration/verify_pending.html.twig`, bandeau dans `templates/account/index.html.twig` et `templates/cart/` / `templates/components/CartLiveComponent.html.twig` (bouton « Commander » remplacé par un lien vers la vérification).
- `config/packages/rate_limiter.yaml` : `verification_email`.
- `src/Factory/UserFactory.php` : vérifié par défaut, état `unverified()`.

**Lot 4 — `dev-symfony` : mot de passe oublié**
- `composer require symfonycasts/reset-password-bundle` (+ `config/packages/reset_password.yaml` : `lifetime: 3600`, `throttle_limit: 3600`, `enable_garbage_collection: true`).
- `src/Entity/ResetPasswordRequest.php`, `src/Repository/ResetPasswordRequestRepository.php`, `src/Controller/ResetPasswordController.php`, `src/Dto/ResetPasswordRequestData.php`, `src/Dto/ResetPasswordData.php` (contraintes de l'inscription), `src/Form/ResetPasswordRequestFormType.php`, `src/Form/ResetPasswordFormType.php`.
- Exclusion des comptes `ROLE_DEMO` (marqueur) ; `markEmailVerified()` après succès ; limiteur `password_reset` par IP.
- `templates/reset_password/{request,check_email,reset}.html.twig`, `templates/emails/reset_password.{html,txt}.twig`, lien dans `templates/security/login.html.twig`.

**Lot 5 — `migrations`** : une migration `is_verified` (+ `UPDATE` des comptes existants) et `reset_password_request` (FK `ON DELETE CASCADE`) ; `doctrine:schema:validate`.

**Lot 6 — `dev-symfony` : pages légales, démo, emails**
- `config/routes/legal.yaml` (`TemplateController`), `templates/legal/{terms,privacy,notice}.html.twig` (marqueurs `[À COMPLÉTER]`), liens dans `templates/base.html.twig` (pied de page), `src/Form/RegistrationFormType.php` (libellé avec lien).
- `src/Story/UserStory.php` : marqueur `ROLE_DEMO` sur les quatre comptes (aucune restriction du back-office), comptes vérifiés.
- `src/Entity/User.php` : `Assert\Regex` prénom / nom sur l'entité (appliqué aussi au back-office) ; `src/Dto/RegistrationData.php` : refus des adresses `@demo.test`.
- `src/Controller/DemoController.php` (`app_demo`, `/demo`, 404 si `APP_DEMO_MODE` ≠ 1) + `templates/demo/index.html.twig` ; bandeau dans `base.html.twig` (variable globale Twig `app_fake_payment_enabled`).
- `composer require symfony/resend-mailer:7.4.*` ; `config/packages/mailer.yaml` (transports `main` / `demo`), `src/EventSubscriber/DemoRecipientTransportSubscriber.php`, `config/services.yaml` (`app.mailer_from: '%env(MAILER_FROM)%'`), `.env` / `.env.dev` / `.env.test` (`MAILER_FROM`, `DEMO_MAILER_DSN` = Mailpit en dev, `null://null` en test, `APP_DEMO_MODE` ; `MAILER_DSN` de dev inchangé vers Mailpit, la clé Resend n'apparaît que dans `app.env` du serveur).

**Lot 7 — `testeur`**
- Vérification : inscription → email envoyé (sans prénom), lien valide → vérifié, lien altéré / expiré → refus, lien ouvert sans être connecté ; commande et paiement refusés (redirection) pour un compte non vérifié, accès au panier conservé ; `CheckoutService` refuse ; renvoi limité (429) et protégé par CSRF.
- Réinitialisation : réponse identique compte existant / inexistant ; jeton valide → nouveau mot de passe, ancienne session invalidée, compte vérifié ; jeton expiré / réutilisé ; compte `ROLE_DEMO` : aucun email, même réponse ; limiteur.
- Démo : administrateur de démo avec **tous** les droits (aucune régression des tests du back-office) ; `/demo` 404 quand `APP_DEMO_MODE=0`, 200 sinon ; routage `X-Transport: demo` pour `@demo.test`, `main` sinon ; inscription `@demo.test` refusée ; `Assert\Regex` du nom refusé aussi à l'édition dans le back-office.
- Pages légales : 200, liens présents dans le pied de page et le formulaire d'inscription.
- Fixtures : comptes de démo vérifiés et porteurs du marqueur `ROLE_DEMO`.

### PR 13c — Durcissement (`feature/20-durcissement`)

**Lot 8 — `dev-symfony`**
- Paiement factice : `src/Payment/PaymentGatewayInterface.php` (`isAvailable()`), `src/Payment/FakePaymentGateway.php` (`#[Autowire(env: 'bool:APP_FAKE_PAYMENT_ENABLED')]`), `src/Service/CheckoutService.php`, `src/Exception/CheckoutException.php`, `src/Controller/FakePaymentController.php` (404), `templates/checkout/index.html.twig` ; `.env` (`0`), `.env.dev` / `.env.test` (`1`).
- Limiteurs `checkout` et `payment` : `config/packages/rate_limiter.yaml`, `CheckoutController`, `FakePaymentController`.
- Expiration : `composer require symfony/scheduler` ; `src/Scheduler/MainSchedule.php`, `src/Message/ExpirePendingOrders.php`, `src/MessageHandler/ExpirePendingOrdersHandler.php`, `src/Service/PendingOrderExpirer.php`, `src/Command/ExpirePendingOrdersCommand.php`, `src/Repository/OrderRepository.php` (`findPendingPaymentCreatedBefore()`), `config/services.yaml` (`app.pending_order_ttl`).
- Images : `config/packages/vich_uploader.yaml` (`UniqidNamer`), `src/EventSubscriber/ProductImageSanitizer.php`.
- Limiteur `admin_write` (POST sous `^/admin`, ex. 60 / 10 min par utilisateur et IP) : `config/packages/rate_limiter.yaml`, `src/EventSubscriber/AdminWriteRateLimitSubscriber.php` (429), sans restreindre aucune action.
- Journaux : `config/packages/monolog.yaml` (canaux `payment`, `audit`, gestionnaire `audit` en prod), `src/EventSubscriber/AdminAuditSubscriber.php` (événements EasyAdmin après persistance / mise à jour / suppression, auteur par UUID, IP), `src/Service/PaymentService.php` (`#[WithMonologChannel('payment')]` ou argument `LoggerInterface $paymentLogger`), `src/EventSubscriber/OrderAuditSubscriber.php`.
- Prod : `config/packages/framework.yaml` (`when@prod` : `trusted_proxies`, `trusted_headers`, `trusted_hosts`) ; `.env` (`TRUSTED_PROXIES`, `TRUSTED_HOSTS` vides par défaut).
- CSP : `composer require nelmio/security-bundle`, `config/packages/nelmio_security.yaml` (Report-Only), `templates/base.html.twig` (nonce de l'importmap, `meta csp-nonce`).

**Lot 9 — `devops`**
- `compose.yaml` : ports en `127.0.0.1`, `DATABASE_URL` composé dans `php`, Mailpit épinglé, worker de dev facultatif pour `scheduler_default` (profil).
- `docker/nginx/app-locations.conf` (nouveau, blocs communs), `docker/nginx/default.conf` (inclusion), `docker/nginx/default.prod.conf` (nouveau : `realip`, `limit_req` dont une zone `admin` sur les POST de `^/admin`, `/uploads/` 404, maintenance), `Vary: Accept` sur `/media/cache/resolve/`.
- Facultatif (point ouvert umask) : entrypoint de dev lançant php-fpm après `umask 0022`.
- `docs/devops/docker-setup.md` mis à jour par `redacteur-docs`.

**Lot 10 — `testeur`**
- Paiement indisponible : `/commande` sans création de commande, `/paiement/simulation/...` 404 ; disponible : parcours actuel inchangé.
- Limiteurs 429 (checkout, paiement).
- Expiration : commande `pending_payment` antidatée (mise à jour DBAL dans le test) annulée après 24 h, pas avant ; commande payée entre-temps ignorée ; commande et handler appellent le service ; horloge `MockClock`.
- Sanitisation : image avec EXIF → plus d'EXIF après téléversement ; nom de fichier sans le nom d'origine.
- Audit : une transition journalise l'UUID de l'administrateur ; en CLI, `système` ; création / modification / suppression dans le back-office journalisées (entité, identifiant, auteur) ; limiteur `admin_write` → 429 au-delà du seuil ; `PaymentService` journalise sans email (`TestHandler` Monolog).
- Proxies (test unitaire de configuration ou fonctionnel avec `REMOTE_ADDR` du sous-réseau) : `getClientIp()` et `isSecure()`.
- Test d'architecture : aucun `->setMarking(` (existant) ; aucune route de `FakePaymentController` sans contrôle du flag.

### PR 13d — Déploiement (`feature/21-deploiement`)

**Lot 11 — `devops`**
- `docker/php/Dockerfile` multi-stage (décision 3), `docker/php/php.prod.ini`, `.dockerignore`.
- `compose.prod.yaml` (décision 2 : réseaux à sous-réseau fixe, volumes, journaux, profil `demo`, `env_file`, service `mailpit` épinglé, SMTP non publié, sans relais sortant), `docker/caddy/Caddyfile` (domaine, HSTS, `mail.<domaine>` → Mailpit avec `basic_auth`, empreinte bcrypt lue depuis `app.env`).
- `deploy/app.env.example` : `MAILER_DSN=resend+api://…` (sans valeur), `DEMO_MAILER_DSN=smtp://mailpit:1025`, `MAILPIT_AUTH_USER` / `MAILPIT_AUTH_HASH`.
- `deploy/reset-demo.sh` documenté aussi pour un usage à la demande (abus, avant une présentation).
- `deploy/deploy-gate.sh`, `deploy/deploy.sh`, `deploy/reset-demo.sh`, `deploy/backup-db.sh`, `deploy/systemd/rythme-demo-reset.{service,timer}`, page de maintenance statique.
- `.github/workflows/ci.yml` (job `image`), `.github/workflows/deploy.yml` (environnement `preprod`).

**Lot 12 — `redacteur-docs`** : `docs/devops/vps-preprod.md` (préparation du serveur : utilisateur `deploy`, Docker, pare-feu ; DNS du site et de Resend (DKIM, SPF, MX de retour, DMARC, vérification du domaine) ; création de `app.env` ; secrets GitHub ; premier déploiement ; remise à zéro ; rotation ; retour arrière ; dépannage), mise à jour de `docs/architecture/overview.md`, section « Démo » du `README.md`.

**Lot 13 — utilisateur + `devops`** : préparation du serveur selon la procédure, saisie des secrets par l'utilisateur, premier déploiement, essai d'une remise à zéro et d'un retour arrière.

**Lot 14 — `auditeur-securite`** : audit de la préproduction en ligne (TLS, en-têtes, CSP appliquée après Report-Only, ports exposés, `/_profiler` et `/uploads/` en 404, flags, Mailpit protégé, exclusion des comptes de démo du reset de mot de passe, limiteurs (dont `admin_write`), journal `audit`, secrets absents des journaux de CI), puis `verificateur`.

## Points ouverts

- Contenu juridique des pages légales (éditeur, contact, hébergeur) : à fournir par l'utilisateur.
- Risque accepté de l'administrateur de démo complet (décision 7) : à réévaluer si un abus survient (bascule possible vers une restriction).
- Quotas du plan gratuit Resend à revérifier à l'inscription.
- Orientation EXIF perdue au réencodage : acceptable, à revoir si des photos de smartphone sont téléversées.
- Purge des messages `failed` anciens et des comptes non vérifiés : à concevoir pour une future production (la remise à zéro nocturne y pourvoit en démo).
- Sessions en base (survie aux déploiements) : non retenu pour la démo.

## Amendement 1 — VPS partagé (2026-12-13)

- **Statut :** acceptée (option A choisie par l'utilisateur le 2026-12-13). Les décisions 2, 3, 4, 6, 8, 9, 11 et 12 restent valables sauf sur les points ci-dessous.

### Contexte

Constat sur le VPS réel : les ports 80 / 443 sont tenus par le **nginx de l'hôte avec Certbot**, qui sert **six autres sites**. Caddy (décision 2) ne peut pas les publier sans déplacer ces sites, ce qui est hors du périmètre du projet.

### Décision

- **Le nginx de l'hôte remplace Caddy** : TLS par Certbot (certificats du domaine et de `mail.<domaine>`), redirection HTTP → HTTPS, **HSTS progressif sans `includeSubDomains`** ni `preload` (comme la décision 4), `proxy_pass http://127.0.0.1:4005` avec `Host` conservé, `X-Forwarded-For $remote_addr` (**écrasé**, jamais `$proxy_add_x_forwarded_for`, sinon le client choisit son IP), `X-Forwarded-Proto $scheme`, `X-Forwarded-Port $server_port`. Pas de `X-Forwarded-Host` (inchangé).
- **Publication des ports** : le conteneur nginx de l'application publie seulement `127.0.0.1:4005` ; Mailpit seulement `127.0.0.1:4006` (interface web ; SMTP jamais publié), servi sur `mail.<domaine>` par le nginx de l'hôte et **protégé par mot de passe** (empreinte dans `app.env` ; l'authentification est de préférence portée par Mailpit lui-même pour couvrir aussi un accès local au port). Plus de service `caddy` ni de volumes `caddy_*`.
- **Réseau** : un réseau Docker à **sous-réseau fixe dédié au projet** (variable du fichier d'environnement, à choisir sans chevauchement avec les réseaux existants de l'hôte) ; les connexions arrivant par les ports publiés y entrent avec l'adresse de la **passerelle** de ce réseau, qui est le seul proxy de confiance : `TRUSTED_PROXIES` (Symfony) et `set_real_ip_from` (realip du nginx conteneur) = cette passerelle.
- **MariaDB dédiée** au projet (conteneur `database`, aucun port publié), indépendante d'une éventuelle base de l'hôte.
- **Images construites sur le VPS** (`docker compose build`) pour le premier déploiement ; la publication GHCR et le workflow `deploy` sont **conservés mais optionnels**, actifs seulement si la variable de dépôt `PREPROD_ENABLED` vaut `true`. Cela assouplit l'alternative écartée « build sur le serveur » (décision 11) : acceptable tant que la démo n'a qu'un serveur ; l'artefact construit localement n'est pas celui testé par la CI.
- **Production sans `.env.local`** : `APP_ENV=prod` et `APP_DEBUG=0` forcés par l'image et par `compose.prod.yaml` (un fichier local ne peut pas réactiver le débogage).
- **Chemins** (précisés le 2026-12-13 d'après le serveur réel, sans utilisateur `deploy`) : dépôt cloné dans `/home/john_david/TFE_BATTERIE/app` (propriétaire `john_david`), configuration `/home/john_david/TFE_BATTERIE/app.env` (600), htpasswd Mailpit et sauvegardes à côté ; les scripts ne codent aucun chemin (`APP_ENV_FILE`, par défaut le dossier parent du dépôt) ; timer `drumora-demo-reset` (décision 8, fichiers `.example`).

### Conséquences

- La configuration du nginx de l'hôte **vit sur le serveur**, hors déploiement automatique ; le dépôt n'en versionne qu'un modèle : `deploy/host-nginx/drumora.conf.example`. Les en-têtes de sécurité applicatifs restent posés par le nginx conteneur (`security-headers.conf`) ; seul HSTS est posé par l'hôte.
- Le renouvellement des certificats est celui de Certbot déjà en place (aucune tâche propre au projet).
- Une erreur dans la configuration de l'hôte peut **couper les six autres sites** : toujours `nginx -t` avant `systemctl reload nginx`, jamais de `restart` à l'aveugle.
- Le compte `deploy` (clé de CI restreinte) **ne peut pas modifier la configuration de l'hôte** (ni `/etc/nginx`, ni `sudo nginx`) : seules les opérations Docker du projet lui sont permises.
- Toute personne ou tout processus de l'hôte capable de joindre `127.0.0.1:4005` est traité comme le proxy de confiance (peut forger `X-Forwarded-For`) : accepté, l'hôte étant de confiance.
- Lots 11 à 14 à ajuster : `compose.prod.yaml` sans Caddy, `docker/caddy/` supprimé, modèle nginx hôte, `app.env.example` (sous-réseau, ports), `docs/devops/vps-preprod.md` (procédure Certbot / nginx hôte), audit en ligne incluant l'absence d'impact sur les autres sites.
- Alternatives écartées : **Caddy sur d'autres ports derrière le nginx hôte** (double TLS / double proxy sans bénéfice) ; **déplacer les six sites derrière Caddy** (risque et périmètre hors projet) ; **base MariaDB partagée de l'hôte** (couplage des sauvegardes, des versions et des droits).
