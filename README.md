# Atoo CMS — Culture et Découverte

Drupal 11 **headless** : l'équipe saisit les contenus de Culture et de Découverte
dans l'admin Drupal, et l'appli mobile (Atoo_Client) les lit par **JSON:API**,
en lecture seule et sans compte.

Il remplace, à terme, les tableaux écrits en dur dans l'appli
(`src/features/culture/*.ts`, `src/features/discover/*.ts`).

## Démarrer

Prérequis : Docker et `make` (WSL convient).

```bash
cp .env.example .env      # changer au moins ADMIN_PASSWORD
make install              # composer install, installation de Drupal en français, module atoo_contenu, export de la config
```

- Admin : <http://localhost:8091/user/login>
- API : <http://localhost:8091/jsonapi>
- Émulateur Android : `http://10.0.2.2:8091`

La première fois, `make install` crée `composer.lock` et remplit `config/sync/` :
**committez les deux**. Ensuite, un collègue qui clone le dépôt lance
`make install`, qui installe le site **depuis `config/sync`**. Tout le monde a
alors les mêmes UUID et les mêmes réglages.

| Commande | Effet |
| --- | --- |
| `make up` / `make down` | Démarre ou arrête les conteneurs |
| `make export` | Exporte vers `config/sync` ce qui a changé dans l'admin (à committer) |
| `make import` | Applique `config/sync` à la base |
| `make reinstall` | Repart de zéro depuis `config/sync` (**efface la base**) |
| `make contenu` | Importe les contenus de l'appli (`content/seed.json`), voir plus bas |
| `make uli` | Lien de connexion admin à usage unique |
| `make drush c="status"` | Toute commande Drush |

## Ce que le module `atoo_contenu` installe

### Types de contenu

Chaque type a un champ **Identifiant** (`field_code`). Il est unique dans son
type, limité aux minuscules, chiffres et tirets, et reprend les identifiants
actuels de l'appli (`masque-dan`, `abidjan-foret-lagune`…). C'est ce qui garde
valides la mémoire « œuvres déjà vues » et les liens partagés quand l'appli
passera au serveur.

| Type (machine) | Champs | Équivalent dans l'appli |
| --- | --- | --- |
| Œuvre (`oeuvre`) | place dans la salle (masque / figure / intermède), ordre, à la une, nom avec article, peuple, région, aire culturelle, ville du peuple, matière, photographiée à, photo, cartel relu | `Artwork` |
| Galerie d'art (`galerie`) | quartier, ville, présentation, site officiel, recherche carte, décor (masque / toile / statue) | `Gallery` |
| Musée (`musee`) | quartier, ville, présentation, recherche carte, photo | `Museum` |
| Lieu à découvrir (`lieu`) | ville, catégorie, résumé, prix d'entrée, photo, « Le mot d'Atoo », autres photos | `DiscoverPlace` |
| Itinéraire (`itineraire`) | durée affichée, longueur (journée / week-end), villes (ordonnées), étapes (lieux, ordonnés) ; pour un week-end à réserver : heures des étapes, repas, route, ville de départ, prix relevés le | `Itinerary` |
| Événement (`evenement`) | catégorie, début et fin, lieu, ville, prix, photo, texte de l'organisateur | `DiscoverEvent` |

Le titre Drupal sert de `name` / `title`. Les textes sont en **texte brut**
(pas de HTML) : l'appli les affiche tels quels.

### Week-end à réserver

Un itinéraire « week-end » d'une seule ville, avec une heure par étape
(`J1 15:00`, `J2 10:00`), devient réservable dans l'appli : elle y ajoute les
hôtels libres de la ville et le budget. Sans heures, il reste un parcours à
suivre. Le prix d'entrée se saisit sur chaque lieu (0 = entrée libre) ; un
montant vide n'est pas affiché. Six mois après « Prix relevés le », l'appli
cesse de montrer les entrées, les repas et la route.

### Photos

Un type de média **Photo** porte l'image, son texte alternatif (obligatoire),
**l'auteur** et la **licence** (CC0, Domaine public, CC BY 2.0, CC BY 3.0, CC BY-SA
3.0 et 4.0, Unsplash, autorisation écrite, photo Atoo). L'appli affiche le crédit sous
chaque photo, comme aujourd'hui avec `creditLine()`.

### Taxonomies

- **Villes** et **Peuples** : ouvertes, un terme se crée à la saisie.
- **Aires culturelles** (Ouest, Centre, Nord, Est, Sud), **Catégories de
  lieux** (Plages, Monuments, Nature, Activités) et **Catégories
  d'événements** (Musique, Culture, Gastronomie, Sport) : listes fermées,
  créées à l'installation. L'appli filtre sur ces noms exacts.

### Accès

- **Anonyme** : lit les contenus publiés et les photos. C'est l'accès de l'appli.
- **Éditeur de contenu** : crée, modifie et supprime les six types et les
  photos, et ajoute des villes et des peuples. Pas d'accès à la configuration.
