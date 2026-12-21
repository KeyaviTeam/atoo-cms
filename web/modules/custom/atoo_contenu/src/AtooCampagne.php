<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu;

use Drupal\Core\Cache\Cache;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\TermInterface;

/**
 * Campagnes de l'accueil de l'appli (Noël, Bonne année, Saint-Valentin…).
 *
 * Une carte sous la recherche : un fond en dégradé, un grand chiffre ou mot,
 * un décor (le A d'Atoo habillé pour la fête), une pastille, un titre, une
 * ligne de texte et une destination dans l'appli. L'équipe en prépare autant
 * qu'elle veut, chacune avec ses dates ; l'appli montre celle dont les dates
 * couvrent le jour. Rien n'est embarqué dans l'appli : couleurs et décor
 * viennent d'ici, une nouvelle fête ne demande pas de nouvelle version.
 *
 * Comme les autres réglages (AtooReglages), les campagnes sont rangées dans
 * le State : un déploiement réimporte la config du dépôt et les effacerait.
 *
 * Sécurité : l'appli affiche les textes tels quels (texte brut, jamais du
 * HTML) et ne suit aucune adresse saisie ici : la destination est choisie
 * dans une liste fermée. Le décor est un SVG nettoyé (AtooSvg), servi par
 * AtooReglagesApiController::decor. Les couleurs sont des « #RRGGBB » et le
 * texte doit rester lisible sur le fond (contraste vérifié à l'enregistrement).
 */
final class AtooCampagne {

  /** Clé du State : [identifiant => campagne]. */
  private const STATE = 'atoo_contenu.campagnes';

  /** Ancienne clé (une seule campagne), relue une fois par la mise à jour 11013. */
  public const STATE_ANCIENNE = 'atoo_contenu.campagne';

  /** Campagnes envoyées à l'appli au plus (les prochaines d'abord). */
  private const MAX_APPLI = 12;

  /**
   * Modèles : de quoi préremplir une campagne (couleurs, décor du dossier
   * « decors » du module, grand chiffre, pastille, titre, ligne).
   * Couleurs : fond haut, fond bas, texte, pastille.
   */
  public const MODELES = [
    'noel' => ['Noël', '25', 'Les fêtes', 'Noël en famille', '', ['#B3172F', '#8E0F24', '#FFFFFF', '#F2C14E']],
    'bonne_annee' => ['Bonne année', '2027', 'Bonne année', 'Bonne année 2027', 'Fêter le passage', ['#1B2456', '#0E1330', '#FFFFFF', '#FF6900']],
    'saint_valentin' => ['Saint-Valentin', '14', 'Saint-Valentin', 'Un week-end à deux', 'Chambres pour deux', ['#E0457B', '#7E1846', '#FFFFFF', '#FFFFFF']],
    'paquinou' => ['Paquinou · Pâques', 'Pâques', 'Paquinou', 'Rentrer au village', 'Séjours en famille', ['#FFD978', '#EE9B1D', '#141833', '#141833']],
    'fete_meres' => ['Fête des mères', 'Maman', 'Fête des mères', 'Un séjour pour maman', 'Offrir une nuit', ['#FFE1D4', '#F8B49C', '#141833', '#FF6900']],
    'tabaski' => ['Tabaski', '', 'Tabaski', 'Bonne fête de Tabaski', 'Réunir la famille', ['#0F7A4E', '#0A4A30', '#FFFFFF', '#F2C14E']],
    'korite' => ['Korité · fin du ramadan', '', 'Korité', 'Bonne fête de Korité', 'Se retrouver', ['#17617A', '#0B2C3F', '#FFFFFF', '#F2C14E']],
    'independance' => ['Fête de l’Indépendance', '7', '7 août', 'Le 7 août, on part', 'Week-end de l’Indépendance', ['#FFFFFF', '#F3F5FA', '#141833', '#FF6900']],
    // Carnaval : dix décors, la fête et la chambre dans la même image.
    'carnaval_pancarte' => ['La pancarte de porte', '', 'Carnaval', 'La fête, puis la chambre', 'Réserver une chambre', ['#FF6A5C', '#F2483F', '#141833', '#FFFFFF']],
    'carnaval_facade' => ['La fenêtre', '', 'Carnaval', 'Choisissez votre fenêtre', 'Voir les chambres', ['#FF9CCB', '#FF74B2', '#141833', '#141833']],
    'carnaval_tete' => ['La grosse tête', '', 'Carnaval', 'Le carnaval commence', 'Voir les chambres', ['#1CC8BC', '#0FA89F', '#141833', '#FFD23F']],
    'carnaval_nuit' => ['Le masque de nuit', '', 'Carnaval', 'Gardez le masque', 'Dormir après la parade', ['#CDBDFF', '#AE97FA', '#141833', '#141833']],
    'carnaval_neon' => ['Nuit de parade', '', 'Carnaval', 'Danser tard, dormir à côté', 'Voir les hôtels', ['#2B0B52', '#12051F', '#FFFFFF', '#FFE14A']],
    'carnaval_cle' => ['La clé', '', 'Carnaval', 'La clé du carnaval', 'Voir les chambres', ['#FFDD55', '#FFC81F', '#141833', '#141833']],
    'carnaval_mosaique' => ['Mosaïque', '', 'Carnaval', 'Venez défiler, restez dormir', 'Choisir mes nuits', ['#5A32E6', '#3D1BB8', '#FFFFFF', '#FFD23F']],
    'carnaval_valise' => ['La valise', '', 'Carnaval', 'Faites la valise', 'Où dormir', ['#6CCBFF', '#36ABEF', '#141833', '#FFD23F']],
    'carnaval_danseur' => ['Le danseur', '', 'Carnaval', 'Place au carnaval', 'Où dormir', ['#FF7A1A', '#FF6900', '#141833', '#141833']],
    'carnaval_loup' => ['Le loup et la coiffe', '', 'Carnaval', 'Le carnaval arrive', 'Où dormir', ['#FF7A1A', '#FF6900', '#141833', '#141833']],
    'libre' => ['Libre, sans décor', '', '', '', '', ['#26348C', '#1B2563', '#FFFFFF', '#FF6900']],
  ];

