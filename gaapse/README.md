# Interface de gestion d'authentification des adhérents à la plateforme de service (GAAPSE)

## Description

Cette application permet la gestion des organisations adhérentes aux services du syndicat mixte Gironde Numérique et les utilisateurs associés. Elle constitue l'interface utilisateur du serveur OpenLDAP de Gironde Numérique.
Cette interface permet la gestion des droits des utilisateurs ainsi que leurs accès aux différentes applications du syndicat.
La gestion intégrale est permise aux administrateurs généraux du domaine girondenumerique.fr uniquement.

## Pré-requis

- Serveur Apache avec PHP >= 8.5
- Extension PHP LDAP
- Extension PHP Redis

## Configuration LDAP (extraits)

Variables principales (voir `.env.example`) :

- `LDAP_BASE_DN` — suffixe d’annuaire (défaut `dc=global,dc=gn`).
- `LDAP_USE_LASTBIND` — si `true`, lit la dernière connexion depuis OpenLDAP lastbind au lieu de Redis (`LDAP_REDIS_*`). Adapté aux instances **mono-serveur LDAP**. Avec plusieurs hôtes dans `LDAP_SERVERS`, laisser `false` (warning sur `/_admin/diagnostics`).
- `LDAP_LASTBIND_ATTRIBUTE` — attribut lastbind : `authTimestamp` (overlay `slapo-lastbind`) ou `pwdLastSuccess` (OpenLDAP ≥ 2.6 natif).
- `LDAP_USE_SAMBA` — si `true` (défaut), écrit `sambaSamAccount` / hashs Samba à la création et au changement de mot de passe. Nécessite le schéma Samba importé dans OpenLDAP.

## Installation

- Pour obtenir les dépendances du projet, lancer dans un terminal la commande (composer doit préalablement être installé) : `composer install`
- Générer l'autoload des classes du projet avec la commande : `composer dump-autoload -o`
- Paramètrer ensuite le fichier de propriétés src/inc.config.php
- Copier le fichier .htaccess à la racine du projet en prenant soin de commenter la mise en place du protocole HTTPS



## Utilisation

- Ajout/suppression de domaine dans le serveur OpenLDAP
- Ajout/modification/suppression d'utilisateur(s) dans les domaines du serveur OpenLDAP



## Modification de l'interface de l'API

Un rechargement du fichier `public/resources/api/v1/swagger.json` est nécessaire après toutes modifications du contrat d'interface de l'API.
Ces modifications doivent être décrites via les attributs PHP Open API (OA) sur l'index de l'API et/ou les méthodes impactées.

La génération s'effectue via la commande Symfony dédiée :

```
php bin/console.php app:swagger:generate
```

ou, de manière équivalente, via le script Composer :

```
composer gn:swagger:generate
```

Cette commande utilise `\OpenApi\Generator` côté PHP (dépendance `zircote/swagger-php`) et génère par défaut `public/resources/api/v1/swagger.json`. Options disponibles :

```
php bin/console.php app:swagger:generate --help
```

> Note : le script Composer `gn:swagger-update` (qui appelait le binaire `vendor/bin/openapi`) est déprécié et doit être remplacé par `gn:swagger:generate` ou la commande Symfony ci-dessus.

ou alors

```
cd /path/to/gaapse
docker run -v "$PWD":/app -it tico/swagger-php  ./ -o public/resources/api/v1/swagger.json
```

