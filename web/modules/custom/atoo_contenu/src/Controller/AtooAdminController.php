<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu\Controller;

use Drupal\atoo_contenu\AtooCampagne;
use Drupal\atoo_contenu\AtooStats;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\image\Entity\ImageStyle;
use Drupal\media\MediaInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Pages du back-office Atoo : tableau de bord et œuvres (liste ou salle).
 *
 * Accès : permission « access content overview » (routing.yml). Le rendu passe
 * par des gabarits Twig, qui échappent tout texte saisi.
 */
final class AtooAdminController extends ControllerBase {

  /** Ordre des places, comme dans la salle de l'appli. */
  private const SALLES = ['masque' => 'Masque', 'figure' => 'Figure', 'pagne' => 'Pagne', 'bijou' => 'Bijou', 'intermede' => 'Intermède'];

  /** Libellés des licences (valeurs machine du média Photo). */
  private const LICENCES = [
    'cc0' => 'CC0',
    'domaine_public' => 'Domaine public',
    'cc_by_2_0' => 'CC BY 2.0',
    'cc_by_3_0' => 'CC BY 3.0',
    'cc_by_sa_3_0' => 'CC BY-SA 3.0',
    'cc_by_sa_4_0' => 'CC BY-SA 4.0',
    'unsplash' => 'Licence Unsplash',
    'autorisation_ecrite' => 'Autorisation écrite',
    'atoo' => 'Photo Atoo',
  ];

