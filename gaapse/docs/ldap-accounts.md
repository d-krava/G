<!--
SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique

SPDX-License-Identifier: Apache-2.0
-->

# Comptes LDAP : synergie OpenLDAP (image Docker) et Gaapse

Ce document décrit les comptes LDAP de la plateforme d’identité, le rôle de chacun, et comment **l’image Docker OpenLDAP** (`docker_hub/openldap`) et **Gaapse** se partagent le travail.

Gaapse n’embarque pas slapd : c’est l’interface d’administration d’un annuaire OpenLDAP déjà initialisé. L’image fournit le serveur, le suffixe, le rootdn, les ACL, le lecteur global et (optionnellement) des données d’exemple. Gaapse s’y connecte en administrateur et gère ensuite organisations, utilisateurs et lecteurs par organisation.

Références :

- Image OpenLDAP : dépôt `docker_hub/openldap` (init : `directoryInit/do_init_full`, ACL : `directoryInit/init_backend_mdb.template`, DIT d’exemple : `directoryInit/sample_data.template` + `init_groups.template`).
- Gaapse : `.env.example`, `src/Lib/LdapConnection.php`, `src/Lib/OrganizationDAO.php`, `src/Lib/UserDAO.php`, `src/Lib/ApplicationDAO.php`.

---

## Vue d’ensemble

Les deux projets **ne partagent pas les mêmes noms de variables**. Il faut les aligner à la main dans chaque `.env`.

| Image OpenLDAP | Gaapse | Rôle |
| --- | --- | --- |
| `LDAP_SCHEMA_SUFFIX` (défaut `dc=global,dc=org`) | `LDAP_BASE_DN` (ex. `dc=global,dc=gn`) | Suffixe de l’annuaire |
| `olcRootDN: cn=admin,{suffix}` | `LDAP_LOGIN` | Bind privilégié de Gaapse |
| `LDAP_ADMIN_PASSWORD` / `olcRootPW` | `LDAP_PASSWORD` | Mot de passe du rootdn |
| `cn=global.reader,{suffix}` + `LDAP_GLOBAL_READER_PASSWORD` | *absent de Gaapse* | Lecteur **global** (Keycloak, applis) |
| `cn=reader,o={orga}` | `LDAP_READER_PASSWORD` | Lecteur **par organisation** |
| `USE_LASTBIND` / `LDAP_LASTBIND_PRECISION` | `LDAP_USE_LASTBIND` / `LDAP_LASTBIND_ATTRIBUTE` | Dernière connexion (lastbind) |
| Schéma Samba (`samba.ldif`) | `LDAP_USE_SAMBA` | Attributs `sambaSamAccount` |
| Redis lastbind (`USE_REDIS_LASTBIND`) | `LDAP_REDIS_*` | Dates de connexion côté Redis |

L’init de l’image (`do_init_full`) ne s’exécute que sur un volume **vide** (`/var/lib/ldap/data.mdb` quasi vide). Changer le `.env` de l’image après le premier boot ne met pas à jour les mots de passe déjà posés.

---

## Arbre LDAP

```
{LDAP_SCHEMA_SUFFIX}                          ← LDAP_BASE_DN
│
├── cn=admin                                  ← RootDN slapd (souvent sans entrée person)
│     mot de passe : LDAP_ADMIN_PASSWORD
│     bind Gaapse : LDAP_LOGIN / LDAP_PASSWORD
│     contourne toutes les ACL
│
├── cn=global.reader                          ← créé par l’IMAGE uniquement
│     mot de passe : LDAP_GLOBAL_READER_PASSWORD
│     lecture de tout l’arbre (hors userPassword)
│     Gaapse ne l’utilise pas
│
├── ou=application-groups                     ← OU créée par l’image
│     └── cn={code-app}                       ← groupes écrits par Gaapse
│           uniqueMember initial = LDAP_LOGIN
│
└── o={domaine}                               ← organisation (sample image, ou créée par Gaapse)
      ├── ou=users
      │     └── uid={login}                   ← comptes utilisateurs
      ├── ou=groups
      └── cn=reader                           ← mot de passe : LDAP_READER_PASSWORD (Gaapse)
            lecture limitée à CETTE organisation (ACL)
```

