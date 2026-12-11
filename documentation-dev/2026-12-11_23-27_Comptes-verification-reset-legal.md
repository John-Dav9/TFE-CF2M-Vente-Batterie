# Comptes : vérification d'email, mot de passe oublié, pages légales, démo (étape 13, PR 13b)

- **Date** : 2026-12-11 23:27
- **Branche** : feature/19-comptes

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | Orchestration, contrôle intermédiaire de la suite après migration, repérage du commit local au message erroné, fiche, journal, mémoire |
| dev-symfony | sonnet | L3 vérification d'email (verify-email-bundle, `#[RequireVerifiedEmail]`, renvoi limité) et L4 mot de passe oublié (reset-password-bundle, sans énumération, comptes `ROLE_DEMO` exclus, reset = email vérifié) |
| migrations | sonnet | L5 : `Version20261211214544` (`is_verified` + `UPDATE` des comptes existants, table `reset_password_request` en CASCADE), appliquée en dev et test |
| dev-symfony | sonnet | L6 : pages légales (`TemplateController`, marqueurs `[À COMPLÉTER]`), `/demo` (`APP_DEMO_MODE`), `ROLE_DEMO` dans `UserStory`, Resend + transport `demo` (`X-Transport`), refus de `@demo.test`, regex prénom / nom sur `User` |
| testeur | sonnet | L7 : +96 tests (599), aucun bug ; dépréciation `validateEmailConfirmation()` signalée |
| dev-symfony | sonnet | Remplacement par `validateEmailConfirmationFromRequest()` — 0 dépréciation |
| verificateur | haiku | Verdict OK |