- JSON:API reste **en lecture seule**, le réglage par défaut du cœur.
- L'admin utilise le thème Claro.

## Back-office

L'admin utilise le thème **Atoo Admin** (`web/themes/custom/atoo_admin`,
base Claro, polices Sora et Plus Jakarta Sans embarquées, licence OFL).

- **Tableau de bord** (`/admin/atoo`, page d'arrivée après connexion) :
  cartels à faire relire, lieux sans photo, événements à venir.
- **Œuvres** (`/admin/atoo/oeuvres`) : tableau filtrable par place dans la
  salle, ou vue **Salle** en cartes, rangées comme dans l'appli.
- **Formulaire d'œuvre** en blocs (cartel, salle, relecture), avec la photo et
  un aperçu de la fiche dans l'appli, mis à jour pendant la saisie.
- Les autres rubriques ouvrent la liste des contenus de Drupal, filtrée.

Le menu de gauche ne montre que ce que le compte peut ouvrir. Drush tourne
sous `www-data` (Makefile) pour que les fichiers qu'il crée restent
modifiables par le site.

## Contenus de départ

`content/seed.json` et `content/photos/` reprennent ce que l'appli affiche
aujourd'hui : 13 œuvres, 3 galeries, 1 musée, 6 lieux, 3 itinéraires et
14 photos avec leur auteur et leur licence. `make contenu` les importe.

- On peut relancer sans risque : chaque contenu est retrouvé par son
  identifiant, rien n'est créé deux fois.
- Ce qui existe déjà n'est **pas** modifié, pour ne jamais écraser une
  correction faite dans l'admin. `make drush c="atoo:import --mettre-a-jour"`
  force la reprise.
- Chaque contenu est validé par Drupal avant d'être enregistré. Une valeur
  absente d'une liste fermée, une étape inconnue ou un lien non https arrête
  l'import.
- **Photos des lieux** : celles de l'appli (Unsplash) montraient d'autres
  endroits ; elles sont remplacées par de vraies photos de Wikimedia Commons,
  listées avec auteur, licence et source dans `PLACE_PHOTOS` du script et
  rangées dans `content/photos/lieux`. Sur un site déjà rempli, l'import
  ajoute la photo d'un lieu seulement s'il n'en a pas encore.
- Aucun événement : l'appli n'en a pas encore.

Ces fichiers ont été produits une fois depuis l'appli par
`node scripts/extraire-contenu-appli.mjs ../Atoo_Client` (Node 23.2 ou plus).
Ensuite, le CMS devient la source : on saisit dans l'admin, plus dans l'appli.

## Lire l'API depuis l'appli

```text
# Œuvres d'une aire, avec la photo, son fichier et les termes
GET /jsonapi/node/oeuvre
    ?filter[field_aire_culturelle.name]=Ouest
    &include=field_photo.field_media_image,field_peuple,field_ville,field_aire_culturelle
    &sort=title

# Une œuvre par son identifiant appli
GET /jsonapi/node/oeuvre?filter[field_code]=masque-dan&include=field_photo.field_media_image

# Itinéraires avec leurs étapes (dans l'ordre) et les photos des étapes
GET /jsonapi/node/itineraire?include=field_villes,field_etapes,field_etapes.field_photo.field_media_image

# Événements à venir, du plus proche au plus lointain
GET /jsonapi/node/evenement
    ?filter[debut][condition][path]=field_dates.value
    &filter[debut][condition][operator]=>=
    &filter[debut][condition][value]=2026-12-06T00:00:00
    &sort=field_dates.value

# Réglages publics de l'appli (lecture seule, hors JSON:API)
GET /api/atoo/reglages        → {"placesAffiche": 4}
```

**Événements partenaires.** Cocher « Partenaire » sur un événement et remplir
« Mise en avant du … au … » (jours compris) le place dans le carrousel
« À l'affiche » de l'appli pendant cette période, avec l'étiquette
« Partenaire ». Il reste aussi à sa date dans la liste complète. Le nombre de
places se règle dans **Application › Réglages de l'appli** (administrateur
seulement, 4 par défaut, de 1 à 8). Plus de partenaires que de places : l'appli
en tire au hasard à chaque ouverture.

**Cartes de Découvrir.** Dans la même page, « Photo de la carte Itinéraires »
et « Photo de la carte Événements » : une photo de la médiathèque. Les cartes
n'affichent pas de crédit, donc seules les licences Photo Atoo, Autorisation
écrite, CC0 et Domaine public sont acceptées. Sans photo : le A d'Atoo.
`GET /api/atoo/reglages` renvoie leur adresse dans `cartes`.

**Lieu à la une de Découvrir.** Toujours dans la même page : un lieu publié avec
photo, choisi dans une liste. L'API renvoie son code (`field_code`) dans
`lieuALaUne`. Aucun choix, ou lieu dépublié ou sans photo : `null`, et l'appli
change de lieu chaque lundi parmi ceux qui ont une photo.