  /** Écrans de l'appli où mène la carte : valeur => libellé. */
  public const DESTINATIONS = [
    'decouvrir' => 'Découvrir',
    'evenements' => 'Événements',
    'hotels' => 'Hôtels',
    'residences' => 'Résidences',
    'ville' => 'Une ville : ses hôtels et résidences',
    'evenement' => 'Un événement : sa fiche',
  ];

  /** Longueurs maximales : la carte a une place fixe sur le téléphone. */
  public const MAX = [
    'nom' => 40,
    'marque' => 8,
    'etiquette' => 20,
    'titre' => 32,
    'texte' => 60,
  ];

  /** Les quatre couleurs, dans l'ordre des modèles. */
  public const COULEURS = ['haut' => 'Fond haut', 'bas' => 'Fond bas', 'texte' => 'Texte', 'pastille' => 'Pastille'];

  /** Encre posée sur la pastille : la plus lisible des deux. */
  public const ENCRE = '#141833';

  private const DEFAUTS = [
    'nom' => '',
    'modele' => 'libre',
    'active' => FALSE,
    'du' => NULL,
    'au' => NULL,
    'marque' => '',
    'etiquette' => '',
    'titre' => '',
    'texte' => '',
    'destination' => 'decouvrir',
    // Identifiant du terme « Ville » (destination « ville »).
    'ville' => NULL,
    // Identifiant du contenu « Événement » (destination « evenement »).
    'evenement' => NULL,
    // Décor déposé, déjà nettoyé (AtooSvg) ; NULL : celui du modèle.
    'decor' => NULL,
    // Décor de la banque dont ce dessin est la copie (AtooDecors) ; NULL : aucun.
    'banque' => NULL,
    'couleurs' => [],
  ];

  /**
   * Toutes les campagnes, complétées par les valeurs par défaut, des plus
   * proches aux plus lointaines (sans date de début : à la fin).
   *
   * @return array<string, array<string, mixed>>
   */
  public static function list(): array {
    $saved = \Drupal::state()->get(self::STATE);
    $list = [];
    foreach (is_array($saved) ? $saved : [] as $id => $c) {
      if (is_array($c) && self::idOk((string) $id)) {
        $list[(string) $id] = self::complete($c);
      }
    }
    uasort($list, fn ($a, $b) => [$a['du'] ?? '9999', $a['nom']] <=> [$b['du'] ?? '9999', $b['nom']]);
    return $list;
  }