Exemple avec le sample de l’image (`LDAP_SCHEMA_SUFFIX=dc=global,dc=org`) :

- Admin : `cn=admin,dc=global,dc=org`
- Lecteur global : `cn=global.reader,dc=global,dc=org`
- Lecteur d’orga : `cn=reader,o=example.org,dc=global,dc=org`
- Utilisateur : `uid=admin,ou=users,o=example.org,dc=global,dc=org`

---

## Les trois familles de comptes

### 1. `cn=admin` — rootdn slapd / compte de service Gaapse

Dans l’image, `cn=admin,{LDAP_SCHEMA_SUFFIX}` est le **rootdn** de la base MDB (`olcRootDN` / `olcRootPW`), pas une entrée `person` dans le DIT. Un bind avec ce DN contourne **toutes** les ACL.

Le README de l’image indique que ce compte n’est pas destiné aux applications métier. **Gaapse est l’exception** : c’est l’outil d’administration de l’annuaire, donc il bind en rootdn.

Côté Gaapse :

- `LDAP_LOGIN` / `LDAP_PASSWORD` → `settings.ldap.login` / `settings.ldap.password` (`src/App/bootstrap/settings.php`).
- `LdapConnection` utilise ce couple pour **toutes** les lectures et écritures applicatives.
- Chaque écriture est rejouée sur **tous** les hôtes de `LDAP_SERVERS` avec le même bind.
- La page `/_admin/diagnostics` teste ce bind sur `LDAP_SERVER` et chaque réplica.
- À la création d’un groupe d’application (`groupOfUniqueNames`), le DN admin est posé en `uniqueMember` (attribut obligatoire), puis filtré pour ne pas apparaître comme membre métier.

Gaapse **ne crée pas** ce compte. Il doit déjà exister (rootdn de l’image).

Alignement typique :

```bash
# Image OpenLDAP
LDAP_SCHEMA_SUFFIX=dc=global,dc=gn
LDAP_ADMIN_PASSWORD='<secret>'

# Gaapse
LDAP_BASE_DN='dc=global,dc=gn'
LDAP_LOGIN='cn=admin,dc=global,dc=gn'
LDAP_PASSWORD='<le même secret>'
```

**Ce n’est pas le compte de connexion des utilisateurs.** Le login legacy bind l’utilisateur avec son propre DN :

`uid={login},ou=users,o={orga},{LDAP_BASE_DN}`

(`UserDAO::authenticateUser`). Le SSO Keycloak est un autre chemin (`OIDC_*`), indépendant de `LDAP_LOGIN`.

### 2. `cn=global.reader` — lecteur global (image uniquement)

Créé au premier boot par `init_groups.template`, mot de passe posé avec `ldappasswd` à partir de `LDAP_GLOBAL_READER_PASSWORD`.

Destiné aux **applications consommatrices** qui doivent lire tout l’annuaire (user federation Keycloak, synchros transverses, etc.).

Gaapse n’a **aucune** variable pour ce compte : il n’en a pas besoin, puisqu’il écrit en admin.

ACL (extrait de `init_backend_mdb.template`) :

```
olcAccess: to * by dn="cn=global.reader,{suffix}" read
olcAccess: to * by dn="cn=admin,{suffix}" write by self write
```

`userPassword` reste protégé (`by * none` sauf admin, self, et `auth` anonyme). `olcRequires: authc` interdit les recherches anonymes.

### 3. `cn=reader,o={orga}` — lecteur par organisation (Gaapse)

Ce n’est **pas** un DN dans le `.env` Gaapse, et **pas** une variable de l’image OpenLDAP.

À la **création d’une organisation**, Gaapse crée :

