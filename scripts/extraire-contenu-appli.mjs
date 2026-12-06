#!/usr/bin/env node
/**
 * Extrait les contenus Culture et Découverte écrits en dur dans l'appli
 * (Atoo_Client) vers content/seed.json, et copie les photos dans content/photos.
 *
 * Usage (Node 23.2 ou plus, pour stripTypeScriptTypes) :
 *   node scripts/extraire-contenu-appli.mjs ../Atoo_Client
 *
 * À lancer une fois, au moment de passer l'appli sur le CMS : ensuite, le CMS
 * devient la source et l'on ne saisit plus que dans l'admin Drupal.
 *
 * Choix : on exécute les fichiers .ts de l'appli (sans leurs types) plutôt que
 * de les lire à la main : les données sortent exactement telles que l'appli
 * les affiche. Les seuls imports d'exécution (icônes, réglages de version,
 * images) sont remplacés par des bouchons : aucun code de l'appli n'est appelé.
 */
import { readFileSync, writeFileSync, mkdirSync, copyFileSync, existsSync } from 'node:fs';
import { join, resolve, basename } from 'node:path';
import { stripTypeScriptTypes } from 'node:module';
import vm from 'node:vm';

const appRoot = resolve(process.argv[2] ?? '../Atoo_Client');
const cmsRoot = resolve(import.meta.dirname, '..');
const features = join(appRoot, 'src/features');
if (!existsSync(features)) {
  console.error(`Dossier introuvable : ${features}`);
  process.exit(1);
}

/** Exécute un fichier de données .ts et rend ses exports. */
function loadTs(file, stubs = {}) {
  let code = stripTypeScriptTypes(readFileSync(join(features, file), 'utf8'));
  // Imports d'exécution : remplacés par les bouchons passés en paramètre.
  code = code.replace(/^import [^;]+;$/gm, '');
  code = code.replace(/^export const (\w+)/gm, 'const $1 = exports.$1');
  const exports = {};
  // Une image de l'appli (require('…/dan.jpg')) devient son seul nom de fichier.
  const require = (path) => ({ asset: basename(path) });
  vm.runInNewContext(code, { exports, require, ...stubs }, { filename: file });
  return exports;
}

const { ARTWORKS, MASKS, FIGURES, KORHOGO_CLOTH, FEATURED } = loadTs('culture/artworks.ts');

/** Place dans la salle et rang, tels que l'appli les range aujourd'hui. */
function placeInRoom(artwork) {
  if (artwork.id === KORHOGO_CLOTH.id) return { salle: 'intermede', ordre: 1 };
  const mask = MASKS.findIndex((m) => m.id === artwork.id);
  if (mask >= 0) return { salle: 'masque', ordre: mask + 1 };
  const figure = FIGURES.findIndex((m) => m.id === artwork.id);
  if (figure >= 0) return { salle: 'figure', ordre: figure + 1 };
  throw new Error(`Œuvre hors de la salle : ${artwork.id}`);
}
const { GALLERIES, MUSEUMS } = loadTs('culture/galleries.ts');
const { DISCOVER_PLACES } = loadTs('discover/places.ts', { RESTAURANTS_OPEN: false, Ionicons: {} });
const { ITINERARIES } = loadTs('discover/itineraries.ts', { DISCOVER_PLACES });

// Valeurs machine de la liste « Licence » du média Photo.
const LICENCES = {
  'CC0': 'cc0',
  'Domaine public': 'domaine_public',
  'CC BY 2.0': 'cc_by_2_0',
  'CC BY-SA 3.0': 'cc_by_sa_3_0',
  'CC BY-SA 4.0': 'cc_by_sa_4_0',
};

/** « Cocody, Abidjan » → quartier « Cocody », ville « Abidjan » (dernière virgule). */
function splitArea(area) {
  const i = area.lastIndexOf(',');
  return { quartier: area.slice(0, i).trim(), ville: area.slice(i + 1).trim() };
}

const photos = [];
const photosDir = join(cmsRoot, 'content/photos');
mkdirSync(photosDir, { recursive: true });

/** Enregistre une photo locale de l'appli ; rend son code. */
function addPhoto(photo, credit, alt) {
  const file = photo.asset;
  const licence = LICENCES[credit.licence];
  if (!licence) throw new Error(`Licence inconnue « ${credit.licence} » pour ${file}`);
  copyFileSync(join(appRoot, 'assets/images/culture', file), join(photosDir, file));
  const code = file.replace(/\.\w+$/, '');
  photos.push({ code, fichier: `photos/${file}`, alt, auteur: credit.author, licence });
  return code;
}

const seed = {
  source: 'Atoo_Client, src/features/culture et src/features/discover',
  extrait_le: new Date().toISOString().slice(0, 10),
  photos,
  oeuvres: ARTWORKS.map((a) => ({
    code: a.id,
    titre: a.name,
    ...placeInRoom(a),
    a_la_une: a.id === FEATURED.id,
    nom_avec_article: a.theName,
    peuple: a.people,
    region: a.region,
    aire_culturelle: a.area,
    ville: a.town,
    matiere: a.material ?? null,
    photographie_a: a.photographedAt ?? null,
    photo: addPhoto(a.photo, a.credit, a.name),
    cartel_relu: a.reviewed,
  })),
  galeries: GALLERIES.map((g) => ({
    code: g.id,
    titre: g.name,
    ...splitArea(g.area),
    presentation: g.about,
    site_web: g.website,
    recherche_carte: g.mapQuery,
    motif: g.motif,
  })),
  musees: MUSEUMS.map((m) => ({
    code: m.id,
    titre: m.name,
    ...splitArea(m.area),
    presentation: m.about,
    recherche_carte: m.mapQuery,
    photo: addPhoto(m.photo, m.credit, `Bâtiment du ${m.name.charAt(0).toLowerCase()}${m.name.slice(1)}`),
  })),
  // Photos des lieux : non reprises. Ce sont des images Unsplash génériques
  // (pas le vrai lieu) et sans auteur connu ; le crédit est obligatoire.
  lieux: DISCOVER_PLACES.map((p) => ({
    code: p.id,
    titre: p.name,
    ville: p.city,
    categorie: p.category,
    resume: p.summary,
    mot_atoo: p.description ?? null,
  })),
  itineraires: ITINERARIES.map((i) => ({
    code: i.id,
    titre: i.title,
    duree: i.duration,
    longueur: i.length,
    villes: i.cities,
    etapes: i.stopIds,
  })),
};

writeFileSync(join(cmsRoot, 'content/seed.json'), JSON.stringify(seed, null, 2) + '\n');
console.log(`content/seed.json : ${seed.oeuvres.length} œuvres, ${seed.galeries.length} galeries, ${seed.musees.length} musée(s), ${seed.lieux.length} lieux, ${seed.itineraires.length} itinéraires, ${photos.length} photos.`);
