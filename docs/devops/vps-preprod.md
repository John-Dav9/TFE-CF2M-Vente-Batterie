# Préproduction sur VPS (démo publique)

Procédure d'installation et d'exploitation de la démonstration publique. Décisions : [ADR 0005](../architecture/decisions/0005-preproduction.md), en particulier l'**amendement 1** (VPS partagé : nginx de l'hôte et Certbot à la place de Caddy).

Le serveur est partagé : il sert **six autres sites** sur les ports 80 et 443. Le projet ne touche jamais à leur configuration. Règle : `sudo nginx -t` **avant** `sudo systemctl reload nginx`, jamais `restart`.

Environnement de référence : Ubuntu 24.04, Docker 29.7, Compose v5.4.

## Conventions

Les exemples supposent les chemins suivants (à adapter si le serveur diffère) :

| Élément | Chemin ou valeur |
|---|---|
| Dépôt cloné | `/home/john_david/TFE_BATTERIE/app` |
| Fichier d'environnement | `/home/john_david/TFE_BATTERIE/app.env` (mode 600, hors dépôt) |
| Sauvegardes | `/home/john_david/TFE_BATTERIE/backups` (mode 700) |
| Mot de passe Mailpit | `/home/john_david/TFE_BATTERIE/mailpit.htpasswd` |
| Domaine | `drumora.exemple.be` ; boîte de Mailpit : `mail.drumora.exemple.be` |
| Sous-réseau Docker | `172.30.0.0/24` (`EDGE_SUBNET`) |
| Ports locaux | `127.0.0.1:4005` (site), `127.0.0.1:4006` (Mailpit) |

Toutes les commandes Compose de production passent par `compose.prod.yaml` et le fichier `app.env`. Définir une fois, dans le shell de `john_david` :

```bash
export IMAGE_TAG="$(tr -d '[:space:]' < /home/john_david/TFE_BATTERIE/app/deploy/.current)"
dc() {
  docker compose -f /home/john_david/TFE_BATTERIE/app/compose.prod.yaml \
    --env-file /home/john_david/TFE_BATTERIE/app.env "$@"
}
```

- `IMAGE_TAG` est obligatoire pour **toute** commande Compose de ce fichier (même `ps`, `logs` ou `exec`) : le fichier refuse de s'interpréter sans lui. Il n'existe qu'après le premier déploiement réussi ; avant, la commande échoue, c'est attendu.
- `--env-file` remplace le `.env` du dépôt : seules les valeurs de `app.env` s'appliquent.
- Les exemples `dc exec` utilisent `-u www-data` (utilisateur de php-fpm en prod), jamais `-u app` (réservé au dev).

---

## 1. Prérequis et vérifications

Sur le VPS, en tant que `john_david` (membre du groupe `docker`) :

```bash
cat /etc/os-release | grep PRETTY_NAME
docker version --format '{{.Server.Version}}'
docker compose version
nginx -v                      # 1.25.1 ou plus requis (directive « http2 on; »)
certbot --version
git --version && openssl version
docker ps                     # doit fonctionner sans sudo
```

Ports et réseau. Les deux ports locaux doivent être libres :

```bash
sudo ss -ltn '( sport = :4005 or sport = :4006 )'   # aucune ligne attendue
sudo ss -ltn '( sport = :80 or sport = :443 )'      # tenus par nginx de l'hôte
```

Le sous-réseau du projet ne doit chevaucher aucun réseau existant :

```bash
docker network inspect $(docker network ls -q) --format '{{.Name}} {{range .IPAM.Config}}{{.Subnet}} {{end}}'
ip -br route                  # aucune route ne doit couvrir 172.30.0.0/24
```

Si `172.30.0.0/24` est pris, choisir un autre bloc privé libre (ex. `172.31.0.0/24`) et le reporter dans `EDGE_SUBNET` (section 5). Ne pas modifier les autres réseaux.

Le pare-feu n'a pas besoin de règle supplémentaire : `4005` et `4006` ne sont liés qu'à `127.0.0.1`.

---

## 2. Clonage du dépôt

```bash
mkdir -p /home/john_david/TFE_BATTERIE
git clone https://github.com/<compte>/<dépôt>.git /home/john_david/TFE_BATTERIE/app
git -C /home/john_david/TFE_BATTERIE/app status --short    # sortie vide attendue
```

- Le dépôt doit rester **propre** : les scripts font `git checkout --detach <sha>` et échouent si des fichiers modifiés traînent. Ne rien éditer dans `app/` sur le serveur ; la configuration vit dans `app.env` et dans `/etc/nginx`.
- `deploy.sh` fait `git fetch origin` sans interaction : le dépôt doit être clonable et récupérable sans invite (dépôt public, ou identifiant de lecture seule configuré pour `john_david`). Non vérifié à la date de rédaction.
- Les fichiers d'état `deploy/.current`, `deploy/.previous` et `deploy/.lock` sont ignorés par Git.

---

## 3. DNS

Chez Cloudflare, deux enregistrements **A** (et **AAAA** seulement si l'hôte a l'IPv6 opérationnelle) pointant vers l'adresse du VPS :

| Nom | Type | Proxy Cloudflare |
|---|---|---|
| `drumora.exemple.be` | A | DNS only (nuage gris) |
| `mail.drumora.exemple.be` | A | DNS only (nuage gris) |

Le proxy Cloudflare est désactivé : Let's Encrypt (HTTP-01) et la terminaison TLS se font sur le VPS.

Vérifier la propagation avant Certbot (`dig` ou, à défaut, `getent hosts drumora.exemple.be`) :

```bash
dig +short A drumora.exemple.be
dig +short A mail.drumora.exemple.be
```