- DN : `cn=reader,o={domaine},{LDAP_BASE_DN}`
- `objectClass` : `person`, `organizationalPerson`, `inetOrgPerson`, `top`
- `cn` / `sn` : `reader`
- `userPassword` : hash `{SSHA}` de `LDAP_READER_PASSWORD`

Code : `OrganizationDAO::createOrganizationOnSingleServer`. À la suppression d’orga, `cn=reader` est aussi supprimé.

Gaapse **ne bind jamais** avec ce compte. Le secret sert uniquement à **écrire** le mot de passe dans l’annuaire, pour des services externes qui n’ont besoin que des utilisateurs **d’une** collectivité.

Le caractère lecture-seule / scoped orga vient des **ACL de l’image**, pas de Gaapse :

```
olcAccess: to dn.regex=".*o=([^,]+),{suffix}$"
  by self write
  by dn.children,expand="o=$1,{suffix}" read
  by * break
```

Un bind `cn=reader,o=mairie.tld,{suffix}` est enfant de `o=mairie.tld,…` → lecture de cette orga seulement. Pas d’accès à `ou=application-groups` ni aux autres `o=`.

**Un seul mot de passe pour toutes les orgas.** Toutes les `cn=reader` reçoivent le même `LDAP_READER_PASSWORD`. Changer la variable dans le `.env` Gaapse **ne met pas à jour** les readers déjà créés : seules les **nouvelles** organisations reçoivent le nouveau hash.

---

## Qui crée quoi

| Élément | Image OpenLDAP (1er boot) | Gaapse (ensuite) |
| --- | --- | --- |
| Suffixe, rootdn, ACL, schéma Samba | oui | non |
| `cn=global.reader` | oui | non |
| `ou=application-groups` | oui (OU vide) | groupes `cn=…` dedans |
| `o=example.org` + sample `uid=admin` | oui (si pas de LDIF custom) | non |
| Nouvelles organisations (`o=`, `ou=users`, `ou=groups`, `cn=reader`) | non | oui |
| Utilisateurs métier | sample uniquement | CRUD complet |
| Groupes d’applications | non | oui |

Le sample `example.org` (`directoryInit/sample_data.template`) embarque un `cn=reader` avec un hash `{SSHA}` **figé**, indépendant de `LDAP_GLOBAL_READER_PASSWORD` **et** de `LDAP_READER_PASSWORD`. Pour coller au secret Gaapse, il faut un `ldappasswd` manuel, recréer l’orga via Gaapse, ou fournir un LDIF custom dans `/home/directory/initialData`.

---

## Schéma slapd vs `sample_data.template`

**`sample_data.template` ne définit pas le schéma LDAP.** C’est un **jeu d’entrées** (DIT) chargé au premier boot s’il n’y a pas de LDIF dans `/home/directory/initialData`. Il **illustre** la convention d’arbre et d’`objectClass` que Gaapse attend pour une organisation, il ne déclare aucun `attributetype` / `objectclass`.

### Où le schéma est réellement défini

| Source | Fichier / composant | Contenu |
| --- | --- | --- |
| Schémas slapd Ubuntu (chargés avec le paquet) | `core`, `cosine`, `nis`, `inetorgperson` | `organization`, `organizationalUnit`, `person`, `organizationalPerson`, `inetOrgPerson`, `posixAccount`, `shadowAccount`, `groupOfUniqueNames`, `domain`, attributs associés |
| Image OpenLDAP | `directoryInit/samba.ldif` (chargé par `do_init_full`) | `sambaSamAccount` + `sambaNTPassword`, `sambaPwdLastSet`, `sambaSID`, … |
| Image OpenLDAP | lastbind overlay (`authTimestamp`) ou natif OpenLDAP ≥ 2.6 (`pwdLastSuccess`) | Attributs **opérationnels**, absents du sample |
| Image OpenLDAP | `directoryInit/init_groups.template` | Suffixe (`domain` / `dc`), `cn=global.reader`, **`ou=application-groups` vide** |
| Image OpenLDAP | `directoryInit/sample_data.template` | **Données d’exemple** : `o=example.org` + `ou=users` + `ou=groups` + `cn=reader` + `uid=admin` |
| Gaapse | `OrganizationDAO::createOrganizationOnSingleServer`, `UserDAO::addUser`, `ApplicationDAO::addApplication` | Recrée le même contrat d’entrées (hors suffixe / `global.reader` / OU applications) |

