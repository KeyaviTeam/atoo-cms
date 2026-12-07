<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu\Drush\Commands;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\FileRepositoryInterface;
use Drupal\media\MediaInterface;
use Drupal\node\NodeInterface;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;

/**
 * Importe dans le CMS les contenus que l'appli avait écrits en dur.
 *
 * La source est content/seed.json (produit par scripts/extraire-contenu-appli.mjs)
 * et ses photos, dans content/photos.
 *
 * Choix :
 * - On retrouve chaque contenu par son identifiant (field_code) : relancer la
 *   commande ne crée pas de doublon.
 * - Par défaut, un contenu déjà présent n'est PAS touché : ce qu'un éditeur a
 *   corrigé dans l'admin n'est jamais écrasé. --mettre-a-jour force la reprise.
 *   Seule exception : la photo d'un lieu, ajoutée si le lieu n'en a pas encore.
 * - Chaque contenu est validé par Drupal avant d'être enregistré (champs
 *   obligatoires, format de l'identifiant) : une erreur arrête l'import.
 * - Les listes fermées (aires culturelles, catégories) ne sont pas complétées :
 *   une valeur inconnue est une erreur, l'appli filtre sur ces noms exacts.
 */
final class AtooImportCommands extends DrushCommands {

  use AutowireTrait;

  /** Dossier des photos importées, dans les fichiers publics. */
  private const PHOTO_DIR = 'public://atoo/import';

  /** Vocabulaires où un terme peut être créé à l'import. */
  private const OPEN_VOCABULARIES = ['ville', 'peuple'];

  /** Bilan affiché à la fin : [type => [créés, mis à jour, inchangés]]. */
  private array $report = [];