  public function __construct(private readonly AtooStats $stats) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('atoo_contenu.stats'));
  }

  /**
   * Tableau de bord : ce qui reste à faire pour que l'appli soit complète.
   */
  public function dashboard(): array {
    return [
      '#theme' => 'atoo_dashboard',
      '#todo' => $this->todoCards(),
      '#cache' => ['tags' => ['node_list', 'media_list'], 'contexts' => ['user.permissions']],
    ];
  }

  /**
   * Cartes « À faire » : tableau de bord et haut de la page Œuvres (maquette).
   */
  private function todoCards(): array {
    $content = fn (string $type) => Url::fromRoute('system.admin_content', [], ['query' => ['type' => $type]]);
    // Zéro a son propre message : en français, Drupal range 0 avec le
    // singulier, et « @count lieu » afficherait « 0 lieu ».
    $cartels = $this->stats->cartelsToReview();
    $places = $this->stats->placesWithoutPhoto();
    return [
      [
        'kicker' => $this->t('À faire relire'),
        'value' => $cartels > 0 ? $this->formatPlural($cartels, '@count cartel', '@count cartels') : $this->t('Tous relus'),
        'text' => $cartels > 0
          ? $this->t("Pas encore relus par un musée : le sceau reste éteint dans l'appli.")
          : $this->t("Chaque œuvre porte le sceau « cartel relu » dans l'appli."),
        'url' => Url::fromRoute('atoo_contenu.oeuvres'),
        'alert' => $cartels > 0,
      ],
      [
        'kicker' => $this->t('Photos manquantes'),
        'value' => $places > 0 ? $this->formatPlural($places, '@count lieu', '@count lieux') : $this->t('Aucune'),
        'text' => $places > 0
          ? $this->t("Ces lieux affichent « Photo à fournir » dans Découvrir.")
          : $this->t('Chaque lieu a sa vraie photo, créditée.'),
        'url' => $content('lieu'),
        'alert' => $places > 0,
      ],
      [
        'kicker' => $this->t('Événements'),
        'value' => $this->stats->upcomingEvents() > 0
          ? $this->formatPlural($this->stats->upcomingEvents(), '1 à venir', '@count à venir')
          : $this->t('Aucun à venir'),
        'text' => $this->stats->upcomingEvents() > 0
          ? $this->t("Visibles dans Découvrir jusqu'à leur fin.")
          : $this->t("L'appli affiche « Pas d'événement annoncé »."),
        'url' => $content('evenement'),
        'alert' => FALSE,
      ],
    ];
  }

  /**
   * Campagnes de l'accueil : nom, dates, état, de quoi modifier ou supprimer.
   */
  public function campagnes(): array {
    $etats = [
      'en_cours' => $this->t('En cours'),
      'programmee' => $this->t('Programmée'),
      'terminee' => $this->t('Terminée'),
      'brouillon' => $this->t('Brouillon'),
    ];
    $date = fn (?string $d) => $d ? \Drupal::service('date.formatter')->format(strtotime($d . 'T12:00:00Z'), 'custom', 'j F Y', 'UTC') : NULL;
    $rows = [];
    foreach (AtooCampagne::list() as $id => $c) {
      $du = $date($c['du']);
      $au = $date($c['au']);
      $couleurs = AtooCampagne::couleurs($c);
      $etat = AtooCampagne::etat($c);
      $rows[] = [
        'nom' => $c['nom'] ?: (AtooCampagne::MODELES[$c['modele']][0] ?? $this->t('Campagne')),
        'titre' => $c['titre'],
        'periode' => match (TRUE) {
          $du && $au => $this->t('du @du au @au', ['@du' => $du, '@au' => $au]),
          (bool) $du => $this->t('à partir du @du', ['@du' => $du]),
          (bool) $au => $this->t('jusqu’au @au', ['@au' => $au]),
          default => $this->t('Dates à saisir'),
        },
        'etat' => $etat,
        'etat_label' => $etats[$etat],
        'haut' => $couleurs['haut'],
        'bas' => $couleurs['bas'],
        'edit' => Url::fromRoute('atoo_contenu.campagne', ['id' => $id])->toString(),
        'delete' => Url::fromRoute('atoo_contenu.campagne_supprimer', ['id' => $id])->toString(),
      ];
    }
    return [
      '#theme' => 'atoo_campagnes',
      '#rows' => $rows,
      '#add' => Url::fromRoute('atoo_contenu.campagne', ['id' => 'nouvelle'])->toString(),
      '#attached' => ['library' => ['atoo_contenu/campagnes']],
      '#cache' => ['tags' => [\Drupal\atoo_contenu\AtooReglages::CACHE_TAG], 'max-age' => 3600],
    ];
  }

  public function oeuvres(Request $request): array {
    return $this->oeuvresPage($request, 'liste');
  }

  public function salle(Request $request): array {
    return $this->oeuvresPage($request, 'salle');
  }

  /**
   * Les œuvres, en tableau (liste) ou en cartes rangées comme dans l'appli (salle).
   *
   * Filtres dans l'adresse : ?salle= (une des trois places) et ?q= (nom, peuple
   * ou ville). Toute autre valeur est ignorée. Filtrage en PHP : la collection
   * compte quelques dizaines d'œuvres, pas des milliers.
   */
  private function oeuvresPage(Request $request, string $mode): array {
    $salle = (string) $request->query->get('salle', '');
    $salle = isset(self::SALLES[$salle]) ? $salle : '';
    $q = mb_substr(trim((string) $request->query->get('q', '')), 0, 100);

    $all = $this->loadOeuvres();
    $counts = ['' => count($all)];
    foreach (array_keys(self::SALLES) as $key) {
      $counts[$key] = count(array_filter($all, fn ($row) => $row['salle'] === $key));
    }
    $rows = array_values(array_filter($all, function (array $row) use ($salle, $q): bool {
      if ($salle !== '' && $row['salle'] !== $salle) {
        return FALSE;
      }
      return $q === '' || mb_stripos("{$row['title']} {$row['people']} {$row['town']}", $q) !== FALSE;
    }));

    $route = $mode === 'salle' ? 'atoo_contenu.oeuvres_salle' : 'atoo_contenu.oeuvres';
    $tabs = [];
    foreach (['' => $this->t('Toutes')] + self::SALLES as $key => $label) {
      $query = array_filter(['salle' => $key, 'q' => $q]);
      $tabs[] = [
        'label' => $label,
        'count' => $counts[$key],
        'url' => Url::fromRoute($route, [], ['query' => $query]),
        'active' => $key === $salle,
      ];
    }

    $add = Url::fromRoute('node.add', ['node_type' => 'oeuvre']);
    return [
      '#theme' => 'atoo_oeuvres',
      '#mode' => $mode,
      '#rows' => $rows,
      '#groups' => $mode === 'salle' ? $this->groupBySalle($rows) : [],
      '#tabs' => $tabs,
      '#q' => $q,
      '#salle' => $salle,
      '#total' => $counts[''],
      '#todo' => $this->todoCards(),
      '#urls' => [
        'liste' => Url::fromRoute('atoo_contenu.oeuvres', [], ['query' => array_filter(['salle' => $salle, 'q' => $q])]),
        'salle' => Url::fromRoute('atoo_contenu.oeuvres_salle', [], ['query' => array_filter(['salle' => $salle, 'q' => $q])]),
        'search' => Url::fromRoute($route),
        'add' => $add->access() ? $add : NULL,
      ],
      '#cache' => [
        'tags' => ['node_list', 'media_list'],
        'contexts' => ['url.query_args:salle', 'url.query_args:q', 'user.permissions'],
      ],
    ];
  }

  /** Toutes les œuvres visibles par ce compte, dans l'ordre de la salle. */
  private function loadOeuvres(): array {
    $storage = $this->entityTypeManager()->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(TRUE)->condition('type', 'oeuvre')->execute();
    $rows = [];
    foreach ($storage->loadMultiple($ids) as $node) {
      if ($node instanceof NodeInterface && $node->access('view')) {
        $rows[] = $this->row($node);
      }
    }
    $rank = array_flip(array_keys(self::SALLES));
    usort($rows, fn ($a, $b) => [$rank[$a['salle']] ?? 9, $a['ordre']] <=> [$rank[$b['salle']] ?? 9, $b['ordre']]);
    return $rows;
  }

  private function row(NodeInterface $node): array {
    $termName = fn (string $field) => $node->get($field)->entity?->label() ?? '';
    $media = $node->get('field_photo')->entity;
    $salle = (string) $node->get('field_salle')->value;
    return [
      'title' => $node->label(),
      'edit' => $node->toUrl('edit-form'),
      'people' => $termName('field_peuple'),
      'area' => $termName('field_aire_culturelle'),
      'town' => $termName('field_ville'),
      'salle' => $salle,
      'salle_label' => self::SALLES[$salle] ?? '',
      'ordre' => (int) $node->get('field_ordre')->value,
      'featured' => (bool) $node->get('field_a_la_une')->value,
      'published' => $node->isPublished(),
      'reviewed' => (bool) $node->get('field_cartel_relu')->value,
      'photo' => $media instanceof MediaInterface ? $this->photoUrl($media) : NULL,
      'credit' => $media instanceof MediaInterface ? $this->credit($media) : '',
    ];
  }

  /** Miniature (style d'image « medium ») pour la liste et les cartes. */
  private function photoUrl(MediaInterface $media): ?string {
    $file = $media->get('field_media_image')->entity;
    if (!$file) {
      return NULL;
    }
    $style = ImageStyle::load('medium');
    return $style ? $style->buildUrl($file->getFileUri()) : $file->createFileUrl();
  }

  private function credit(MediaInterface $media): string {
    $author = (string) $media->get('field_credit_auteur')->value;
    $licence = self::LICENCES[(string) $media->get('field_licence')->value] ?? '';
    return $author !== '' ? "© $author · $licence" : '';
  }

  /** Cartes de la salle : masques, figures, pagnes, bijoux, puis l'intermède. */
  private function groupBySalle(array $rows): array {
    $groups = [];
    foreach (self::SALLES as $key => $label) {
      $items = array_values(array_filter($rows, fn ($row) => $row['salle'] === $key));
      if ($items) {
        $groups[] = ['key' => $key, 'label' => match ($key) { 'intermede' => $label, 'bijou' => 'Bijoux', default => $label . 's' }, 'items' => $items];
      }
    }
    return $groups;
  }

}