  /** Une campagne, ou NULL. */
  public static function get(string $id): ?array {
    return self::list()[$id] ?? NULL;
  }

  /**
   * Enregistre une campagne (clés inconnues ignorées) ; identifiant NULL : nouvelle.
   * Vide le cache de /api/atoo/reglages. Renvoie l'identifiant.
   *
   * @param array<string, mixed> $values
   */
  public static function save(?string $id, array $values): string {
    $all = \Drupal::state()->get(self::STATE) ?: [];
    if ($id === NULL || !self::idOk($id)) {
      do {
        $id = bin2hex(random_bytes(4));
      } while (isset($all[$id]));
    }
    $all[$id] = array_intersect_key($values, self::DEFAUTS) + self::complete($all[$id] ?? []);
    \Drupal::state()->set(self::STATE, $all);
    Cache::invalidateTags([AtooReglages::CACHE_TAG]);
    return $id;
  }

  public static function delete(string $id): void {
    $all = \Drupal::state()->get(self::STATE) ?: [];
    unset($all[$id]);
    \Drupal::state()->set(self::STATE, $all);
    Cache::invalidateTags([AtooReglages::CACHE_TAG]);
  }

  /** Identifiant d'une campagne : 8 caractères hexadécimaux. */
  public static function idOk(string $id): bool {
    return (bool) preg_match('/^[a-f0-9]{8}$/', $id);
  }

  /**
   * Couleurs de la campagne : celles saisies, sinon celles du modèle.
   *
   * @return array<string, string>
   */
  public static function couleurs(array $c): array {
    $modele = self::MODELES[$c['modele']] ?? self::MODELES['libre'];
    $out = [];
    foreach (array_keys(self::COULEURS) as $i => $key) {
      $value = $c['couleurs'][$key] ?? NULL;
      $out[$key] = is_string($value) && self::hexOk($value) ? strtoupper($value) : $modele[5][$i];
    }
    return $out;
  }

  /** Le décor (SVG nettoyé) : déposé, sinon celui du modèle ; NULL : aucun. */
  public static function decorSvg(array $c): ?string {
    if (is_string($c['decor']) && $c['decor'] !== '') {
      return $c['decor'];
    }
    $file = self::decorModele($c['modele']);
    return $file ? (string) file_get_contents($file) : NULL;
  }

  /** Fichier du décor d'un modèle, ou NULL. */
  public static function decorModele(string $modele): ?string {
    if (!isset(self::MODELES[$modele]) || !preg_match('/^[a-z_]+$/', $modele)) {
      return NULL;
    }
    $file = dirname(__DIR__) . "/decors/$modele.svg";
    return is_file($file) ? $file : NULL;
  }

  /** Famille d'un modèle dans la banque de décors : carnaval, fetes ou libre. */
  public static function famille(string $modele): string {
    return match (TRUE) {
      $modele === 'libre' => 'libre',
      str_starts_with($modele, 'carnaval_') => 'carnaval',
      default => 'fetes',
    };
  }

  /** Adresse du décor pour l'appli (change avec le dessin), ou NULL. */
  public static function decorPath(string $id, array $c): ?string {
    $svg = self::decorSvg($c);
    return $svg ? "/api/atoo/campagnes/$id/decor/" . self::hash($svg) . '.svg' : NULL;
  }

  /** Empreinte courte d'un décor : son adresse change quand il change. */
  public static function hash(string $svg): string {
    return substr(hash('sha256', $svg), 0, 16);
  }

  /** Jour en Côte d'Ivoire (UTC+0, sans heure d'été), « AAAA-MM-JJ ». */
  public static function today(): string {
    return gmdate('Y-m-d');
  }

  /** État pour la liste : en_cours, programmee, terminee ou brouillon. */
  public static function etat(array $c, ?string $today = NULL): string {
    $today ??= self::today();
    if (empty($c['active']) || trim((string) $c['titre']) === '') {
      return 'brouillon';
    }
    if (!empty($c['au']) && $c['au'] < $today) {
      return 'terminee';
    }
    return (!empty($c['du']) && $c['du'] > $today) ? 'programmee' : 'en_cours';
  }