Les deux doivent renvoyer l'adresse du VPS. Sans cela, la section 7 échoue (défi ACME).

Si l'hôte n'a pas d'IPv6, retirer les lignes `listen [::]:…` du modèle nginx (section 7), sinon nginx ne démarre pas au rechargement.

---

## 4. Resend (envoi des emails)

Resend assure l'envoi réel (vérification d'email, réinitialisation, confirmation de commande aux adresses réelles). **Facultatif au départ** : sans clé, le site fonctionne, mais les emails réels ne partent pas (voir ci-dessous).

1. Dans Resend, ajouter le domaine d'envoi (ex. `drumora.exemple.be`).
2. Recopier **à l'identique** les enregistrements DNS affichés par Resend (DKIM `resend._domainkey`, SPF et MX sur le sous-domaine `send.`, DMARC si proposé). Les valeurs données par Resend font foi, pas celles d'un document ancien. Les enregistrements TXT et MX restent en « DNS only ».
3. Attendre le statut « vérifié » dans Resend.
4. Créer une **clé API d'envoi seul**, restreinte au domaine. Elle se saisit dans `MAILER_DSN` (section 5), jamais dans le dépôt.
5. Le plan gratuit de Resend a un quota journalier (environ 100 emails/jour à la date de rédaction, à revérifier).

**Sans clé (valeur de repli) :** mettre `MAILER_DSN=null://null`.

- Aucun email réel n'est envoyé, et l'application ne lève pas d'erreur.
- Un visiteur qui s'inscrit ne reçoit pas le lien de vérification et ne peut pas le valider : il ne peut **pas passer commande** (la commande exige un email vérifié, `#[RequireVerifiedEmail]` et `CheckoutService`). La réinitialisation de mot de passe ne fonctionne pas non plus pour les vrais comptes.
- Les comptes `@demo.test` ne sont pas concernés : ils passent par `DEMO_MAILER_DSN` vers Mailpit (section 6).

**Avec une clé erronée** : les envois échouent côté worker, les messages sont repris (3 tentatives) puis placés dans la file `failed`. Non testé à la date de rédaction.

---

## 5. Fichier d'environnement `app.env`

Le fichier vit **hors du dépôt**, en mode 600, appartenant à `john_david`. Le modèle est `deploy/app.env.example`.

```bash
cd /home/john_david/TFE_BATTERIE
install -m 600 /dev/null app.env                       # crée le fichier en 600
cat app/deploy/app.env.example > app.env               # « > » conserve le mode 600
nano app.env                                           # renseigner les valeurs ci-dessous
stat -c '%a %U' app.env                                # attendu : 600 john_david
```

### Génération des secrets

Trois secrets au minimum, chacun généré séparément :

```bash
openssl rand -hex 32    # APP_SECRET
openssl rand -hex 32    # MARIADB_PASSWORD
openssl rand -hex 32    # MARIADB_ROOT_PASSWORD
```

Les valeurs ne sont ni affichées dans un journal, ni collées dans un message, ni committées. L'hexadécimal évite les caractères spéciaux dans `DATABASE_URL`, composée par `compose.prod.yaml`.

### Variables

