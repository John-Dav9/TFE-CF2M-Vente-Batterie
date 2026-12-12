# Refonte graphique DRUMORA

- **Date** : 2026-12-12 00:11
- **Branche** : feature/20-refonte-graphique

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | lecture de la charte PDF, export Figma (logo, monogramme, favicon, 5 photos, 11 maquettes de pages), SVG nettoyés (`assets/images/brand/`), orchestration, liste des images manquantes, fiche, journal, mémoire |
| dev-symfony | sonnet (Sonnet 5.5) | polices Space Grotesk / Inter, `app.css` réécrit sur variables, accueil et pages alignés sur les maquettes, emails, renommage « Rythme & Frappe » → DRUMORA, tests adaptés |
| redacteur-docs | haiku (Haiku 5.5) | `README.md` et `docs/architecture/overview.md` (nom, section « Front-end et identité visuelle ») |
| verificateur | haiku (Haiku 5.5) | OK : 599 tests, 2425 assertions, 0 dépréciation ; lints, PHPStan, cs-check, asset-map, curl 200 |

**Échecs et reprises** : `dev-symfony` a eu 5 tests en échec (textes et sélecteurs changés), corrigés par lui-même ; maquettes des pages transmises en cours de mission (`SendMessage`).

## Fichier(s) modifié(s)