Le contrat « ce que Gaapse sait gérer » est donc :

1. **Schéma** : schémas slapd + Samba (image).
2. **Forme du DIT** : `init_groups.template` (racine + OU applications) + **même structure d’orga** que `sample_data.template` (reproduite ensuite par Gaapse à chaque création d’organisation).
3. **Utilisateur type** : mêmes `objectClass` que `uid=admin` du sample (`top`, `person`, `organizationalPerson`, `inetOrgPerson`, `posixAccount`, `shadowAccount`, et `sambaSamAccount` si `LDAP_USE_SAMBA=true`).

`ou=application-groups` n’est **pas** dans `sample_data.template` : il est créé par `init_groups.template`. Gaapse n’écrit que des `groupOfUniqueNames` **dedans**.

### Écarts sample ↔ Gaapse

| Point | `sample_data.template` | Gaapse |
| --- | --- | --- |
| `loginShell` | `/bin/bash` | `/sbin/nologin` à la création |
| SIRET orga (`internationaliSDNNumber`) | absent | lu / écrit après création |
| `jpegPhoto` | absent | lu / écrit (signature) |
| Groupes d’applications | absents du sample | créés sous `ou=application-groups` |
| `ou=groups` | OU vide | OU vide (créée / supprimée, jamais peuplée) |
| `title` | `AGENT` (= `AccountType::AGENT->name`) | `AGENT` / `ELU` / `FONCTIONNEL` |
| `employeeType` du sample admin | `2` (ADMINGN) | `0` agent, `1` admin orga, `2` ADMINGN |
| `cn=reader` password | hash `{SSHA}` figé | `LDAP_READER_PASSWORD` à la création d’orga |

---

## Catalogue des attributs LDAP utilisés par Gaapse

LDAP est insensible à la casse des noms d’attributs (`givenName` = `givenname`). Colonne **Usage** : L = lecture, E = écriture (add / replace), S = suppression d’attribut, F = filtre de recherche.

L’`objectClass` indiquée est celle qui **porte** l’attribut (MUST/MAY) sur ce type d’entrée, pas la liste complète des classes de l’entrée.

### Suffixe (`dc=…`) — créé par l’image, jamais par Gaapse

| Attribut | objectClass | Usage Gaapse |
| --- | --- | --- |
| `dc` | `domain` | Aucun (présent dans `LDAP_BASE_DN` / DN uniquement) |
| `objectClass` | `top` + `domain` | Aucun |

### Organisation — `o={domaine},{suffix}`

`objectClass` écrits à la création : `organization`, `top` (identique au sample).

| Attribut | objectClass | Usage | Détail |
| --- | --- | --- | --- |
| `objectClass` | — | E | `organization`, `top` |
| `o` | `organization` (MUST) | L, E, F, RDN | Nom de domaine ; filtre `o=*`, `(o={nom})` |
| `internationaliSDNNumber` | `organization` (MAY, cosine/RFC 4519) | L, E, S | SIRET ; **absent du sample** |

### OU d’organisation — `ou=users` / `ou=groups`

Identiques au sample. Gaapse ne lit pas leurs attributs après création.

| Attribut | objectClass | Usage | Détail |
| --- | --- | --- | --- |
| `objectClass` | — | E | `organizationalUnit`, `top` |
| `ou` | `organizationalUnit` (MUST) | E, RDN | `users` ou `groups` |
| `description` | `organizationalUnit` (MAY) | E | `Users` / `Groups` |

`ou=groups` n’est jamais peuplée par Gaapse (ni par le sample).

