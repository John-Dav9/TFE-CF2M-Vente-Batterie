# TP-WEB2026-Symfony-With-Claude

Création d'un site d'e-commerce factice sur les instruments de musique pour les 2 classes de Webdev 2026.

## Projet instruments de musique

Choix de la famille ou des sortes d'instruments :

[Batterie et percussions]

## Liste des commandes claudes

- [Complètes](https://github.com/WebDevCF2m2026/Cours-Claude-Code-novembre-2026/blob/main/README.md)
- [Résumé](RESUME.md)

## Prérequis à installer

[Prérequis à installer pour le projet](PREREQUIS.md)

## Plan pour bien débuter

[Plan pour débuter](PLAN.md)

# E-Commerce Sandbox (Symfony 7.4 LTS)

[![CI](https://github.com/John-Dav9/TFE-CF2M-Vente-Batterie/actions/workflows/ci.yml/badge.svg)](https://github.com/John-Dav9/TFE-CF2M-Vente-Batterie/actions/workflows/ci.yml)

**Objectif** : Présentation d'une famille d'instruments de musique [Batterie et percussions] Ce dépôt contient une plateforme e-commerce factice (sandbox / démonstrateur technique) construite avec **Symfony 7.4 LTS**.
L'objectif est de produire un code de qualité production (architecture propre, typage strict, transactions ACID) tout en simulant les processus externes lourds (paiement, expédition, emails).

**Identité** : le site s'appelle **DRUMORA** (slogan « L'essence du rythme. »). Charte graphique et polices : voir [overview.md](docs/architecture/overview.md#front-end-et-identité-visuelle).

**Public cible** : Passionnés de musique et [Batterie et percussions].

**Langue du projet** : Ce projet se fait entièrement en français : code (commentaires, messages de validation, noms de commits), documentation, et échanges. Il sera traduit dans un second temps en anglais, néerlandais et espagnol (le français restant la langue principale).

**Stack** : Symfony 7.4 LTS --webapp | PHP 8.5 | MariaDB 11.4 | Docker en development | ImportMap | AssetMapper | Symfony UX.

**Stack Docker de dev** :

En `WSL` sous Windows 11, utilisation d'images Docker

5 services : `nginx`, `php` (8.5-fpm), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit).

- **Langage :** PHP 8.5+ (`declare(strict_types=1);` obligatoire en haut de chaque fichier PHP).
- **ORM :** Doctrine ORM 3.x (Migrations obligatoires, aucun `doctrine:schema:update --force`).
- **Front-end :** Twig + **AssetMapper** (zéro Node.js / Webpack) + **Symfony UX** (`ux-twig-component`, `ux-live-component`, `ux-turbo`).
- **Gestion des Images :** `VichUploaderBundle` + `LiipImagineBundle` pour la génération de miniatures, stockées dans `public/uploads/products/`.
- **Back-office :** `EasyAdminBundle` 5.

**Environnements** : dev (Docker local) → préproduction (VPS de démonstration, déploiement par script ; GitHub Actions en option) | La production se fera dans un second temps.

## Démarrage rapide (dev, Docker)

Prérequis : Docker avec le plugin Compose, WSL 2 recommandé (travailler dans le système de fichiers Linux).

```bash
docker compose up -d --build                                          # 5 services : nginx, php, database, phpmyadmin, mailer
docker compose exec -u app php composer install                       # si vendor/ est absent
docker compose exec -u app php php bin/console doctrine:migrations:migrate -n
docker compose exec -u app php php bin/console doctrine:fixtures:load -n   # données de démo (purge la base app)
docker compose exec -u app php php bin/phpunit                        # tests
```

- Site : http://localhost:8000 · Back-office : http://localhost:8000/admin
- phpMyAdmin : http://localhost:8080 · Mailpit (emails) : http://localhost:8025
- Compte administrateur de démo : `admin@demo.test` / `demo1234` (factice). Clients de démo : `claire@demo.test`, `thomas@demo.test`, `amina@demo.test` (même mot de passe).
- `-u app` évite que les fichiers créés dans le conteneur appartiennent à root sur l'hôte.

## Démo / préproduction

Une version de démonstration publique tourne sur un VPS dédié. Procédure d'installation et d'exploitation : [vps-preprod.md](docs/devops/vps-preprod.md).

- Comptes de démo factices, sans valeur réelle : `admin@demo.test` (administrateur, sans restriction sur le contenu) et `claire@demo.test`, `thomas@demo.test`, `amina@demo.test` (clients). Mot de passe commun : `demo1234`.
- Remise à zéro chaque nuit à 04:00 (heure de Bruxelles) : base, images téléversées et file de messages sont effacées, puis les données de démo sont rechargées.
- Aucun paiement réel : le paiement factice simule un succès, un échec ou un abandon.
- Les emails des comptes `@demo.test` restent sur le serveur. Une inscription avec une adresse réelle envoie de vrais emails (vérification, réinitialisation) : ne pas utiliser une adresse personnelle.

## Documentation

- [Vue d'ensemble de l'architecture](docs/architecture/overview.md) : stack, découpage de `src/`, parcours client, workflow `order_process`, back-office, sécurité, Messenger, déploiement.
- [Schéma de la base de données](docs/architecture/database-schema.md) : tables, types, clés, `ON DELETE`, diagramme.
- [Stack Docker de développement](docs/devops/docker-setup.md) : services, démarrage, commandes courantes, base de test, couverture pcov, cibles de l'image PHP, dépannage.
- [Intégration continue GitHub Actions](docs/devops/github-actions.md) : déclencheurs, jobs `qualite`, `tests` et `image`, workflow `deploy`, couverture, Dependabot, reproduction locale, échecs.
- [Préproduction sur VPS](docs/devops/vps-preprod.md) : prérequis, DNS, nginx de l'hôte et Certbot, Resend, `app.env`, premier déploiement, sauvegarde et restauration, retour arrière, remise à zéro, rotation des secrets, dépannage.
- Décisions d'architecture : [ADR 0001 (modèle de données)](docs/architecture/decisions/0001-modele-de-donnees.md), [ADR 0002 (panier)](docs/architecture/decisions/0002-panier.md), [ADR 0003 (commande et workflow)](docs/architecture/decisions/0003-commande-workflow.md), [ADR 0004 (back-office)](docs/architecture/decisions/0004-back-office.md).
- Suivi du projet : [PLAN.md](PLAN.md) et `.claude/MEMORY.md` (point de reprise, décisions, points ouverts).

## Statut

Étapes 0 à 12 réalisées (catalogue, authentification, panier, commande, paiement factice, back-office, qualité, sécurité, documentation). Étape 13 (préproduction) : CI GitHub Actions, comptes et pages légales, durcissement réalisés ; déploiement sur le VPS de préproduction (PR 13d) en cours de revue. La traduction n'est pas encore faite.
