<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu;

/**
 * Nettoyage des décors de campagne (fichiers SVG déposés dans le CMS).
 *
 * Un SVG est un document XML qui peut porter du script, des liens, des
 * entités ou des images extérieures. Le décor est servi par le CMS et dessiné
 * par l'appli : on ne garde qu'une liste fermée d'éléments de dessin et
 * d'attributs, et on refuse le fichier au moindre doute plutôt que de le
 * réparer.
 *
 * Gardé : formes, groupes, dégradés, masques, découpes, dans le repère de la
 * carte (viewBox « 0 0 358 168 »). Refusé : script, texte, image, lien (href),
 * style, attributs « on… », DOCTYPE et entités, url() vers autre chose qu'un
 * identifiant du même fichier.
 */
final class AtooSvg {

  /** Taille maximale du fichier déposé, en octets. */
  public const MAX_BYTES = 60 * 1024;

  /** Repère de la carte de campagne dans l'appli. */
  public const VIEWBOX = '0 0 358 168';

  private const ELEMENTS = [
    'svg', 'g', 'defs', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon',
    'linearGradient', 'radialGradient', 'stop', 'mask', 'clipPath',
  ];

  private const ATTRIBUTES = [
    'id', 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'fx', 'fy',
    'width', 'height', 'points', 'transform', 'viewBox', 'preserveAspectRatio',
    'fill', 'fill-opacity', 'fill-rule', 'opacity', 'stroke', 'stroke-width', 'stroke-linecap',
    'stroke-linejoin', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity', 'stroke-miterlimit',
    'offset', 'stop-color', 'stop-opacity', 'gradientUnits', 'gradientTransform', 'spreadMethod',
    'mask', 'maskUnits', 'maskContentUnits', 'clip-path', 'clip-rule', 'clipPathUnits',
  ];

  /**
   * Le décor nettoyé, ou un message d'erreur pour l'éditeur.
   *
   * @return array{svg: ?string, error: ?string}
   */
  public static function clean(string $raw): array {
    if ($raw === '' || strlen($raw) > self::MAX_BYTES) {
      return self::error('Fichier vide ou trop lourd (60 Ko au plus).');
    }
    // UTF-8 seulement (sans octet nul) : en UTF-16, la recherche ci-dessous ne
    // verrait pas un DOCTYPE que libxml lirait quand même.
    if (str_contains($raw, "\0") || !mb_check_encoding($raw, 'UTF-8')) {
      return self::error('Le fichier doit être en UTF-8 : exportez-le en « SVG simple ».');
    }
    // Pas de DOCTYPE ni d'entité : c'est par là que passent les attaques XML.
    if (preg_match('/<!DOCTYPE|<!ENTITY/i', $raw)) {
      return self::error('Le fichier contient un DOCTYPE ou des entités : exportez-le en « SVG simple ».');
    }
    $doc = new \DOMDocument();
    $previous = libxml_use_internal_errors(TRUE);
    // LIBXML_NONET : aucun accès au réseau pendant la lecture.
    $ok = $doc->loadXML($raw, LIBXML_NONET | LIBXML_NOBLANKS);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $root = $ok ? $doc->documentElement : NULL;
    if (!$root || $root->localName !== 'svg') {
      return self::error("Ce fichier n'est pas un SVG lisible.");
    }
    $viewBox = preg_replace('/[\s,]+/', ' ', trim((string) $root->getAttribute('viewBox')));
    if ($viewBox !== self::VIEWBOX) {
      return self::error('Le dessin doit faire 358 × 168 (viewBox « 0 0 358 168 »), le format de la carte.');
    }
    $problem = self::check($root);
    if ($problem !== NULL) {
      return self::error($problem);
    }
    // Réécrit proprement, avec seulement l'espace de noms SVG.
    $out = new \DOMDocument();
    $out->appendChild(self::copy($root, $out));
    $svg = $out->saveXML($out->documentElement);
    return $svg === FALSE ? self::error("Ce fichier n'est pas un SVG lisible.") : ['svg' => $svg, 'error' => NULL];
  }

  /** Premier problème trouvé dans l'élément et ses enfants, ou NULL. */
  private static function check(\DOMElement $el): ?string {
    if (!in_array($el->localName, self::ELEMENTS, TRUE)) {
      return "Élément refusé : <{$el->localName}> (texte, image, lien, style et script ne sont pas acceptés).";
    }
    foreach ($el->attributes as $attr) {
      $name = $attr->nodeName;
      // L'espace de noms du SVG lui-même est accepté ; il sera réécrit.
      if ($name === 'xmlns' || $name === 'version') {
        continue;
      }
      if (!in_array($name, self::ATTRIBUTES, TRUE)) {
        return "Attribut refusé : « $name ».";
      }
      if (!self::valueOk($attr->nodeValue ?? '')) {
        return "Valeur refusée pour « $name ».";
      }
    }
    foreach ($el->childNodes as $child) {
      if ($child instanceof \DOMElement) {
        $problem = self::check($child);
        if ($problem !== NULL) {
          return $problem;
        }
      }
      // Commentaires et espaces ignorés ; texte, CDATA et instructions refusés.
      elseif (!$child instanceof \DOMComment && !($child instanceof \DOMText && trim($child->nodeValue ?? '') === '')) {
        return 'Le dessin contient du texte ou des instructions : seuls les tracés sont acceptés.';
      }
    }
    return NULL;
  }

  /** Une valeur sans balise, sans protocole, et dont les url() visent un identifiant du fichier. */
  private static function valueOk(string $value): bool {
    if (strlen($value) > 20000 || preg_match('/[<>"\\\\]|&|javascript|data:|expression/i', $value)) {
      return FALSE;
    }
    // Chaque « url( » doit être fermée et viser un identifiant du fichier :
    // une url( laissée ouverte vaut jusqu'à la fin de la valeur en CSS.
    $sansUrl = preg_replace('/url\(\s*#[A-Za-z][\w.-]*\s*\)/i', '', $value);
    return stripos($sansUrl, 'url(') === FALSE;
  }

  /** Copie l'élément (et ses enfants éléments) dans l'espace de noms SVG. */
  private static function copy(\DOMElement $el, \DOMDocument $out): \DOMElement {
    $copy = $out->createElementNS('http://www.w3.org/2000/svg', $el->localName);
    foreach ($el->attributes as $attr) {
      if ($attr->nodeName !== 'xmlns' && $attr->nodeName !== 'version') {
        $copy->setAttribute($attr->nodeName, (string) $attr->nodeValue);
      }
    }
    foreach ($el->childNodes as $child) {
      if ($child instanceof \DOMElement) {
        $copy->appendChild(self::copy($child, $out));
      }
    }
    return $copy;
  }

  /** @return array{svg: null, error: string} */
  private static function error(string $message): array {
    return ['svg' => NULL, 'error' => $message];
  }

}