### Lecteur d’organisation — `cn=reader,o=…`

Mêmes classes que le sample : `person`, `organizationalPerson`, `inetOrgPerson`, `top`.

| Attribut | objectClass | Usage | Détail |
| --- | --- | --- | --- |
| `objectClass` | — | E | voir ci-dessus |
| `cn` | `person` (MUST) | E, RDN | toujours `reader` |
| `sn` | `person` (MUST) | E | toujours `reader` |
| `userPassword` | `person` (MAY) | E | hash `{SSHA}` de `LDAP_READER_PASSWORD` |

Jamais relu par Gaapse (pas de bind reader).

### Utilisateur — `uid={login},ou=users,o=…`

`objectClass` à la création (alignés sur le sample) : `top`, `person`, `inetOrgPerson`, `organizationalPerson`, `posixAccount`, `shadowAccount`, et `sambaSamAccount` si `LDAP_USE_SAMBA=true`.

`shadowAccount` est posé pour coller au sample / POSIX, mais **aucun attribut `shadow*` n’est lu ni écrit**.

| Attribut | objectClass | Usage | Détail |
| --- | --- | --- | --- |
| `objectClass` | — | E (création) | jamais modifié ensuite |
| `uid` | `posixAccount` / `inetOrgPerson` / `shadowAccount` | L, E, F, RDN | login ; filtre `uid=*`, `uid={login}` |
| `cn` | `person` / `posixAccount` (MUST) | E | = login à la création ; non mis à jour |
| `sn` | `person` (MUST) | L, E | nom |
| `givenName` | `inetOrgPerson` (MAY) | L, E, F | prénom ; préfixe `Desactive_` = compte désactivé |
| `mail` | `inetOrgPerson` (MAY) | L, E | e-mail |
| `description` | `person` (MAY) | L, E | commentaire / privilèges texte |
| `employeeType` | `inetOrgPerson` (MAY) | L, E, F | `0` agent, `1` admin orga, `2` ADMINGN ; filtre admins `(employeeType=1)` |
| `title` | `organizationalPerson` (MAY) | L, E | type de compte : nom d’enum `AGENT` / `ELU` / `FONCTIONNEL` |
| `telephoneNumber` | `person` / `organizationalPerson` (MAY) | L, E, S | création : `0000000000` si vide |
| `mobile` | `inetOrgPerson` (MAY) | L, E, S | optionnel |
| `jpegPhoto` | `inetOrgPerson` (MAY) | L, E, S | signature image ; **absent du sample** |
| `displayName` | `inetOrgPerson` (MAY) | E | `{sn} {givenName}` ; non relu |
| `postOfficeBox` | `organizationalPerson` (MAY) | E | `{login}@{orga}` unique, prévu Keycloak ; **jamais relu ni mis à jour** |
| `userPassword` | `person` (MAY) | E | `{SSHA}` ; bind legacy (mot de passe en clair côté client) |
| `uidNumber` | `posixAccount` (MUST) | L, E | alloué à la création (`getNextUID`) ; non mis à jour |
| `gidNumber` | `posixAccount` (MUST) | L, E | toujours `100` à la création |
| `homeDirectory` | `posixAccount` (MUST) | L, E | `/home/{orga_underscored}/{login}` |
| `loginShell` | `posixAccount` (MAY) | L, E | Gaapse : `/sbin/nologin` ; sample : `/bin/bash` |
| `gecos` | `posixAccount` (MAY) | L, E | `displayName` sans accents |
| `sambaSID` | `sambaSamAccount` (MUST) | E | si Samba ; non relu |
| `sambaNTPassword` | `sambaSamAccount` (MAY) | E | si Samba ; hash NT à la création / changement MDP |
| `sambaPwdLastSet` | `sambaSamAccount` (MAY) | E | si Samba ; epoch Unix |
| `authTimestamp` ou `pwdLastSuccess` | opérationnel lastbind (pas une objectClass du sample) | L | si `LDAP_USE_LASTBIND=true` |

