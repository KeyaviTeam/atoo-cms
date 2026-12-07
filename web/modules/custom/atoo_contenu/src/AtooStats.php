<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu;

use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Les nombres du back-office : menu de gauche et cartes « À faire ».
 *
 * Requêtes de comptage seulement (aucune entité chargée). Elles respectent les
 * droits du compte connecté : un éditeur ne compte que ce qu'il peut voir.
 * Les pages qui les affichent portent les tags de cache node_list et media_list,
 * donc les nombres se mettent à jour dès qu'un contenu change.
 */
final class AtooStats {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /** Nombre de contenus d'un type, avec des conditions [champ => valeur]. */
  public function count(string $type, array $conditions = []): int {
    $query = $this->entityTypeManager->getStorage('node')->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', $type);
    foreach ($conditions as $field => $value) {
      $query->condition($field, $value);
    }
    return (int) $query->count()->execute();
  }

  /** Nombre de contenus par type, pour le menu. */
  public function byType(): array {
    $counts = [];
    foreach (ATOO_CONTENU_TYPES as $type) {
      $counts[$type] = $this->count($type);
    }
    return $counts;
  }

  public function photos(): int {
    return (int) $this->entityTypeManager->getStorage('media')->getQuery()
      ->accessCheck(TRUE)
      ->condition('bundle', 'photo')
      ->count()->execute();
  }

  /** Œuvres dont le cartel n'est pas encore relu (sceau éteint dans l'appli). */
  public function cartelsToReview(): int {
    return $this->count('oeuvre', ['field_cartel_relu' => 0]);
  }

  /** Lieux sans photo : l'appli affiche encore sa photo embarquée. */
  public function placesWithoutPhoto(): int {
    return (int) $this->entityTypeManager->getStorage('node')->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'lieu')
      ->notExists('field_photo')
      ->count()->execute();
  }

  /** Événements pas encore terminés (dates stockées en UTC, sans fuseau). */
  public function upcomingEvents(): int {
    return (int) $this->entityTypeManager->getStorage('node')->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'evenement')
      ->condition('field_dates.end_value', gmdate('Y-m-d\TH:i:s'), '>=')
      ->count()->execute();
  }

}