**Ces réglages survivent aux déploiements.** Ils sont rangés dans le State de
Drupal (`atoo_contenu.reglages`), pas dans la config : Jenkins réimporte la
config du dépôt à chaque déploiement, ce qui effaçait les choix faits en ligne.
`atoo_contenu.settings` ne donne plus que les valeurs de départ.

Seuls les contenus **publiés** sortent pour l'anonyme. L'URL d'une image est
dans `included[].attributes.uri.url`, en chemin relatif à préfixer par
l'adresse du CMS.

## Sécurité

- **Sûr par défaut** : sans `DRUPAL_ENV=dev`, le site se considère en
  production. Il refuse alors de démarrer sans `DB_PASSWORD` ni
  `DRUPAL_HASH_SALT` (32 caractères au moins), et n'affiche pas les erreurs.
- **Proxy** : avec `DRUPAL_REVERSE_PROXY=1`, Drupal ne croit l'en-tête
  `X-Forwarded-For` que s'il vient de `DRUPAL_PROXY_ADDRESSES` (adresse ou plage
  CIDR de la passerelle). Sans cette variable, le site refuse de démarrer.
- **Comptes** : l'inscription des visiteurs est fermée, seul l'administrateur
  crée les comptes des éditeurs. Sur un site déjà installé :
  `make drush c="updatedb -y"`, puis `make export`.
- **Base** : `docker compose` s'arrête si `DB_PASSWORD` ou `DB_ROOT_PASSWORD`
  manque dans `.env` ; aucun mot de passe par défaut.

## Pas encore fait (prochaines passes)

1. **Import du contenu actuel** : fait (`make contenu`, voir « Contenus de départ »).
2. **Branchement de l'appli** : fait. Atoo_Client lit le CMS si
   `EXPO_PUBLIC_CMS_URL` est réglée (`src/features/content/`), et garde ses
   contenus embarqués si le CMS ne répond pas.
3. **Tailles d'images** adaptées au mobile. JSON:API ne donne que l'original.
   Le module contrib `consumer_image_styles` ajoute les URL des styles
   d'image (`large`, `medium`…).
4. **Traductions** (anglais pour les touristes) : modules `content_translation`
   et `language` du cœur. Les champs sont déjà déclarés traduisibles.
5. **Production** : derrière la passerelle atoo-infra ou Traefik
   (`DRUPAL_ENV=prod`, `DRUPAL_REVERSE_PROXY=1`, `DRUPAL_PROXY_ADDRESSES`,
   `DRUPAL_TRUSTED_HOSTS`, `DRUPAL_HASH_SALT`), avec
   une image construite (`composer install --no-dev`) au lieu du volume monté.
6. Le CORS n'est pas activé : l'appli native n'en a pas besoin. Il le faudra
   pour la version web (`expo start --web`) ; voir `default.services.yml`,
   section `cors.config`.

## Serveur (image Docker)

Sur un serveur, le CMS tourne depuis une image (`Dockerfile`) : le code,
`config/sync` et les contenus de départ sont dedans, `composer install
--no-dev` est fait à la construction. Seuls les fichiers téléversés vivent
dans un volume (`web/sites/default/files`).

- **Jenkinsfile** : la branche `dev` publie `ghcr.io/keyaviteam/atoo-cms:dev`
  et la déploie sur le VPS (plateforme d'atoo-infra, profil `cms`, voir
  `atoo-infra/docs/deploiement-dev.md`), puis lance `updatedb` et
  `config:import`.
- **Première installation** (base vide), une fois :

```bash
docker compose exec -u www-data cms vendor/bin/drush site:install minimal \
    --existing-config --account-name=<admin> --account-mail=<email> -y
docker compose exec -u www-data cms vendor/bin/drush atoo:import
```

`atoo:import` crée aussi les listes fermées (aires culturelles, catégories)
s'il en manque : une installation depuis `config/sync` ne les crée pas, ce
sont des contenus et non de la configuration.

## Arborescence

```text
atoo-cms/
├── composer.json                  Drupal 11 (core-recommended) + Drush 13
├── docker-compose.yml             Drupal 11 / PHP 8.3 / Apache + MariaDB 11.4
├── Makefile
├── .env.example
├── config/sync/                   config exportée (remplie par make install)
├── content/                       seed.json et photos : contenus de départ
├── scripts/                       extraction des contenus depuis l'appli
└── web/
    ├── sites/default/settings.php réglages lus dans l'environnement, aucun secret
    └── modules/custom/atoo_contenu/
        ├── atoo_contenu.info.yml
        ├── atoo_contenu.module    contraintes de l'identifiant
        ├── atoo_contenu.install   formulaires, listes fermées, permissions, Claro
        ├── src/Drush/Commands/    atoo:import (contenus de départ)
        └── config/install/        5 vocabulaires, 1 média, 6 types, 33 stockages, 49 champs, 1 rôle
```