  private bool $update = FALSE;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileSystemInterface $fileSystem,
    private readonly FileRepositoryInterface $fileRepository,
  ) {
    parent::__construct();
  }

  /**
   * Importe content/seed.json : photos, œuvres, galeries, musées, lieux, itinéraires.
   */
  #[CLI\Command(name: 'atoo:import')]
  #[CLI\Argument(name: 'file', description: 'Fichier JSON à importer (par défaut : content/seed.json du projet).')]
  #[CLI\Option(name: 'mettre-a-jour', description: 'Réécrit aussi les contenus déjà présents (écrase les corrections faites dans l\'admin).')]
  #[CLI\Usage(name: 'drush atoo:import', description: 'Crée ce qui manque, sans toucher à l\'existant.')]
  public function import(?string $file = NULL, array $options = ['mettre-a-jour' => FALSE]): void {
    $this->update = (bool) $options['mettre-a-jour'];
    $file ??= DRUPAL_ROOT . '/../content/seed.json';
    $seedPath = realpath($file);
    if ($seedPath === FALSE || !is_file($seedPath)) {
      throw new \RuntimeException("Fichier introuvable : $file");
    }
    $seed = json_decode((string) file_get_contents($seedPath), TRUE, 32, JSON_THROW_ON_ERROR);
    $baseDir = dirname($seedPath);

    // Listes fermées (aires culturelles, catégories) : ce sont des contenus,
    // pas de la configuration. Une installation depuis config/sync
    // (site:install --existing-config, un collègue ou un serveur) ne les crée
    // pas : on les ajoute ici s'il en manque, sans toucher aux existantes.
    \Drupal::moduleHandler()->loadInclude('atoo_contenu', 'install');
    _atoo_contenu_install_terms();

    // Ordre imposé par les références : photos avant œuvres et musées, lieux
    // avant les itinéraires qui les enchaînent.
    $photos = [];
    foreach ($seed['photos'] ?? [] as $photo) {
      $photos[$photo['code']] = $this->importPhoto($photo, $baseDir);
    }
    $photo = function (?string $code) use ($photos): ?int {
      if ($code === NULL) {
        return NULL;
      }
      return isset($photos[$code]) ? (int) $photos[$code]->id() : throw new \RuntimeException("Photo « $code » absente de la liste photos.");
    };

    foreach ($seed['oeuvres'] ?? [] as $item) {
      $this->saveNode('oeuvre', $item, [
        'field_salle' => $item['salle'],
        'field_ordre' => (int) $item['ordre'],
        'field_a_la_une' => (bool) ($item['a_la_une'] ?? FALSE),
        'field_nom_avec_article' => $item['nom_avec_article'],
        'field_peuple' => $this->term('peuple', $item['peuple']),
        'field_region' => $item['region'],
        'field_aire_culturelle' => $this->term('aire_culturelle', $item['aire_culturelle']),
        'field_ville' => $this->term('ville', $item['ville']),
        'field_matiere' => $item['matiere'],
        'field_photographie_a' => $item['photographie_a'],
        'field_photo' => $photo($item['photo']),
        'field_cartel_relu' => (bool) $item['cartel_relu'],
      ]);
    }

    foreach ($seed['galeries'] ?? [] as $item) {
      $this->saveNode('galerie', $item, [
        'field_quartier' => $item['quartier'],
        'field_ville' => $this->term('ville', $item['ville']),
        'field_presentation' => $item['presentation'],
        'field_site_web' => ['uri' => $this->httpsUrl($item['site_web'])],
        'field_recherche_carte' => $item['recherche_carte'],
        'field_motif' => $item['motif'],
      ]);
    }

    foreach ($seed['musees'] ?? [] as $item) {
      $this->saveNode('musee', $item, [
        'field_quartier' => $item['quartier'],
        'field_ville' => $this->term('ville', $item['ville']),
        'field_presentation' => $item['presentation'],
        'field_recherche_carte' => $item['recherche_carte'],
        'field_photo' => $photo($item['photo']),
      ]);
    }

    foreach ($seed['lieux'] ?? [] as $item) {
      $this->saveNode('lieu', $item, [
        'field_ville' => $this->term('ville', $item['ville']),
        'field_categorie_lieu' => $this->term('categorie_lieu', $item['categorie']),
        'field_resume' => $item['resume'],
        'field_mot_atoo' => $item['mot_atoo'],
        'field_photo' => $photo($item['photo'] ?? NULL),
      ], ['field_photo']);
    }

    foreach ($seed['itineraires'] ?? [] as $item) {
      $this->saveNode('itineraire', $item, [
        'field_duree' => $item['duree'],
        'field_longueur' => $item['longueur'],
        'field_villes' => array_map(fn (string $ville) => $this->term('ville', $ville), $item['villes']),
        'field_etapes' => array_map(fn (string $code) => $this->lieuId($code), $item['etapes']),
      ]);
    }

    $rows = [];
    foreach ($this->report as $type => [$created, $updated, $kept]) {
      $rows[] = [$type, $created, $updated, $kept];
    }
    $this->io()->table(['Type', 'Créés', 'Mis à jour', 'Inchangés'], $rows);
  }

  /**
   * Copie une photo dans les fichiers publics et crée son média.
   *
   * Le fichier garde son nom (public://atoo/import/dan.jpg) : c'est lui qui
   * permet de retrouver le média à la relance.
   */
  private function importPhoto(array $photo, string $baseDir): MediaInterface {
    $source = realpath($baseDir . '/' . $photo['fichier']);
    // Le chemin vient du JSON : on refuse tout ce qui sort du dossier du seed.
    if ($source === FALSE || !str_starts_with($source, $baseDir . DIRECTORY_SEPARATOR) || !is_file($source)) {
      throw new \RuntimeException("Photo introuvable ou hors du dossier : {$photo['fichier']}");
    }
    $uri = self::PHOTO_DIR . '/' . basename($source);
    $mediaStorage = $this->entityTypeManager->getStorage('media');

    $files = $this->entityTypeManager->getStorage('file')->loadByProperties(['uri' => $uri]);
    $file = reset($files) ?: NULL;
    $media = NULL;
    if ($file) {
      $ids = $mediaStorage->getQuery()->accessCheck(FALSE)
        ->condition('bundle', 'photo')
        ->condition('field_media_image.target_id', $file->id())
        ->range(0, 1)
        ->execute();
      $media = $ids ? $mediaStorage->load(reset($ids)) : NULL;
    }
    if ($media && !$this->update) {
      $this->count('photo', 2);
      return $media;
    }

    if (!$file) {
      $dir = self::PHOTO_DIR;
      $this->fileSystem->prepareDirectory($dir, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
      $file = $this->fileRepository->writeData((string) file_get_contents($source), $uri, FileExists::Replace);
    }

    $isNew = $media === NULL;
    $media ??= $mediaStorage->create(['bundle' => 'photo', 'langcode' => 'fr', 'uid' => 1]);
    $media->set('name', $photo['alt']);
    $media->set('field_media_image', ['target_id' => $file->id(), 'alt' => $photo['alt']]);
    $media->set('field_credit_auteur', $photo['auteur']);
    $media->set('field_licence', $photo['licence']);
    $media->setPublished();
    $this->validateAndSave($media, "photo {$photo['code']}");
    $this->count('photo', $isNew ? 0 : 1);
    return $media;
  }

  /**
   * Crée (ou, avec --mettre-a-jour, réécrit) un contenu retrouvé par son identifiant.
   *
   * @param string[] $fillIfEmpty
   *   Champs complétés sur un contenu déjà présent, s'ils sont encore vides
   *   (ex. la photo d'un lieu trouvée après coup). Un champ rempli dans
   *   l'admin n'est jamais remplacé.
   */
  private function saveNode(string $type, array $item, array $fields, array $fillIfEmpty = []): void {
    $node = $this->findNode($type, $item['code']);
    if ($node && !$this->update) {
      $filled = FALSE;
      foreach ($fillIfEmpty as $name) {
        if ($node->get($name)->isEmpty() && $fields[$name] !== NULL) {
          $node->set($name, $fields[$name]);
          $filled = TRUE;
        }
      }
      if ($filled) {
        $this->validateAndSave($node, "$type {$item['code']}");
      }
      $this->count($type, $filled ? 1 : 2);
      return;
    }
    $isNew = $node === NULL;
    $node ??= $this->entityTypeManager->getStorage('node')->create([
      'type' => $type,
      'langcode' => 'fr',
      'uid' => 1,
    ]);
    $node->set('title', $item['titre']);
    $node->set('field_code', $item['code']);
    foreach ($fields as $name => $value) {
      $node->set($name, $value);
    }
    $node->setPublished();
    $this->validateAndSave($node, "$type {$item['code']}");
    $this->count($type, $isNew ? 0 : 1);
  }

  private function findNode(string $type, string $code): ?NodeInterface {
    $nodes = $this->entityTypeManager->getStorage('node')
      ->loadByProperties(['type' => $type, 'field_code' => $code]);
    return reset($nodes) ?: NULL;
  }

  /** Une étape d'itinéraire : le lieu doit déjà exister. */
  private function lieuId(string $code): int {
    $lieu = $this->findNode('lieu', $code);
    return $lieu ? (int) $lieu->id() : throw new \RuntimeException("Étape inconnue : lieu « $code ».");
  }

  /**
   * Identifiant d'un terme. Créé s'il manque, seulement dans les vocabulaires ouverts.
   */
  private function term(string $vid, string $name): int {
    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $terms = $storage->loadByProperties(['vid' => $vid, 'name' => $name]);
    if ($term = reset($terms)) {
      return (int) $term->id();
    }
    if (!in_array($vid, self::OPEN_VOCABULARIES, TRUE)) {
      throw new \RuntimeException("« $name » n'existe pas dans la liste fermée $vid.");
    }
    $term = $storage->create(['vid' => $vid, 'name' => $name, 'langcode' => 'fr']);
    $this->validateAndSave($term, "terme $vid « $name »");
    return (int) $term->id();
  }

  /** Les liens viennent du JSON : seul https est accepté (pas de javascript:, ni http). */
  private function httpsUrl(string $url): string {
    if (parse_url($url, PHP_URL_SCHEME) !== 'https' || !filter_var($url, FILTER_VALIDATE_URL)) {
      throw new \RuntimeException("Lien refusé (https seulement) : $url");
    }
    return $url;
  }

  /** Enregistre seulement si Drupal ne trouve aucune violation. */
  private function validateAndSave(ContentEntityInterface $entity, string $label): void {
    $violations = $entity->validate();
    if ($violations->count() > 0) {
      $messages = [];
      foreach ($violations as $violation) {
        $messages[] = $violation->getPropertyPath() . ' : ' . strip_tags((string) $violation->getMessage());
      }
      throw new \RuntimeException("$label refusé : " . implode(' ; ', $messages));
    }
    $entity->save();
  }

  /** $column : 0 créé, 1 mis à jour, 2 inchangé. */
  private function count(string $type, int $column): void {
    $this->report[$type] ??= [0, 0, 0];
    $this->report[$type][$column]++;
  }

}