  /**
   * Ce que l'appli reçoit : les campagnes affichées, pas encore terminées, des
   * plus proches aux plus lointaines. Les dates (AAAA-MM-JJ, bornes comprises)
   * sont transmises et vérifiées par l'appli : la réponse est mise en cache,
   * elle ne change pas à minuit.
   *
   * @return array<int, array<string, mixed>>
   */
  public static function forApp(): array {
    $out = [];
    foreach (self::list() as $id => $c) {
      $etat = self::etat($c);
      if ($etat === 'en_cours' || $etat === 'programmee') {
        $out[] = self::pourAppli($id, $c);
      }
    }
    return array_slice($out, 0, self::MAX_APPLI);
  }

  /**
   * Une campagne telle que l'appli la lit.
   *
   * @return array<string, mixed>
   */
  private static function pourAppli(string $id, array $c): array {
    // Destination précise : la ville ou l'événement choisi, sinon l'écran général
    // correspondant (le terme ou l'événement a pu être supprimé, dépublié ou passé).
    $destination = isset(self::DESTINATIONS[$c['destination']]) ? $c['destination'] : 'decouvrir';
    $ville = NULL;
    $evenement = NULL;
    if ($destination === 'ville') {
      $term = $c['ville'] ? Term::load($c['ville']) : NULL;
      $ville = $term instanceof TermInterface && $term->bundle() === 'ville' ? $term->label() : NULL;
      $destination = $ville ? 'ville' : 'hotels';
    }
    elseif ($destination === 'evenement') {
      $node = $c['evenement'] ? Node::load($c['evenement']) : NULL;
      $evenement = $node instanceof NodeInterface && self::evenementOk($node) ? trim((string) $node->get('field_code')->value) : NULL;
      $destination = $evenement ? 'evenement' : 'evenements';
    }
    $couleurs = self::couleurs($c);
    // Format HomeCampaign v1 (atoo-contracts/openapi/cms.yaml) : champs
    // regroupés par sujet. Un champ nouveau entre dans son groupe ; renommer ou
    // retirer demande une v2 (campagnesVersion).
    return [
      'id' => $id,
      'kind' => $c['modele'],
      'period' => ['from' => $c['du'] ?: NULL, 'to' => $c['au'] ?: NULL],
      'texts' => [
        'mark' => trim((string) $c['marque']) ?: NULL,
        'badge' => trim((string) $c['etiquette']) ?: NULL,
        'title' => trim((string) $c['titre']),
        'subtitle' => trim((string) $c['texte']) ?: NULL,
      ],
      'target' => ['type' => $destination, 'city' => $ville, 'eventId' => $evenement],
      'colors' => [
        'top' => $couleurs['haut'],
        'bottom' => $couleurs['bas'],
        'text' => $couleurs['texte'],
        'badge' => $couleurs['pastille'],
        'badgeInk' => self::encreSur($couleurs['pastille']),
      ],
      'decorUrl' => self::decorPath($id, $c),
    ];
  }

  /**
   * La campagne montrée un jour donné, même règle que l'appli (pickCampaign) :
   * parmi celles dont les dates couvrent le jour, la plus précise gagne (début
   * le plus récent, puis fin la plus proche). Bonne année (31 déc. – 1er janv.)
   * passe ainsi devant un Noël qui court jusqu'au 5 janvier.
   *
   * @param array<int, array<string, mixed>> $campagnes
   *   Campagnes au format de l'appli.
   */
  public static function duJour(array $campagnes, string $jour): ?array {
    $choisie = NULL;
    foreach ($campagnes as $c) {
      $du = $c['period']['from'] ?? NULL;
      $au = $c['period']['to'] ?? NULL;
      if (($du !== NULL && $du > $jour) || ($au !== NULL && $au < $jour)) {
        continue;
      }
      if ($choisie === NULL || self::plusPrecise($c, $choisie)) {
        $choisie = $c;
      }
    }
    return $choisie;
  }

  /** Vrai si $a est plus précise que $b (début plus récent, puis fin plus proche). */
  private static function plusPrecise(array $a, array $b): bool {
    $duA = (string) ($a['period']['from'] ?? '');
    $duB = (string) ($b['period']['from'] ?? '');
    if ($duA !== $duB) {
      return $duA > $duB;
    }
    // Sans fin = la moins précise.
    $auA = $a['period']['to'] ?? '9999-12-31';
    $auB = $b['period']['to'] ?? '9999-12-31';
    return $auA < $auB;
  }

