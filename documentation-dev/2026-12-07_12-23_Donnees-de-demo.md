# Données de démo (étape 5)

- **Date** : 2026-12-07 12:23
- **Branche** : feature/09-donnees-demo

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, relecture, rédaction de la fiche, mise à jour de `MEMORY.md`, `PLAN.md` et `JOURNAL.md` |
| testeur | sonnet | Stories Foundry (catalogue, utilisateurs), images générées avec GD, hachage des mots de passe, test de la Story — réussi ; bugs d'infrastructure des miniatures signalés |
| devops | sonnet | Bloc nginx `/media/cache/`, variante WebP native de LiipImagine — réussi ; umask de php-fpm non résolu |
| verificateur | haiku | Contrôle complet — ÉCHEC (`doctrine:fixtures:load` sur base peuplée) |
| testeur | sonnet | Purger de fixtures suspendant `FOREIGN_KEY_CHECKS` (dev/test) — réussi |
| verificateur | haiku | Revérification complète — OK |

**Échecs et reprises** : premier passage de `verificateur` en ÉCHEC : la purge de `doctrine:fixtures:load` butait sur la FK auto-référencée `category.parent_id` (RESTRICT, voulue par l'ADR 0001) ; renvoyé à `testeur` (agent d'origine), corrigé par un purger personnalisé, revérifié OK.

## Fichier(s) modifié(s)

- `src/Story/AppStory.php` — modifié
- `src/Story/CatalogStory.php` — créé
- `src/Story/UserStory.php` — créé
- `src/Story/DemoCatalog.php` — créé
- `src/Story/DemoImageGenerator.php` — créé
- `src/DataFixtures/AppFixtures.php` — modifié
- `src/DataFixtures/ForeignKeyChecksPurgerFactory.php` — créé
- `src/Factory/UserFactory.php` — modifié
- `config/services.yaml` — modifié
- `config/packages/liip_imagine.yaml` — modifié
- `docker/nginx/default.conf` — modifié
- `tests/Integration/Fixtures/DemoStoryTest.php` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `JOURNAL.md` — modifié
- `documentation-dev/2026-12-07_12-23_Donnees-de-demo.md` — créé

## Résumé des changements

- Catalogue déterministe : 5 catégories racines, 16 sous-catégories, 63 produits (marques réelles, descriptions en français, prix en centimes, 4 en rupture, 2 inactifs).
- Comptes de démo (mot de passe factice `demo1234`, haché) : `admin@demo.test` (`ROLE_ADMIN`), `claire@demo.test`, `thomas@demo.test`, `amina@demo.test`.
- Images 800×800 générées avec GD au chargement des fixtures dans `public/uploads/products/` (dossier recréé s'il manque) ; aucune image téléchargée ni versionnée ; en test : `var/test-demo-images`.
- `AppFixtures` conservée comme simple appel à `AppStory` (DoctrineFixturesBundle ne détecte pas la Story seule).
- Purger de fixtures (dev/test) suspendant `FOREIGN_KEY_CHECKS` pendant la purge, par décoration du purger du bundle : `doctrine:fixtures:load -n` fonctionne sur base peuplée.
- Miniatures : nginx laisse passer `/media/cache/` vers Symfony ; WebP natif de LiipImagine (`webp.generate: true`) : JPEG ou WebP selon l'en-tête `Accept`, avec le bon type MIME.

## Raison

Étape 5 du `PLAN.md` : jeu de données réaliste et stable pour le catalogue (étape 6) et les étapes suivantes ; validation de bout en bout des miniatures.

## Vérification

`verificateur` : **OK** (second passage) — `doctrine:fixtures:load -n` deux fois de suite (code 0), comptes conformes, `@@FOREIGN_KEY_CHECKS` = 1, `schema:validate` OK, `lint:container` dev et prod, `lint:twig`, `lint:yaml` OK, PHPUnit 51 tests / 479 assertions, miniature WebP servie en `200 image/webp`, contrôles statiques conformes.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « Décisions » (données de démo, purger, WebP Liip), « Points ouverts » (dossier d'uploads et test webp retirés ; umask php-fpm précisé ; `Vary: Accept`).  `PLAN.md` : étape 5 cochée.

## Message de commit proposé

```
feat: données de démo (catalogue batterie et percussions, utilisateurs, images GD), purger de fixtures et miniatures WebP
```