**Échecs et reprises** : pendant L6, `dev-symfony` a lancé deux suites PHPUnit en parallèle (processus non tué par un `timeout`), corrompant `app_test` ; base réparée par l'agent, suite finale verte. `verificateur` a constaté `app_test` désynchronisée avant sa suite (resynchronisée pendant la suite), cause non identifiée.

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `.env` — modifié
- `.env.dev` — modifié
- `.env.test` — modifié
- `assets/styles/app.css` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `config/bundles.php` — modifié
- `config/packages/mailer.yaml` — modifié
- `config/packages/rate_limiter.yaml` — modifié
- `config/packages/reset_password.yaml` — créé
- `config/packages/twig.yaml` — modifié
- `config/packages/verify_email.yaml` — créé
- `config/reference.php` — modifié
- `config/routes/legal.yaml` — créé
- `config/services.yaml` — modifié
- `migrations/Version20261211214544.php` — créé
- `src/Controller/CheckoutController.php` — modifié
- `src/Controller/DemoController.php` — créé
- `src/Controller/FakePaymentController.php` — modifié
- `src/Controller/RegistrationController.php` — modifié
- `src/Controller/ResetPasswordController.php` — créé
- `src/Controller/VerifyEmailController.php` — créé
- `src/Dto/RegistrationData.php` — modifié
- `src/Dto/ResetPasswordData.php` — créé
- `src/Dto/ResetPasswordRequestData.php` — créé
- `src/Entity/ResetPasswordRequest.php` — créé
- `src/Entity/User.php` — modifié
- `src/EventListener/RequireVerifiedEmailListener.php` — créé
- `src/EventSubscriber/DemoRecipientTransportSubscriber.php` — créé
- `src/Exception/CheckoutException.php` — modifié
- `src/Factory/UserFactory.php` — modifié
- `src/Form/RegistrationFormType.php` — modifié
- `src/Form/ResetPasswordFormType.php` — créé
- `src/Form/ResetPasswordRequestFormType.php` — créé
- `src/Repository/ResetPasswordRequestRepository.php` — créé
- `src/Security/Attribute/RequireVerifiedEmail.php` — créé
- `src/Security/EmailVerifier.php` — créé
- `src/Service/CheckoutService.php` — modifié
- `src/Service/PasswordResetService.php` — créé
- `src/Service/UserRegistration.php` — modifié
- `src/Story/UserStory.php` — modifié
- `symfony.lock` — modifié
- `templates/account/index.html.twig` — modifié
- `templates/base.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `templates/demo/index.html.twig` — créé
- `templates/emails/reset_password.html.twig` — créé
- `templates/emails/reset_password.txt.twig` — créé
- `templates/emails/verify_email.html.twig` — créé
- `templates/emails/verify_email.txt.twig` — créé
- `templates/legal/notice.html.twig` — créé
- `templates/legal/privacy.html.twig` — créé
- `templates/legal/terms.html.twig` — créé
- `templates/registration/verify_pending.html.twig` — créé
- `templates/reset_password/check_email.html.twig` — créé
- `templates/reset_password/request.html.twig` — créé
- `templates/reset_password/reset.html.twig` — créé
- `templates/security/login.html.twig` — modifié
- `tests/Functional/Admin/AdminDemoAccessTest.php` — créé
- `tests/Functional/Admin/AdminUserTest.php` — modifié
- `tests/Functional/DemoPageTest.php` — créé
- `tests/Functional/EmailVerificationTest.php` — créé
- `tests/Functional/LegalPagesTest.php` — créé
- `tests/Functional/RegistrationControllerTest.php` — modifié
- `tests/Functional/ResetPasswordControllerTest.php` — créé
- `tests/Integration/EventSubscriber/DemoTransportRoutingTest.php` — créé
- `tests/Integration/Fixtures/DemoStoryTest.php` — modifié
- `tests/Integration/Service/CheckoutServiceTest.php` — modifié
- `tests/Unit/EventSubscriber/DemoRecipientTransportSubscriberTest.php` — créé
- `JOURNAL.md` — modifié
- `documentation-dev/2026-12-11_23-27_Comptes-verification-reset-legal.md` — créé

## Résumé des changements

- **Vérification d'email** : lien signé à l'inscription, validation sans session (`?id=<uuid>`), commande et paiement bloqués (303 vers `/compte/verification`) tant que l'email n'est pas confirmé, connexion autorisée, renvoi CSRF + limiteur `verification_email` (3 / h), bandeau du compte et bouton du panier adaptés.
- **Mot de passe oublié** : `/mot-de-passe-oublie`, réponse identique (compte inconnu, démo, déjà demandé, relais en échec), jeton retiré de l'URL, usage unique, 1 h, limiteur `password_reset` (5 / h), reset = email vérifié, comptes `ROLE_DEMO` exclus.
- **Pages légales** : `/conditions-generales`, `/confidentialite`, `/mentions-legales` (contenu à compléter, Resend cité comme sous-traitant), liées depuis le pied de page et la case `agreeTerms`.
- **Démo** : `/demo` si `APP_DEMO_MODE=1` (1 en dev, 0 par défaut), `ROLE_DEMO` marqueur sur les 4 comptes (admin de démo complet), emails `@demo.test` aiguillés vers le transport `demo` (Mailpit), inscription `@demo.test` refusée.
- **Resend** : `symfony/resend-mailer` 7.4, aucun DSN réel versionné ; variables `MAILER_FROM`, `DEMO_MAILER_DSN`, `DEMO_MAILBOX_URL`, `LEGAL_*`.
- **Tests** : 503 → 599.

## Raison

ADR 0005 (décisions 5, 6, 7), bloquants d'audit B3 / M-B (email non vérifié), réinitialisation de mot de passe et pages légales requises avant la préproduction en démo publique.

## Vérification

`verificateur` : **OK** — 599 tests, 2425 assertions, 0 dépréciation ; lints conteneur / Twig (43) / YAML (37) ; schéma synchronisé dev / test ; 3 migrations, 0 en attente ; `composer validate` / `audit` OK ; PHPStan 0 erreur ; cs-check 0 fichier ; fixtures OK ; pages légales, `/demo`, `/mot-de-passe-oublie` en 200 ; aucun secret réel versionné.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » ; « Points ouverts » : synchronisation d'`app_test` à surveiller, `src/Story` et Foundry dans l'image `--no-dev`, `app.demo_password` à garder égal à `UserStory`, bandeau « site de démonstration » non fait. (Les lignes « Refonte DRUMORA » proviennent d'une autre session, non modifiées.)

## Message de commit proposé

```
feat: vérification d'email avant commande, mot de passe oublié, pages légales, page /demo, ROLE_DEMO et transport email demo (Resend)
```