Lectures regroupées :

- Fiche utilisateur / liste / auth : `uid`, `sn`, `givenName`, `uidNumber`, `mail`, `description`, `employeeType`, `title`, et (`mobile`, `telephoneNumber`) hors auth.
- Réglages avancés : `uidNumber`, `gecos`, `homeDirectory`, `loginShell`, `gidNumber`, `telephoneNumber`.
- Signature : `mobile`, `jpegPhoto`.

### Groupe d’application — `cn={code},ou=application-groups,{suffix}`

Pas dans `sample_data.template`. Classes : `groupOfUniqueNames`, `top` (RFC 4519 : MUST `cn` + `uniqueMember`).

| Attribut | objectClass | Usage | Détail |
| --- | --- | --- | --- |
| `objectClass` | — | E, F | filtre `(objectClass=groupOfUniqueNames)` |
| `cn` | `groupOfUniqueNames` (MUST) | L, E, F, RDN | code application |
| `uniqueMember` | `groupOfUniqueNames` (MUST) | L, E, S, F | DN utilisateurs ; placeholder initial = `LDAP_LOGIN` |
| `businessCategory` | `groupOfUniqueNames` (MAY) | L, E | libellé / nom affiché |
| `description` | `groupOfUniqueNames` (MAY) | L, E | description |

### Attributs jamais utilisés par Gaapse (présents ailleurs)

- `cn=global.reader` et ses attributs : lecture / écriture uniquement par l’image.
- Attributs `shadow*` (`shadowAccount` sans payload).
- Autres attributs Samba que `sambaSID` / `sambaNTPassword` / `sambaPwdLastSet`.
- Contenu de `ou=groups,o=…`.

---

## Lastbind (alignement complémentaire)

L’image active le lastbind **uniquement au premier boot**.

| `USE_LASTBIND` (image) | Attribut slapd | Réglage Gaapse |
| --- | --- | --- |
| `false` | — | `LDAP_USE_LASTBIND=false` (dates via Redis `LDAP_REDIS_*`) |
| `overlay` | `authTimestamp` | `LDAP_USE_LASTBIND=true` + `LDAP_LASTBIND_ATTRIBUTE=authTimestamp` |
| `native` (défaut image) | `pwdLastSuccess` | `LDAP_USE_LASTBIND=true` + `LDAP_LASTBIND_ATTRIBUTE=pwdLastSuccess` |

Le `.env.example` Gaapse part sur `LDAP_USE_LASTBIND=false` et `LDAP_LASTBIND_ATTRIBUTE=authTimestamp`. Avec plusieurs hôtes dans `LDAP_SERVERS` sans forwarding lastbind, rester sur Redis (`LDAP_USE_LASTBIND=false`).

---

## Points d’attention

1. **Ce n’est pas le même « reader ».** `LDAP_GLOBAL_READER_PASSWORD` (image, `cn=global.reader`) ≠ `LDAP_READER_PASSWORD` (Gaapse, `cn=reader,o=…`).
2. **Les suffixes d’exemple diffèrent** : image `dc=global,dc=org`, Gaapse `dc=global,dc=gn`. S’ils ne matchent pas, le bind `LDAP_LOGIN` échoue.
3. **L’init image est one-shot.** Après le premier boot, modifier `LDAP_ADMIN_PASSWORD` / `LDAP_GLOBAL_READER_PASSWORD` dans le compose ne change pas l’annuaire existant.
4. **La page diagnostics Gaapse** ne teste que `LDAP_LOGIN` / `LDAP_PASSWORD`, pas les readers.
5. Typo dans le README de l’image : `LDAP_GLOABL_READER_PASSWORD` — la variable réelle est `LDAP_GLOBAL_READER_PASSWORD`.
6. **`sample_data.template` n’est pas le schéma.** C’est un DIT d’exemple ; le schéma vient des schémas slapd + `samba.ldif`. Gaapse utilise aussi `jpegPhoto` et `internationaliSDNNumber`, absents du sample.
