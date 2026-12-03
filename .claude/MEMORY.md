# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-03** — Branche `Feature/05docker`. Dépôt toujours en pré-installation : documentation et configuration uniquement (`README.md`, cahier des charges, `CLAUDE.md`, `PLAN.md`, `RESUME.md`, `PREREQUIS.md`, `.gitattributes`, `.gitignore`, `.claude/`, `documentation-dev/`). Étape 0 close : famille d'instruments (batterie et percussions), public cible et langues (fr + en, nl, es) dans « Décisions ». Reste ouverte la catégorie d'instrument (avant l'étape 4). Environnement vérifié le 2026-11-30 : Docker 29.9.3, Compose v5.7.1, ports 8000/8080/8025/3306 libres. Aucun squelette Symfony, aucun `compose.yaml`, aucun test. Prochaine étape : étape 1 (stack Docker, agent `devops`) de `PLAN.md`.

## À faire

- [ ] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [ ] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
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

## Points ouverts

- Catégorie / type d'instrument dans le modèle de données (exigé par le cahier des charges) : **à définir avant l'étape 4**.
