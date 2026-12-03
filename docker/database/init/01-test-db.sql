-- Initialisation de la base de test (dev uniquement).
-- Exécuté par MariaDB au premier démarrage d'un volume vide
-- (/docker-entrypoint-initdb.d). Sur un volume déjà initialisé,
-- l'appliquer à la main (voir docs/devops/docker-setup.md).
--
-- Doctrine ajoute le suffixe « _test » (dbname_suffix) en environnement test :
-- la base « app » devient « app_test ».
-- Simplicité assumée : l'utilisateur « app » est celui défini par défaut dans
-- compose.yaml (MARIADB_USER). Si MARIADB_USER change, adapter le GRANT.

CREATE DATABASE IF NOT EXISTS app_test
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

-- Droits limités à la seule base de test (pas de droits globaux).
GRANT ALL PRIVILEGES ON app_test.* TO 'app'@'%';
FLUSH PRIVILEGES;
