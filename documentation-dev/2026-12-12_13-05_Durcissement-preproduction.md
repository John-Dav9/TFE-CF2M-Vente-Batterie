# PR 13c — Durcissement de la préproduction

- **Date** : 2026-12-12 13:05
- **Branche** : feature/21-durcissement

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration (lots 8 à 10 de l'ADR 0005), `/csp-report` ajouté à la zone nginx `sensible`, correctif de l'en-tête superposé (bandeau de démo) et du menu, fiche, journal, mémoire |
| dev-symfony | sonnet (Sonnet 5.5) | lot 8 : paiement factice sous drapeau + bandeau, limiteurs `checkout` / `payment` / `admin_write`, expiration des `pending_payment` (Scheduler), `UniqidNamer` + `ProductImageSanitizer`, journaux `payment` / `audit`, proxies / hôtes de confiance, CSP Nelmio en Report-Only ; 609 tests |
| devops | sonnet (Sonnet 5.5) | lot 9 : ports dev en 127.0.0.1, `DATABASE_URL` composée, Mailpit épinglé, worker sous profil, nginx factorisé (`app-locations.conf`) + `default.prod.conf`, CI : `importmap:audit` avec nouvelles tentatives, `mariadb:11.4` épinglée par empreinte |
| redacteur-docs | haiku (Haiku 5.5) | `docs/devops/docker-setup.md`, `docs/devops/github-actions.md` |
| testeur | sonnet (Sonnet 5.5) | lot 10 : 38 tests ; 2 bugs corrigés dans `AdminAuditSubscriber` (id nul à la suppression, suppression refusée journalisée) |
| verificateur | haiku (Haiku 5.5) | OK : 657 tests, 2651 assertions, 0 dépréciation ; lints (dont conteneur prod), PHPStan, cs-check, audit, schéma, scheduler, nginx, ports |

**Échecs et reprises** : `dev-symfony` a écrasé le `.env.local` non versionné (APP_SECRET de dev régénéré, sessions invalidées) ; bandeau qui recouvrait l'en-tête de l'accueil et libellés du menu sur deux lignes (signalés par l'utilisateur, corrigés par la session principale).

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `.env` — modifié
- `.env.dev` — modifié
- `.env.test` — modifié
- `.github/workflows/ci.yml` — modifié
- `assets/styles/app.css` — modifié
- `compose.yaml` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `config/bundles.php` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/monolog.yaml` — modifié
- `config/packages/rate_limiter.yaml` — modifié
- `config/packages/twig.yaml` — modifié
- `config/packages/vich_uploader.yaml` — modifié
- `config/reference.php` — modifié
- `config/services.yaml` — modifié
- `docker/nginx/default.conf` — modifié
- `docs/devops/docker-setup.md` — modifié
- `docs/devops/github-actions.md` — modifié
- `src/Controller/CheckoutController.php` — modifié
- `src/Controller/FakePaymentController.php` — modifié
- `src/Exception/CheckoutException.php` — modifié
- `src/Payment/FakePaymentGateway.php` — modifié
- `src/Payment/PaymentGatewayInterface.php` — modifié
- `src/Repository/OrderRepository.php` — modifié
- `src/Service/CheckoutService.php` — modifié
- `src/Service/PaymentService.php` — modifié
- `symfony.lock` — modifié
- `templates/base.html.twig` — modifié
- `templates/checkout/index.html.twig` — modifié
- `templates/payment/fake.html.twig` — modifié
- `tests/Unit/Payment/FakePaymentGatewayTest.php` — modifié
- `config/packages/nelmio_security.yaml` — créé
- `config/routes/nelmio_security.yaml` — créé
- `docker/nginx/app-locations.conf` — créé
- `docker/nginx/default.prod.conf` — créé
- `src/Command/ExpirePendingOrdersCommand.php` — créé
- `src/EventSubscriber/AdminAuditSubscriber.php` — créé
- `src/EventSubscriber/AdminWriteRateLimitSubscriber.php` — créé
- `src/EventSubscriber/OrderAuditSubscriber.php` — créé
- `src/EventSubscriber/ProductImageSanitizer.php` — créé
- `src/Message/ExpirePendingOrders.php` — créé
- `src/MessageHandler/ExpirePendingOrdersHandler.php` — créé
- `src/Scheduler/MainSchedule.php` — créé
- `src/Service/AuditAuthor.php` — créé
- `src/Service/PendingOrderExpirer.php` — créé
- `templates/checkout/closed.html.twig` — créé
- `tests/Architecture/FakePaymentControllerFlagTest.php` — créé
- `tests/Functional/Durcissement/JournalAuditAdminTest.php` — créé
- `tests/Functional/Durcissement/LimiteursTest.php` — créé
- `tests/Functional/Durcissement/PaiementIndisponibleTest.php` — créé
- `tests/Functional/Durcissement/PolitiqueCspTest.php` — créé
- `tests/Functional/Durcissement/TeleversementImageTest.php` — créé
- `tests/Integration/Durcissement/ExpirationCommandesTest.php` — créé
- `tests/Integration/Durcissement/JournalAuditServiceTest.php` — créé
- `tests/Unit/Config/ProxysDeConfianceTest.php` — créé
- `tests/Unit/EventSubscriber/ProductImageSanitizerTest.php` — créé

## Résumé des changements

- Paiement factice actif seulement si `APP_FAKE_PAYMENT_ENABLED=1` (sinon « Commandes fermées », simulation en 404) ; bandeau « Site de démonstration — aucun paiement réel ».
- Limiteurs `checkout`, `payment`, `admin_write` (429) ; expiration automatique des `pending_payment` après 24 h (toutes les 15 min, commande `app:orders:expire-pending`).
- Images téléversées : nom aléatoire (`UniqidNamer`) et réencodage GD (EXIF supprimé).
- Journaux `payment` et `audit` (transitions, actions EasyAdmin, auteur par UUID, sans donnée personnelle) ; `/csp-report` journalisé.
- Prod : `trusted_proxies` / `trusted_headers` / `trusted_hosts` ; CSP Nelmio en Report-Only avec nonces.
- Docker / nginx : ports en 127.0.0.1, source unique des identifiants de base, configuration nginx de préproduction (realip, `limit_req`, `/uploads/` 404, maintenance).
- CI : `importmap:audit` tolérant aux refus de l'API GitHub (pas aux vulnérabilités).
- En-tête : bandeau et en-tête groupés (`.site-top`), menu horizontal à partir de 1280 px, libellés sans retour à la ligne.

## Raison

Lots 8 à 10 de l'ADR 0005 : rendre la démo publique sûre avant le déploiement (13d).

## Vérification

`verificateur` : OK — 657 tests, 2651 assertions, aucune dépréciation ; `lint:container` dev et prod, `lint:twig`, `lint:yaml`, `composer validate`, `composer audit`, PHPStan niveau 8, cs-check, `schema:validate`, `nginx -t`, `docker compose config` ; pages 200, CSP Report-Only, bandeau, miniatures 302 (`Vary: Accept`) puis 200, `/index.php` 404, ports sur 127.0.0.1.

## Mémoire

`.claude/MEMORY.md` : Point de reprise, décisions (13c réalisée, en-tête), points ouverts (CSP à appliquer, umask reformulé, image MariaDB de la CI).

## Message de commit proposé

```
feat: durcissement de la préproduction (paiement factice sous drapeau, bandeau de démo, limiteurs, expiration des commandes, sanitisation des images, journaux d'audit, proxies, CSP Report-Only, compose et nginx durcis, CI fiabilisée)
```