| Variable | Valeur | Rôle |
|---|---|---|
| `APP_DOMAIN` | `drumora.exemple.be` (sans `https://`) | Domaine du site. Obligatoire (Compose refuse sans lui). |
| `IMAGE_SOURCE` | `local` | `local` : images construites sur le VPS (défaut). `ghcr` : images tirées de GHCR (section 21). |
| `IMAGE_REPOSITORY` | vide | Vide en `local`. En `ghcr` : `ghcr.io/<compte>/<dépôt>` en minuscules. |
| `EDGE_SUBNET` | `172.30.0.0/24` | Sous-réseau fixe du réseau Docker du projet. Sert de `TRUSTED_PROXIES` et de `PROXY_SUBNET`. Doit être libre (section 1). |
| `APP_HOST_PORT` | `4005` | Port local du nginx conteneur (relayé par l'hôte). |
| `MAILPIT_HOST_PORT` | `4006` | Port local de Mailpit (relayé par l'hôte). |
| `TRUSTED_HOSTS` | `'^drumora\.exemple\.be$'` | Expression(s) régulière(s) des noms d'hôte acceptés, séparées par des virgules, points échappés. **Vide = aucune restriction** : à remplir. Entre apostrophes simples à cause du `$` et du `\`. |
| `APP_SECRET` | `openssl rand -hex 32` | Secret Symfony (sessions, liens signés). |
| `APP_FAKE_PAYMENT_ENABLED` | `1` | `1` : paiement factice actif (démo). `0` : commandes fermées (page dédiée). |
| `APP_DEMO_MODE` | `1` | `1` : page `/demo`, bandeau de démo. Obligatoire à `1` pour la remise à zéro (`reset-demo.sh` refuse sinon). |
| `MAILER_FROM` | `adresse@domaine-verifie` | Expéditeur. Le domaine doit être vérifié chez Resend. |
| `MAILER_DSN` | `resend+api://<clé>@default`, ou `null://null` | Relais réel (section 4). |
| `DEMO_MAILER_DSN` | `smtp://mailpit:1025` | Emails des comptes `@demo.test` : Mailpit, sur le réseau interne. Laisser tel quel. |
| `MAILPIT_AUTH_FILE` | vide | Vide : `/home/john_david/TFE_BATTERIE/mailpit.htpasswd` (section 6). |
| `LEGAL_PUBLISHER` | identité de l'éditeur | Pages légales. À fournir par l'éditeur. Éviter les apostrophes dans la valeur. |
| `LEGAL_CONTACT_EMAIL` | adresse de contact | Pages légales. |
| `LEGAL_HOST` | hébergeur (nom, adresse, contact) | Pages légales. |
| `DEPLOY_PUBLIC_CHECK` | `0` puis `1` | `0` : le contrôle de santé s'arrête au port local (premier déploiement, avant certificat). `1` : il vérifie aussi `https://<domaine>/`. Le script lit la valeur à chaque exécution : pas de redémarrage nécessaire. |
| `MARIADB_DATABASE` | `app` | Nom de la base. |
| `MARIADB_USER` | `app` | Utilisateur applicatif. |
| `MARIADB_PASSWORD` | `openssl rand -hex 32` | Mot de passe applicatif. Utilisé à l'initialisation du volume (voir section 19 avant tout changement). |
| `MARIADB_ROOT_PASSWORD` | `openssl rand -hex 32` | Mot de passe root, même remarque. |

Ne pas renseigner dans ce fichier : `APP_ENV`, `APP_DEBUG`, `DATABASE_URL`, `DEFAULT_URI`, `TRUSTED_PROXIES`, `MESSENGER_TRANSPORT_DSN`. `compose.prod.yaml` les fixe (`APP_ENV=prod`, `APP_DEBUG=0`, et les autres dérivées du domaine et du sous-réseau).

Syntaxe : une ligne `NOM=valeur`, pas de commentaire en fin de ligne, apostrophes simples dès que la valeur contient un espace, un `$`, un `\` ou un `#`.

Contrôle sans afficher les secrets : `grep -c '=' app.env` (nombre de variables) et `grep -E '^(APP_DOMAIN|EDGE_SUBNET|TRUSTED_HOSTS)=' app.env`.

---

## 6. Mot de passe de Mailpit (htpasswd)

Mailpit (boîte des emails `@demo.test`) exige un mot de passe pour son interface **et** son API. Le fichier est un htpasswd bcrypt, hors dépôt (`*.htpasswd` est ignoré par Git) :

```bash
docker run --rm -it httpd:2.4-alpine htpasswd -nBC 12 <identifiant> \
  > /home/john_david/TFE_BATTERIE/mailpit.htpasswd
chmod 644 /home/john_david/TFE_BATTERIE/mailpit.htpasswd
cat -A /home/john_david/TFE_BATTERIE/mailpit.htpasswd
```

- Le résultat attendu tient sur **une seule ligne** `identifiant:$2y$12$…`, sans `^M` en fin de ligne (`cat -A`). Si `^M` apparaît, régénérer le fichier.
- Le fichier doit exister : `compose.prod.yaml` refuse de démarrer sans lui (`create_host_path: false`), ce qui évite une interface sans mot de passe.
- Le mot de passe est saisi au clavier, jamais passé en argument.

---

## 7. nginx de l'hôte et Certbot

Le nginx de l'hôte termine le TLS des deux noms et relaie vers `127.0.0.1:4005` (site) et `127.0.0.1:4006` (Mailpit). Le modèle est `deploy/host-nginx/drumora.conf.example`. **Il utilise `demo.exemple.be` ; dans cette procédure le domaine est `drumora.exemple.be`** : remplacer partout les deux noms du modèle, ainsi que les chemins `/etc/letsencrypt/live/<domaine>/`.

Ce fichier vit sur le serveur, hors déploiement automatique. Il ne touche pas aux autres sites.

### 7.1 Contexte nginx

```bash
sudo nginx -v
grep -rn 'connection_upgrade' /etc/nginx          # la variable est-elle déjà définie ?
sudo mkdir -p /var/www/certbot                     # racine du défi ACME
```

Si `connection_upgrade` existe déjà, ne pas la redéfinir.

### 7.2 Map WebSocket (une seule fois, dans le contexte `http`)

Créer `/etc/nginx/conf.d/connection-upgrade.conf` (si absent) :

```nginx
map $http_upgrade $connection_upgrade {
    default upgrade;
    ''      close;
}
```

### 7.3 Bloc port 80 seul

Copier le modèle, puis ne garder **que** le bloc `server` du port 80 (section « HTTP ») avec le domaine remplacé :

```bash
sudo cp /home/john_david/TFE_BATTERIE/app/deploy/host-nginx/drumora.conf.example \
        /etc/nginx/sites-available/drumora.conf
sudoedit /etc/nginx/sites-available/drumora.conf   # supprimer les blocs 443, remplacer les noms
sudo ln -s /etc/nginx/sites-available/drumora.conf /etc/nginx/sites-enabled/drumora.conf
sudo nginx -t && sudo systemctl reload nginx
```

Le `nginx -t` doit réussir avant le `reload`. Un échec ne recharge rien : les autres sites restent intacts.

### 7.4 Certificat (Certbot, webroot)

```bash
sudo certbot certonly --webroot -w /var/www/certbot \
     -d drumora.exemple.be -d mail.drumora.exemple.be
sudo certbot certificates        # vérifier le chemin /etc/letsencrypt/live/drumora.exemple.be/
```

Ne pas utiliser `certbot --nginx` : il réécrit des fichiers partagés avec les autres sites. Le certificat est créé dans `/etc/letsencrypt/live/drumora.exemple.be/` (nom du premier `-d`) et couvre les deux noms.

### 7.5 Blocs 443

Réintégrer les blocs 443 du site et de `mail.` (recopier le modèle complet, avec les mêmes substitutions de domaine) et recharger :

```bash
sudo nginx -t && sudo systemctl reload nginx
```

Les blocs 443 ne fonctionnent qu'une fois l'application déployée (section 10). Avant cela, le site répond `502` : c'est attendu.

Points à relire dans le bloc du site :

- `add_header Strict-Transport-Security "max-age=86400"` : HSTS d'un jour au départ (section 16). Jamais `includeSubDomains` ni `preload`.
- `proxy_set_header X-Forwarded-For $remote_addr;` : **écrasé**, jamais `$proxy_add_x_forwarded_for` (sinon le client choisit son adresse).
- Le modèle n'inclut pas `options-ssl-nginx.conf` de Certbot : les protocoles TLS sont ceux par défaut de l'hôte. À vérifier avec `sudo nginx -T | grep ssl_protocols`.

### 7.6 Renouvellement

```bash
sudo certbot renew --dry-run
ls /etc/letsencrypt/renewal-hooks/deploy/ 2>/dev/null
```

Le renouvellement en mode webroot **ne recharge pas nginx** par lui-même. Vérifier qu'un hook existant (celui des autres sites) recharge nginx ; sinon ajouter un script exécutable dans `/etc/letsencrypt/renewal-hooks/deploy/` contenant `systemctl reload nginx` (après `nginx -t` dans le script).

---

## 8. Clé SSH de la CI (déploiement restreint)

Optionnel. Utile seulement si le déploiement par GitHub Actions est activé (section 21). Sinon, ignorer cette section : le déploiement se fait à la main en SSH.

### Création (sur un poste de travail, jamais sur le serveur)

```bash
ssh-keygen -t ed25519 -C ci-deploiement-drumora -f ~/.ssh/drumora_ci -N ''
```

Clé privée : secret GitHub de l'environnement `preprod` (section 9). Clé publique : serveur.

### Installation sur le serveur

Dans `~/.ssh/authorized_keys` de `john_david`, **une seule ligne** :

```
restrict,command="/home/john_david/TFE_BATTERIE/app/deploy/deploy-gate.sh" ssh-ed25519 AAAA... ci-deploiement-drumora
```

`deploy-gate.sh` n'accepte que trois commandes : `deploy <sha>`, `rollback <sha>` et `reset`. Un SHA doit faire exactement 40 caractères hexadécimaux. Tout le reste est refusé (code 2).

### Empreinte de l'hôte (`known_hosts`)

Récupérer la clé d'hôte du serveur **et vérifier son empreinte par un autre canal** (console du fournisseur, `ssh-keygen -lf` sur le serveur) avant de la retenir :

```bash
ssh-keyscan -p 22 <hôte-ou-ip-du-vps>
```

La ligne retenue va dans le secret `PREPROD_SSH_KNOWN_HOSTS`.

### Test de la commande forcée

```bash
ssh -i ~/.ssh/drumora_ci -p 22 john_david@<hôte> "inconnu"     # « Commande refusée », code 2
```

---

## 9. GitHub : environnement `preprod` et secrets

Optionnel : activé seulement avec la section 21. Les secrets de déploiement vivent **uniquement** dans l'environnement `preprod`, jamais dans le dépôt.

### Environnement

Dans GitHub, créer l'environnement `preprod` avec **réviseurs requis** (approbation manuelle avant chaque déploiement).

### Secrets de l'environnement

```bash
gh secret set --env preprod PREPROD_SSH_HOST        # nom ou adresse du VPS
gh secret set --env preprod PREPROD_SSH_USER        # john_david (le compte qui possède le dépôt)
gh secret set --env preprod PREPROD_SSH_PORT        # 22
gh secret set --env preprod PREPROD_SSH_KEY < ~/.ssh/drumora_ci          # clé privée
gh secret set --env preprod PREPROD_SSH_KNOWN_HOSTS < known_hosts.txt    # ligne de la section 8
```

Dans `deploy.yml`, les commentaires donnent `deploy` comme exemple d'utilisateur : sur ce serveur, la valeur est `john_david`.

### Images GHCR

Pour `IMAGE_SOURCE=ghcr`, les paquets `php`, `nginx` et `seeder` doivent être lisibles par le serveur. Si les paquets sont privés, `john_david` doit se connecter une fois à GHCR avec un jeton en lecture seule (`read:packages`) : `docker login ghcr.io`. Le jeton ne va ni dans le dépôt ni dans `app.env`.

---

## 10. Premier déploiement

### 10.1 Lancer le déploiement

Prérequis : le SHA à déployer doit être **sur `origin/main`**. `deploy.sh` refuse les autres commits (« le SHA n'appartient pas à origin/main »). Une branche de fonctionnalité ne se déploie donc qu'après fusion.

```bash
cd /home/john_david/TFE_BATTERIE/app
git fetch --quiet origin
SHA="$(git rev-parse origin/main)"; echo "$SHA"     # 40 caractères
grep -E '^DEPLOY_PUBLIC_CHECK=' /home/john_david/TFE_BATTERIE/app.env   # 0 pour le premier passage
./deploy/deploy.sh deploy "$SHA"
```

Ce que fait réellement `deploy.sh deploy <sha>` :

1. Valide le SHA (40 caractères hexadécimaux) et le fichier d'environnement, puis prend le verrou `deploy/.lock` (échec immédiat si une autre opération tourne).
2. `git fetch origin`, vérifie que le SHA existe et appartient à `origin/main`, puis `git checkout --detach <sha>`.
3. Construit les images (`docker compose build`, profil `demo` : `php`, `nginx`, `seeder`, étiquetées par le SHA) ; avec `IMAGE_SOURCE=ghcr`, les tire (`pull`). Le build dure plusieurs minutes au premier passage.
4. Si la base tourne déjà (pas au premier déploiement, sauf reprise après un échec) : sauvegarde (`backup-db.sh`, section 13), puis activation de la maintenance (`/maintenance/on`).
5. Démarre `database` et attend son état `healthy` (120 s maximum).
6. Lance les migrations dans un conteneur `php` éphémère (`doctrine:migrations:migrate -n --allow-no-migration`, utilisateur `www-data`).
7. Bascule : `up -d --remove-orphans` (démarre ou recrée `php`, `nginx`, `worker`, `mailpit` selon leur configuration), retire la maintenance, puis contrôle de santé : jusqu'à 24 essais espacés de 5 s sur `http://127.0.0.1:4005` (en-tête `Host` = `APP_DOMAIN`, pages `/connexion` et `/`). Si `DEPLOY_PUBLIC_CHECK` n'est pas `0`, il vérifie aussi `https://<domaine>/` et `/connexion`.
8. En cas d'échec de la bascule : s'il existe un SHA précédent, il rebascule automatiquement dessus (**sans** restaurer la base) ; sinon, sortie en erreur.
9. En cas de succès : écrit `deploy/.previous` (si le SHA change) et `deploy/.current`, puis supprime les anciennes images (3 SHA conservés par image).

Si une migration échoue, le script retire la maintenance et sort en erreur : l'ancien code repart, mais la base peut être partiellement migrée. Vérifier, puis restaurer si nécessaire (section 14).

Sortie attendue en fin de script : `santé : application OK …` puis `terminé en N s : <sha> en service`.

Contrôles :

```bash
dc ps                                   # nginx, php, worker, database, mailpit « running » ; database « healthy »
curl -sS -o /dev/null -w '%{http_code}\n' -H 'Host: drumora.exemple.be' http://127.0.0.1:4005/connexion   # 200
```

Une fois les certificats en place (section 7) et le DNS propagé :

```bash
curl -sS -o /dev/null -w '%{http_code}\n' https://drumora.exemple.be/connexion   # 200 attendu
```

Puis passer `DEPLOY_PUBLIC_CHECK=1` dans `app.env`. Le script le lit à chaque exécution : aucun redéploiement n'est nécessaire.

### 10.2 Chargement de la démonstration

Le premier déploiement ne crée pas de données : les comptes et le catalogue viennent de la remise à zéro.

```bash
cd /home/john_david/TFE_BATTERIE/app
./deploy/reset-demo.sh
```

Ce que fait `reset-demo.sh` (section 18) : refuse si `APP_DEMO_MODE` n'est pas `1` ; active la maintenance ; arrête le worker ; vide la file Messenger (`messenger_messages`) ; supprime les images téléversées et les miniatures ; recharge les fixtures (`doctrine:fixtures:load`) dans le conteneur `seeder` avec `MAILER_DSN=null://null` ; redémarre le worker et retire la maintenance, y compris en cas d'échec. Durée : quelques minutes.

Vérifications :

- `https://drumora.exemple.be/` : catalogue affiché avec les photos.
- `https://mail.drumora.exemple.be/` : Mailpit demande son identifiant et son mot de passe (section 6).
- Une commande de démonstration produit un email visible dans Mailpit.

### 10.3 Vérification de l'adresse client vue par nginx

Le contrôle porte sur le journal du conteneur nginx. Le module `realip` remplace `$remote_addr` par la valeur de `X-Forwarded-For` (écrite par l'hôte) quand le pair TCP appartient à `EDGE_SUBNET`. Le journal doit donc montrer **l'adresse publique de votre poste**, pas `172.30.0.1`.

Depuis un poste extérieur au serveur, faire une requête, puis lire le journal :

```bash
curl -sS -o /dev/null -w '%{http_code}\n' https://drumora.exemple.be/connexion
dc logs --tail=5 nginx        # la ligne d'accès doit contenir l'adresse publique du poste
```

Vérifications complémentaires :

```bash
dc exec -T nginx sh -c 'grep -n "set_real_ip_from\|real_ip_header" /etc/nginx/conf.d/default.conf'
# attendu : set_real_ip_from 172.30.0.0/24 ; real_ip_header X-Forwarded-For ;
docker network inspect drumora_app --format '{{range .IPAM.Config}}{{.Subnet}} passerelle {{.Gateway}}{{end}}'
# attendu : 172.30.0.0/24 passerelle 172.30.0.1
sudo nginx -T 2>/dev/null | grep -n 'X-Forwarded-For'   # attendu : $remote_addr, jamais $proxy_add_x_forwarded_for
```

- `172.30.0.1` est le **pair TCP** (passerelle du réseau, `$realip_remote_addr`), transmis à PHP comme `REMOTE_ADDR` et déclaré dans `TRUSTED_PROXIES`. Il n'apparaît dans le journal que si `realip` n'a pas joué.
- **Si le journal montre `172.30.0.1`** (ou une autre adresse du réseau Docker) :
  1. Vérifier la règle `X-Forwarded-For` de l'hôte (commande ci-dessus) et la présence de `set_real_ip_from` dans le fichier rendu.
  2. Vérifier que la passerelle du réseau est bien dans `EDGE_SUBNET`. Si ce n'est pas le cas, corriger `EDGE_SUBNET` dans `app.env`. Compose refuse en général de changer le sous-réseau d'un réseau existant : il faut alors arrêter la stack (`dc down`, **sans** `-v`), supprimer le réseau `drumora_app` puis relancer `deploy.sh deploy <sha>`. Opération manuelle qui coupe le site : la faire en connaissance de cause.
  3. Ne pas modifier `TRUSTED_PROXIES` seul : il est dérivé de `EDGE_SUBNET` par `compose.prod.yaml`.
- Si le journal montre une adresse inattendue (ni la vôtre, ni une adresse du réseau), revoir le bloc `location /` du site dans `/etc/nginx/sites-available/drumora.conf`.

---

## 11. Mises à jour

Un déploiement = un SHA de `origin/main`. Procédure identique au premier passage, sans l'étape `DEPLOY_PUBLIC_CHECK` :

```bash
cd /home/john_david/TFE_BATTERIE/app
git fetch --quiet origin
./deploy/deploy.sh deploy "$(git rev-parse origin/main)"
```

Chaque `deploy` sauvegarde la base avant la maintenance (section 13). La construction des images se fait **avant** la maintenance : le site reste en service pendant le build. La page 503 n'apparaît que pendant la sauvegarde, les migrations et la bascule.

Modifications de `app.env` ou de la configuration nginx de l'hôte : pas de redéploiement pour l'hôte (`nginx -t` puis `reload`). Pour `app.env`, recréer les conteneurs concernés (section 19).

---

## 12. Migrations

Les migrations sont **lancées automatiquement** par `deploy.sh`, entre la sauvegarde et la bascule, sous maintenance. Aucune commande manuelle n'est nécessaire.

Diagnostic (lecture seule) :

```bash
dc exec -T -u www-data php php bin/console doctrine:migrations:status
```

Règle d'écriture : les migrations doivent rester compatibles avec le code précédent (N-1), pour qu'un retour arrière de code fonctionne sans restauration (ADR 0005). Une migration destructive exige une restauration (section 14) en cas de retour arrière.

---

## 13. Sauvegardes

```bash
cd /home/john_david/TFE_BATTERIE/app
./deploy/backup-db.sh
ls -lh /home/john_david/TFE_BATTERIE/backups
```

Ce que fait `backup-db.sh` :

- `mariadb-dump --single-transaction --routines --triggers` exécuté **dans** le conteneur `database` (identifiants jamais sur la ligne de commande de l'hôte), compressé en gzip.
- Fichier : `db-AAAAMMJJ-HHMMSS.sql.gz`, dans `BACKUP_DIR` (`backups/` à côté de `app.env`), dossier en 700, fichiers en 600 (`umask 077`).
- Écriture dans un fichier `.partial` puis renommage : un fichier incomplet n'est jamais gardé.
- Rotation : suppression des sauvegardes de plus de 7 jours (`DRUMORA_BACKUP_RETENTION_DAYS`).

Quand la sauvegarde est prise : **uniquement avant un `deploy`** sur une base déjà en service. Ni `rollback`, ni `reset-demo.sh` n'en prennent une.

Les sauvegardes contiennent des données personnelles (comptes, adresses, commandes, empreintes de mots de passe). Elles ne sont **pas** copiées hors du serveur par le projet. Toute copie externe est à la charge de l'exploitant, chiffrée et hors du dépôt.

---

## 14. Restauration

Procédure de restauration d'une sauvegarde. **Non testée sur le serveur à la date de rédaction** : à valider lors d'un essai, sur une copie de la base de préférence.

Restaurer écrase les tables du dump. Les tables absentes du dump (créées après la sauvegarde) restent en place : c'est pourquoi on restaure, puis on remet le code correspondant (section 15).

```bash
cd /home/john_david/TFE_BATTERIE/app
ENV=/home/john_david/TFE_BATTERIE/app.env
SAUVEGARDE=/home/john_david/TFE_BATTERIE/backups/db-AAAAMMJJ-HHMMSS.sql.gz   # à remplacer

# 1. Maintenance : le site ne touche plus à la base
docker compose -f compose.prod.yaml --env-file "$ENV" exec -T nginx \
  sh -c 'mkdir -p /maintenance && touch /maintenance/on'

# 2. Arrêt du worker (pas de consommation pendant la restauration)
docker compose -f compose.prod.yaml --env-file "$ENV" stop worker

# 3. Restauration dans la base en service
gunzip -c "$SAUVEGARDE" | docker compose -f compose.prod.yaml --env-file "$ENV" exec -T database \
  sh -c 'exec mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"'

# 4. Retour à la normale
docker compose -f compose.prod.yaml --env-file "$ENV" start worker
docker compose -f compose.prod.yaml --env-file "$ENV" exec -T nginx rm -f /maintenance/on
```

Exporter `IMAGE_TAG` (section « Conventions ») avant de lancer ce bloc.

---

## 15. Retour arrière

Deux cas :

**Automatique.** Si le contrôle de santé échoue après la bascule et qu'un SHA précédent existe, `deploy.sh` rebascule seul sur ce SHA. Les migrations du SHA défaillant restent appliquées : sauvegarde à restaurer si le schéma a changé de façon incompatible.

**Manuel.** Le SHA précédent est dans `deploy/.previous` (écrit lors du dernier déploiement réussi qui a changé de SHA) :

```bash
cd /home/john_david/TFE_BATTERIE/app
cat deploy/.previous
./deploy/deploy.sh rollback "$(cat deploy/.previous)"
```

- `rollback` ne restaure **pas** la base et ne sauvegarde pas. Il reconstruit les images du SHA demandé (comme `deploy`) puis bascule, sous maintenance.
- Si la version défaillante a migré la base de façon incompatible avec l'ancien code : restaurer d'abord la sauvegarde prise avant ce déploiement (section 14), puis lancer le `rollback`.
- Depuis GitHub (`workflow_dispatch`), un retour arrière envoie `deploy <sha>`, pas `rollback` : c'est un nouveau déploiement d'un SHA ancien, avec sauvegarde préalable (`github-actions.md`).

---

## 16. Passages prévus après la mise en service

À faire seulement après une semaine sans incident.

**HSTS : passage à un an.** Dans le bloc `server` du site et dans celui de `mail.` (`/etc/nginx/sites-available/drumora.conf`) :

```nginx
add_header Strict-Transport-Security "max-age=31536000" always;
```

Puis `sudo nginx -t && sudo systemctl reload nginx`. Ne jamais ajouter `includeSubDomains` ni `preload` : le domaine peut héberger autre chose.

**CSP : passage de Report-Only à l'application.** La politique est aujourd'hui en Report-Only (aucun blocage, violations journalisées sur le canal `audit`, route `/csp-report`). Passer à `enforce` **après une navigation complète**, back-office compris (EasyAdmin, formulaires, Turbo) :

- Changement dans le dépôt, par la session de développement : dans `config/packages/nelmio_security.yaml`, la clé `report:` devient `enforce:` (mêmes directives).
- Avant : relire les violations (`dc logs php | grep -i csp`). Après : tester le back-office et le paiement factice.
- Déploiement ordinaire (section 11).

---

## 17. Maintenance

`deploy.sh` et `reset-demo.sh` activent et retirent la maintenance seuls. À la main, par exemple pour une intervention :

```bash
dc exec -T nginx sh -c 'mkdir -p /maintenance && touch /maintenance/on'   # activer : page 503 (Retry-After 300)
dc exec -T nginx rm -f /maintenance/on                                    # désactiver
```

Le fichier témoin est dans le volume `maintenance`, lu par nginx : aucune donnée n'est touchée et PHP n'est pas appelé pendant la maintenance. Si le nginx conteneur est arrêté, le fichier n'a aucun effet.

---

## 18. Remise à zéro planifiée de la démo

`reset-demo.sh` recrée la base, les comptes et le catalogue. **Destructif, voulu** : toutes les données de démo disparaissent chaque nuit.

Effets réels du script :

- refuse si `APP_DEMO_MODE` n'est pas `1` ;
- verrou partagé avec les déploiements ;
- maintenance activée ; worker arrêté ;
- vide `messenger_messages` (toutes les files, `failed` comprise) ;
- supprime les fichiers de `public/uploads/products` et de `public/media/cache` (dans le conteneur `seeder`) ;
- `doctrine:fixtures:load --no-interaction` dans `seeder`, avec `MAILER_DSN=null://null` : aucun email n'est envoyé ;
- redémarre le worker et retire la maintenance, y compris en cas d'échec.

Non vidé : la boîte Mailpit (limitée à 500 messages par `MP_MAX_MESSAGES`).

Lancement manuel (en SSH, par exemple avant une présentation) :

```bash
cd /home/john_david/TFE_BATTERIE/app && ./deploy/reset-demo.sh
```

### Timer systemd (04:00, heure de Bruxelles)

Modèles dans `deploy/systemd/`. Installation (avec `sudo`) :

```bash
sudo cp /home/john_david/TFE_BATTERIE/app/deploy/systemd/drumora-demo-reset.service.example /etc/systemd/system/drumora-demo-reset.service
sudo cp /home/john_david/TFE_BATTERIE/app/deploy/systemd/drumora-demo-reset.timer.example   /etc/systemd/system/drumora-demo-reset.timer
sudoedit /etc/systemd/system/drumora-demo-reset.service   # vérifier User=, WorkingDirectory=, APP_ENV_FILE, ExecStart=
sudo systemctl daemon-reload
sudo systemctl enable --now drumora-demo-reset.timer
```

- Le service est de type `oneshot`, exécuté sous `User=john_david` (qui doit être dans le groupe `docker`), avec `APP_ENV_FILE` pointant sur `app.env`.
- Le timer : `OnCalendar=*-*-* 04:00:00 Europe/Brussels`, `Persistent=true` (un passage manqué, serveur éteint, est rattrapé au démarrage).

Contrôles :

```bash
systemctl list-timers drumora-demo-reset.timer
sudo journalctl -u drumora-demo-reset.service -n 100 --no-pager
```

Si un déploiement tourne à 04:00, le verrou est pris : la remise à zéro échoue (« une autre opération … est en cours ») et n'est **pas** relancée. La relancer à la main.

---

## 19. Rotation des secrets

Règle commune : modifier `app.env` (ou le fichier htpasswd), puis recréer les seuls conteneurs concernés. Les conteneurs lisent `app.env` à leur création : après une modification, les recréer avec `--force-recreate`.

| Secret | Procédure | Effet |
|---|---|---|
| `APP_SECRET` | Nouvelle valeur dans `app.env`, puis `dc up -d --force-recreate php worker` | Sessions, « se souvenir de moi », liens de vérification et de réinitialisation en cours : invalidés. Acceptable. |
| `MARIADB_PASSWORD` | **Ordre imposé** : (1) sauvegarde ; (2) `ALTER USER` dans MariaDB ; (3) mise à jour de `app.env` ; (4) `dc up -d --force-recreate php worker` | `MARIADB_*` n'agit qu'à l'**initialisation** du volume : changer la valeur seule casse l'application (« Access denied »). Procédure **non testée** à la date de rédaction. |
| `MARIADB_ROOT_PASSWORD` | `ALTER USER root` dans MariaDB, puis mise à jour de `app.env` | Même remarque. Pas utilisé par l'application. |
| Mot de passe Mailpit | Régénérer `mailpit.htpasswd` (section 6), puis `dc up -d --force-recreate mailpit` | Accès à `mail.` changé. |
| Clé API Resend | Nouvelle clé dans `MAILER_DSN` (`app.env`), puis `dc up -d --force-recreate php worker` ; révoquer l'ancienne chez Resend | Emails réels. |
| Clé SSH de la CI | Nouvelle clé (section 8), nouvelle ligne `authorized_keys`, `gh secret set --env preprod PREPROD_SSH_KEY`, retrait de l'ancienne ligne | Déploiement par la CI seulement. |

Procédure MariaDB, détail (à valider) :

```bash
cd /home/john_david/TFE_BATTERIE/app && ./deploy/backup-db.sh
dc exec database mariadb -u root -p   # saisir le mot de passe root à l'invite (TTY alloué par défaut)
# dans le client : ALTER USER 'app'@'%' IDENTIFIED BY '<nouveau mot de passe>';
# puis modifier MARIADB_PASSWORD dans app.env, et :
dc up -d --force-recreate php worker
```

Ne pas relancer `dc up` sur `database` avant l'`ALTER USER` : sinon l'utilisateur garde l'ancien mot de passe dans les données.

---

## 20. Dépannage

| Symptôme | Cause probable | Action |
|---|---|---|
| `IMAGE_TAG: required variable is not set` | Commande Compose sans `IMAGE_TAG` | Exporter `IMAGE_TAG` (section « Conventions »). |
| `bind source path does not exist` sur `mailpit.htpasswd` | Fichier htpasswd absent | Créer le fichier (section 6). |
| `fichier d'environnement illisible` | `app.env` absent ou mauvais chemin | Vérifier le chemin et le mode 600 de `john_david`. |
| `une autre opération … est en cours` | Déploiement ou remise à zéro en cours, ou verrou orphelin | Vérifier les processus `deploy.sh` / `reset-demo.sh` ; le verrou est relâché à la fin du processus. |
| `le SHA n'appartient pas à origin/main` | SHA d'une branche, ou pas encore fusionné | Fusionner dans `main`, puis `git fetch`. |
| `SHA inconnu du dépôt` | `fetch` impossible (réseau, droits) | `git -C <dépôt> fetch origin` à la main ; vérifier l'accès à GitHub. |
| `git checkout` échoue | Fichiers modifiés dans le dépôt | `git -C <dépôt> status` ; ne rien éditer sur le serveur. |
| `ÉCHEC du contrôle de santé` | php ou nginx en erreur, ou Host refusé | `dc logs --tail=100 php nginx` ; tester `curl -H 'Host: <domaine>' http://127.0.0.1:4005/connexion`. |
| Réponse `400` sur le domaine | `TRUSTED_HOSTS` ne correspond pas au domaine | Corriger l'expression (avec `\.` et `$`), puis `dc up -d --force-recreate php`. |
| Page 503 qui ne disparaît pas | Fichier `/maintenance/on` oublié | Section 17 (`rm -f /maintenance/on`). |
| `Access denied for user 'app'` | `MARIADB_PASSWORD` modifié sans `ALTER USER` | Section 19 ; restaurer l'ancienne valeur si la procédure n'a pas été faite. |
| `database` ne devient pas `healthy` | Volume initialisé avec d'autres identifiants, ou init en cours | `dc logs database` ; ne jamais supprimer le volume sans sauvegarde. |
| 502 sur `drumora.exemple.be` | Application arrêtée, ou port 4005 non publié | `dc ps` ; `ss -ltn` pour 4005 ; le bloc 443 attend l'application. |
| `nginx -t` échoue sur l'hôte | Certificat absent, `listen [::]` sans IPv6, erreur de syntaxe | Corriger ; ne pas recharger tant que `nginx -t` échoue. |
| Mailpit demande toujours un mot de passe, refuse | Htpasswd mal formé (`^M`, mauvaise ligne) | `cat -A` sur le fichier ; régénérer (section 6). |
| Emails des vrais visiteurs absents | `MAILER_DSN=null://null` ou clé Resend erronée | Section 4. Compter les messages en échec : `dc exec -T database sh -c 'exec mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE" -e "SELECT queue_name, COUNT(*) FROM messenger_messages GROUP BY queue_name"'`. |
| Commande impossible pour un visiteur | Email non vérifié (repli sans Resend) | Section 4. |
| Build échoue, « no space left on device » | Disque plein (images anciennes) | `df -h`, `docker system df`. Ne pas supprimer les volumes. |
| Journal nginx avec `172.30.0.1` | `realip` non appliqué | Section 10.3. |
| Remise à zéro non lancée à 04:00 | Verrou pris par un déploiement | Section 18 : relancer à la main. |

---

## 21. Option : images GHCR et déploiement par la CI

Le déploiement manuel (sections 10 et 11) suffit pour la démo. L'option CI ajoute :

1. La CI construit les images (`php`, `nginx`, `seeder`) et les pousse sur GHCR, étiquetées par le SHA, à chaque push sur `main` (job `image` de `ci.yml`).
2. Le workflow `deploy.yml` se déclenche après une CI réussie sur `main`, **si** la variable de dépôt `PREPROD_ENABLED` vaut `true`, et attend l'approbation de l'environnement `preprod`.
3. Il se connecte en SSH avec la clé restreinte (section 8) et exécute `deploy <sha>`.

Activation :

```bash
gh variable set PREPROD_ENABLED --body true
```

Et côté serveur : `IMAGE_SOURCE=ghcr`, `IMAGE_REPOSITORY=ghcr.io/<compte>/<dépôt>` (minuscules) dans `app.env`, plus l'accès GHCR de la section 9.

Limites connues :

- Avec `IMAGE_SOURCE=ghcr`, le serveur ne construit rien : il tire les images poussées par la CI, étiquetées par le SHA.
- Le retour arrière par GitHub redéploie un SHA ancien (section 15).
- Le compte SSH de la CI est `john_david`, qui possède le dépôt : la restriction `command=` limite les commandes SSH, mais ne retire pas les droits `sudo` éventuels de ce compte (voir ADR 0005, amendement 1).

Sans `PREPROD_ENABLED=true`, aucun déploiement automatique ne part.
