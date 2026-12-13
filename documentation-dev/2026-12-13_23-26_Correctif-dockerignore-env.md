# Correctif : `.env` exclu du contexte de build Docker

- **Date** : 2026-12-13 23:26
- **Branche** : feature/23-mise-en-ligne

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | diagnostic (journal du job CI « Images » de la PR #19), correctif, construction des trois cibles depuis un clone neuf sans cache, fiche, journal, mémoire |

**Échecs et reprises** : la PR #19 a été fusionnée alors que son job CI « Images » échouait (`"/.env": not found`) ; la CI de `main` (fd1bdf6) échoue de même ; échec constaté aussi sur le VPS au premier `deploy.sh`.

## Fichier(s) modifié(s)

- `.dockerignore` — modifié

## Résumé des changements

- `!.env` ajouté après `*.env` : ce motif couvrait aussi le `.env` racine (« * » peut être vide), alors que le Dockerfile le copie (cible `code`, ligne 44).

## Raison

La ligne `*.env` (exclusion des copies de `app.env`) a été ajoutée lors de l'adaptation au nginx de l'hôte, après les essais de construction de `devops` ; la vérification finale ne reconstruisait pas les images (consigne de la session principale) ; seule la CI l'a vu.

## Vérification

Clone neuf de `origin/main` + correctif, `docker build --no-cache` des cibles `prod`, `nginx-prod`, `seeder` : OK (1,08 Go, 85 Mo, 1,26 Go). Image `prod` : `bin/console about` → Environment prod, Debug false ; ni `.env.local` ni `.env.test`. `.env` contrôlé : valeurs de dev seulement (`APP_SECRET` vide, mot de passe de base de dev, Mailpit de dev, mentions légales « À COMPLÉTER »). `verificateur` : sans objet (aucun code PHP, Twig ou configuration Symfony modifié).

## Mémoire

`.claude/MEMORY.md` : Point de reprise ; règle « ne jamais fusionner une PR dont une vérification échoue ».

## Message de commit proposé

```
fix: .dockerignore exclut le .env racine (*.env), nécessaire au build des images de production
```