- `.env` — modifié
- `README.md` — modifié
- `assets/fonts/OFL-Fredoka.txt` — supprimé
- `assets/fonts/OFL-Nunito.txt` — supprimé
- `assets/fonts/fredoka-latin-600-normal.woff2` — supprimé
- `assets/fonts/fredoka-latin-700-normal.woff2` — supprimé
- `assets/fonts/nunito-latin-400-normal.woff2` — supprimé
- `assets/fonts/nunito-latin-700-normal.woff2` — supprimé
- `assets/fonts/nunito-latin-800-normal.woff2` — supprimé
- `assets/styles/app.css` — modifié
- `docs/architecture/overview.md` — modifié
- `src/Controller/Admin/DashboardController.php` — modifié
- `src/Controller/HomeController.php` — modifié
- `src/EventSubscriber/OrderPaidEmailSubscriber.php` — modifié
- `src/EventSubscriber/OrderRefundedEmailSubscriber.php` — modifié
- `src/EventSubscriber/OrderShippedEmailSubscriber.php` — modifié
- `src/Security/EmailVerifier.php` — modifié
- `src/Service/PasswordResetService.php` — modifié
- `templates/_partials/product_card.html.twig` — modifié
- `templates/account/index.html.twig` — modifié
- `templates/base.html.twig` — modifié
- `templates/cart/index.html.twig` — modifié
- `templates/catalogue/index.html.twig` — modifié
- `templates/checkout/index.html.twig` — modifié
- `templates/components/AddToCartButtonComponent.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `templates/demo/index.html.twig` — modifié
- `templates/emails/order_confirmation.html.twig` — modifié
- `templates/emails/order_confirmation.txt.twig` — modifié
- `templates/emails/order_refunded.html.twig` — modifié
- `templates/emails/order_refunded.txt.twig` — modifié
- `templates/emails/order_shipped.html.twig` — modifié
- `templates/emails/order_shipped.txt.twig` — modifié
- `templates/emails/reset_password.html.twig` — modifié
- `templates/emails/reset_password.txt.twig` — modifié
- `templates/emails/verify_email.html.twig` — modifié
- `templates/emails/verify_email.txt.twig` — modifié
- `templates/home/index.html.twig` — modifié
- `templates/legal/notice.html.twig` — modifié
- `templates/legal/privacy.html.twig` — modifié
- `templates/legal/terms.html.twig` — modifié
- `templates/order/index.html.twig` — modifié
- `templates/order/show.html.twig` — modifié
- `templates/payment/fake.html.twig` — modifié
- `templates/registration/register.html.twig` — modifié
- `templates/registration/verify_pending.html.twig` — modifié
- `templates/reset_password/request.html.twig` — modifié
- `templates/reset_password/reset.html.twig` — modifié
- `templates/security/login.html.twig` — modifié
- `tests/Functional/CatalogueControllerTest.php` — modifié
- `tests/Functional/CheckoutControllerTest.php` — modifié
- `tests/Functional/EmailVerificationTest.php` — modifié
- `tests/Integration/EventSubscriber/OrderPaidSubscribersTest.php` — modifié
- `tests/Integration/Service/OrderServiceShipRefundTest.php` — modifié
- `tests/Integration/Twig/Components/CartLiveComponentTest.php` — modifié
- `assets/fonts/OFL-Inter.txt` — créé
- `assets/fonts/OFL-SpaceGrotesk.txt` — créé
- `assets/fonts/inter-latin-400-normal.woff2` — créé
- `assets/fonts/inter-latin-600-normal.woff2` — créé
- `assets/fonts/inter-latin-700-normal.woff2` — créé
- `assets/fonts/inter-latin-ext-400-normal.woff2` — créé
- `assets/fonts/inter-latin-ext-600-normal.woff2` — créé
- `assets/fonts/inter-latin-ext-700-normal.woff2` — créé
- `assets/fonts/space-grotesk-latin-700-normal.woff2` — créé
- `assets/fonts/space-grotesk-latin-ext-700-normal.woff2` — créé
- `assets/images/brand/favicon.svg` — créé
- `assets/images/brand/monogramme-carbone.svg` — créé
- `assets/images/brand/monogramme-clair.svg` — créé
- `assets/images/home/batteries-acoustiques.webp` — créé
- `assets/images/home/batteries-electroniques.webp` — créé
- `assets/images/home/cymbales.webp` — créé
- `assets/images/home/hero.webp` — créé
- `assets/images/home/percussions.webp` — créé

## Résumé des changements

- Identité DRUMORA (charte v1.0, Figma `W0srZwt77DjjdCNUlN6XNM`) : carbone `#141416`, orange `#FF6933`, ivoire `#F5F3EF` ; Space Grotesk 700 (titres) et Inter 400/600/700 (texte), woff2 latin + latin-ext auto-hébergés avec licences OFL ; Fredoka / Nunito supprimées.
- Logo : monogramme SVG nettoyé (clair / carbone) + mot « DRUM/ORA » en texte ; favicon SVG ; orange Figma `#FF790F` harmonisé sur `#FF6933`.
- Accueil selon la maquette V2 : hero photo, 4 univers (sous-catégories réelles), « Trouvez votre fréquence. », « Les essentiels du rythme. » (4 produits réels), « Votre son. Votre signature. », pied de page en colonnes ; 5 photos Figma en WebP (`assets/images/home/`).
- Catalogue (panneau « Filtrer »), fiche produit, panier, commande, paiement (2 colonnes avec « Votre commande »), connexion, compte alignés sur les maquettes ; emails HTML refaits (polices de repli).
- Renommage « Rythme & Frappe » → DRUMORA (gabarits, emails, back-office, `.env` `MAILER_FROM=boutique@drumora.test`, tests, docs).
- Contrastes : gris de charte `#777780` réservé au non-textuel (4,0:1 sur ivoire), texte secondaire `#5F5F68` ; orange jamais en texte sur fond clair.
- Omis (fonctions absentes) : recherche, filtres prix / stock, pages À propos et Contact, page 404 personnalisée, couleur orange dans EasyAdmin.

## Raison

Remplacer l'identité violette provisoire par la charte DRUMORA fournie par l'utilisateur, avant le durcissement (13c) et le déploiement (13d).

## Vérification

`verificateur` : OK — 599 tests, 2425 assertions, aucune dépréciation ; `lint:container`, `lint:twig`, `lint:yaml`, PHPStan niveau 8, `cs-check` OK ; polices et images mappées ; pages et ressources en 200. Contrôle visuel dans un navigateur à faire par l'utilisateur.

## Mémoire

`.claude/MEMORY.md` : Point de reprise, décision « Identité visuelle » remplacée, catalogue (nom affiché), points ouverts (photos produits, 404, EasyAdmin, `composer.json` `name`).

## Message de commit proposé

```
feat: refonte graphique DRUMORA (charte, Space Grotesk / Inter, accueil et pages alignés sur les maquettes, emails)
```
