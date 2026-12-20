<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu;

/**
 * Banque de décors : les dessins ajoutés par l'équipe, à côté de ceux du module.
 *
 * Un décor = un nom, un SVG déjà nettoyé (AtooSvg) et ses quatre couleurs.
 * Chacun a sa propre ligne en base (key-value) : jusqu'à 60 Ko pièce, lus
 * seulement par le formulaire des campagnes.
 *
 * Une campagne garde sa propre copie du dessin choisi : retirer un décor de la
 * banque ne change jamais une campagne déjà enregistrée.
 */
final class AtooDecors {

  private const COLLECTION = 'atoo_contenu.decors';

  /** Au-delà, la banque ne se parcourt plus d'un coup d'œil. */
  public const MAX = 60;

  /** Longueur du nom montré sous la vignette. */
  public const MAX_NOM = 32;

  /**
   * Décors de l'équipe, par nom.
   *
   * @return array<string, array{nom: string, svg: string, couleurs: array<string, string>}>
   */
  public static function list(): array {
    $list = [];
    foreach (\Drupal::keyValue(self::COLLECTION)->getAll() as $id => $d) {
      // PHP change en entier une clé faite de chiffres seulement.
      if (self::idOk((string) $id) && is_array($d) && !empty($d['svg'])) {
        $list[(string) $id] = $d;
      }
    }
    uasort($list, fn ($a, $b) => strcasecmp($a['nom'], $b['nom']));
    return $list;
  }

  /** Un décor de l'équipe, ou NULL. */
  public static function get(?string $id): ?array {
    return $id !== NULL && self::idOk($id) ? (self::list()[$id] ?? NULL) : NULL;
  }

  /** Identifiant d'un dessin nettoyé : le même dessin garde la même place. */
  public static function id(string $svg): string {
    return substr(AtooCampagne::hash($svg), 0, 8);
  }

  /**
   * Range un décor et renvoie son identifiant (pas de doublon, voir id()).
   *
   * @param string $svg
   *   SVG sorti de AtooSvg::clean(), jamais un fichier brut.
   * @param array<string, string> $couleurs
   *   Les quatre couleurs de AtooCampagne::COULEURS.
   */
  public static function add(string $nom, string $svg, array $couleurs): string {
    $id = self::id($svg);
    $nom = mb_substr(trim($nom), 0, self::MAX_NOM) ?: 'Décor';
    \Drupal::keyValue(self::COLLECTION)->set($id, compact('nom', 'svg', 'couleurs'));
    return $id;
  }

  public static function delete(string $id): void {
    \Drupal::keyValue(self::COLLECTION)->delete($id);
  }

  public static function idOk(string $id): bool {
    return (bool) preg_match('/^[a-f0-9]{8}$/', $id);
  }

  /** Adresse utilisable dans une balise <img> : un SVG n'y exécute rien. */
  public static function dataUri(string $svg): string {
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
  }

  /**
   * Met dans la banque les décors déposés campagne par campagne avant elle.
   * Renvoie le nombre de décors repris.
   */
  public static function reprendre(): int {
    $n = 0;
    foreach (AtooCampagne::list() as $id => $c) {
      if ($c['decor'] && !$c['banque']) {
        $banque = self::add((string) $c['nom'], $c['decor'], AtooCampagne::couleurs($c));
        AtooCampagne::save((string) $id, ['banque' => $banque]);
        $n++;
      }
    }
    return $n;
  }

}