  /**
   * La campagne du jour à l'ancien format (clé « campagne ») pour les applis
   * d'avant la liste : ambiance au lieu des couleurs. À retirer quand plus
   * aucune de ces applis ne tourne.
   *
   * @param array<int, array<string, mixed>> $campagnes
   *   Les campagnes de forApp().
   */
  public static function ancienFormat(array $campagnes): ?array {
    $c = self::duJour($campagnes, self::today());
    if (!$c) {
      return NULL;
    }
    $ambiance = ['noel' => 'noel', 'bonne_annee' => 'reveillon'][$c['kind']] ?? 'akwaba';
    return [
      'ambiance' => $ambiance,
      'marque' => $c['texts']['mark'],
      'etiquette' => $c['texts']['badge'],
      'titre' => $c['texts']['title'],
      'texte' => $c['texts']['subtitle'],
      'destination' => $c['target']['type'],
      'ville' => $c['target']['city'],
      'evenement' => $c['target']['eventId'],
      'du' => $c['period']['from'],
      'au' => $c['period']['to'],
    ];
  }

  // ——— Couleurs ———

  public static function hexOk(string $value): bool {
    return (bool) preg_match('/^#[0-9A-Fa-f]{6}$/', $value);
  }

  /** Luminance relative (WCAG 2). */
  private static function luminance(string $hex): float {
    $c = array_map(function (int $i) use ($hex) {
      $v = hexdec(substr($hex, $i, 2)) / 255;
      return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }, [1, 3, 5]);
    return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
  }

  /** Rapport de contraste entre deux couleurs « #RRGGBB ». */
  public static function contraste(string $a, string $b): float {
    [$x, $y] = [self::luminance($a), self::luminance($b)];
    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
  }

  /** Couleur à mi-chemin du dégradé. */
  public static function milieu(string $a, string $b): string {
    $out = '#';
    foreach ([1, 3, 5] as $i) {
      $out .= sprintf('%02X', (int) round((hexdec(substr($a, $i, 2)) + hexdec(substr($b, $i, 2))) / 2));
    }
    return $out;
  }

  /** Encre de la pastille : marine ou blanc, le plus lisible (jamais de blanc sur orange). */
  public static function encreSur(string $fond): string {
    return self::contraste(self::ENCRE, $fond) >= self::contraste('#FFFFFF', $fond) ? self::ENCRE : '#FFFFFF';
  }

  /**
   * Vrai si le texte se lit sur le fond : 4,5 au milieu du dégradé (la ligne de
   * texte est petite), 3 aux deux bouts (le titre est grand).
   */
  public static function lisible(array $couleurs): bool {
    $milieu = self::milieu($couleurs['haut'], $couleurs['bas']);
    return self::contraste($couleurs['texte'], $milieu) >= 4.5
      && self::contraste($couleurs['texte'], $couleurs['haut']) >= 3
      && self::contraste($couleurs['texte'], $couleurs['bas']) >= 3;
  }

  // ——— Destinations ———

  /**
   * Villes proposées : [identifiant du terme => nom], par ordre alphabétique.
   *
   * @return array<int, string>
   */
  public static function villes(): array {
    $ids = \Drupal::entityQuery('taxonomy_term')
      ->accessCheck(TRUE)
      ->condition('vid', 'ville')
      ->condition('status', 1)
      ->sort('name')
      ->execute();
    $options = [];
    foreach (Term::loadMultiple($ids) as $id => $term) {
      $options[(int) $id] = $term->label();
    }
    return $options;
  }

  /**
   * Événements proposés : publiés, avec un code, pas encore terminés, du plus proche au plus lointain.
   *
   * @return array<int, string>
   */
  public static function evenements(): array {
    $ids = \Drupal::entityQuery('node')
      ->accessCheck(TRUE)
      ->condition('type', 'evenement')
      ->condition('status', 1)
      ->exists('field_code')
      ->sort('field_dates.value')
      ->execute();
    $options = [];
    foreach (Node::loadMultiple($ids) as $id => $node) {
      if (self::evenementOk($node)) {
        $debut = substr((string) $node->get('field_dates')->value, 0, 10);
        $options[(int) $id] = $node->label() . ($debut ? " ($debut)" : '');
      }
    }
    return $options;
  }

  /** Vrai si l'appli peut ouvrir cet événement : publié, avec un code, pas terminé. */
  public static function evenementOk(?NodeInterface $node): bool {
    if ($node === NULL || $node->bundle() !== 'evenement' || !$node->isPublished()) {
      return FALSE;
    }
    if (trim((string) $node->get('field_code')->value) === '') {
      return FALSE;
    }
    $dates = $node->get('field_dates');
    $fin = (string) ($dates->end_value ?: $dates->value);
    // Dates rangées en UTC (« AAAA-MM-JJTHH:MM:SS ») : comparables comme du texte.
    return $fin === '' || $fin >= gmdate('Y-m-d\TH:i:s');
  }

  // ——— Mise à jour depuis la campagne unique ———

  /**
   * Reprend l'ancienne campagne unique (si elle existe) et prépare un
   * brouillon par fête, à compléter (dates) puis afficher. Ne fait rien si
   * des campagnes existent déjà.
   */
  public static function installer(): string {
    if (\Drupal::state()->get(self::STATE)) {
      return 'Campagnes déjà présentes : rien à faire.';
    }
    $ancienne = \Drupal::state()->get(self::STATE_ANCIENNE);
    $reprise = NULL;
    if (is_array($ancienne) && trim((string) ($ancienne['titre'] ?? '')) !== '') {
      // L'ancienne ambiance « noel » prend le modèle Noël (rouge et or, le A en
      // sapin), « reveillon » celui de Bonne année ; les autres le modèle libre,
      // avec le grand chiffre qu'elles montraient.
      $ambiance = (string) ($ancienne['ambiance'] ?? '');
      $modele = ['noel' => 'noel', 'reveillon' => 'bonne_annee'][$ambiance] ?? 'libre';
      $marques = ['reveillon' => '31', 'akwaba' => 'akwaba'];
      self::save(NULL, [
        'nom' => self::MODELES[$modele][0],
        'modele' => $modele,
        'active' => !empty($ancienne['active']),
        'du' => $ancienne['du'] ?? NULL,
        'au' => $ancienne['au'] ?? NULL,
        // Vide : le grand chiffre venait de l'ancienne ambiance ; on reprend celui du modèle.
        'marque' => trim((string) ($ancienne['marque'] ?? '')) ?: ($marques[$ambiance] ?? self::MODELES[$modele][1]),
        // « Event » saisi à la main pour Noël devient « Les fêtes ».
        'etiquette' => ($modele === 'noel' && trim((string) ($ancienne['etiquette'] ?? '')) === 'Event') ? 'Les fêtes' : (string) ($ancienne['etiquette'] ?? ''),
        'titre' => (string) $ancienne['titre'],
        'texte' => (string) ($ancienne['texte'] ?? ''),
        'destination' => (string) ($ancienne['destination'] ?? 'decouvrir'),
        'ville' => $ancienne['ville'] ?? NULL,
        'evenement' => $ancienne['evenement'] ?? NULL,
      ]);
      $reprise = $modele;
    }
    $n = 0;
    foreach (self::MODELES as $key => [$nom, $marque, $etiquette, $titre, $texte]) {
      // Un brouillon par fête ; le carnaval a dix décors au choix, pas dix brouillons.
      if (self::famille($key) !== 'fetes' || $key === $reprise) {
        continue;
      }
      self::save(NULL, compact('nom', 'marque', 'etiquette', 'titre', 'texte') + ['modele' => $key, 'active' => FALSE]);
      $n++;
    }
    return ($ancienne ? 'Campagne actuelle reprise ; ' : '') . "$n brouillons préparés (une fête chacun, dates à saisir).";
  }

  /** Complète une campagne avec les valeurs par défaut. */
  private static function complete(array $c): array {
    $c = array_intersect_key($c, self::DEFAUTS) + self::DEFAUTS;
    if (!isset(self::MODELES[$c['modele']])) {
      $c['modele'] = 'libre';
    }
    if (!is_array($c['couleurs'])) {
      $c['couleurs'] = [];
    }
    return $c;
  }

}
