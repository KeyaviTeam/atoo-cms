<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu\Form;

use Drupal\atoo_contenu\AtooCampagne;
use Drupal\atoo_contenu\AtooSvg;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\node\Entity\Node;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Une campagne de l'accueil : dates, modèle, textes, destination, décor,
 * couleurs, avec l'aperçu de la carte telle que l'appli la montre.
 *
 * Tout est revérifié ici, côté serveur (une requête peut être forgée) :
 * longueurs, listes fermées, dates, couleurs « #RRGGBB » lisibles entre
 * elles, décor SVG nettoyé par AtooSvg.
 */
final class AtooCampagneForm extends FormBase {

  public function getFormId(): string {
    return 'atoo_campagne_form';
  }

  /** La campagne ouverte, ou NULL pour une nouvelle. */
  private function campagne(string $id): ?array {
    if ($id === 'nouvelle') {
      return NULL;
    }
    $c = AtooCampagne::idOk($id) ? AtooCampagne::get($id) : NULL;
    if ($c === NULL) {
      throw new NotFoundHttpException();
    }
    return $c;
  }

  public function buildForm(array $form, FormStateInterface $form_state, string $id = 'nouvelle'): array {
    $c = $this->campagne($id);
    $form_state->set('id', $c ? $id : NULL);
    $modele = $c['modele'] ?? 'noel';
    $couleurs = $c ? AtooCampagne::couleurs($c) : AtooCampagne::couleurs(['modele' => $modele, 'couleurs' => []]);
    $m = AtooCampagne::MODELES[$modele];
    // Nouvelle campagne : les textes du modèle, à retoucher.
    $val = fn (string $key, int $i) => $c ? (string) $c[$key] : $m[$i];

    $form['#title'] = $c ? ($c['nom'] ?: $this->t('Campagne')) : $this->t('Nouvelle campagne');
    $form['#attributes']['class'][] = 'atoo-campagne-form';
    $form['#attached']['library'][] = 'atoo_contenu/campagnes';
    $form['#attached']['drupalSettings']['atooCampagne'] = [
      'modeles' => $this->modelesPourApercu(),
      // Décor déposé de cette campagne (adresse servie par le CMS), ou NULL.
      'decorDepose' => $c && $c['decor'] && $id !== 'nouvelle' ? Url::fromUserInput(AtooCampagne::decorPath($id, $c))->toString() : NULL,
      'encre' => AtooCampagne::ENCRE,
    ];

    $form['colonnes'] = ['#type' => 'container', '#attributes' => ['class' => ['atoo-campagne']]];
    $champs = &$form['colonnes']['champs'];
    $champs = ['#type' => 'container', '#attributes' => ['class' => ['atoo-campagne__champs']]];

    $champs['general'] = $this->section($this->t('Campagne'));
    $champs['general']['nom'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nom dans la liste'),
      '#description' => $this->t('Pour l’équipe, pas affiché dans l’appli.'),
      '#maxlength' => AtooCampagne::MAX['nom'],
      '#default_value' => $c ? $c['nom'] : $m[0],
      '#required' => TRUE,
    ];
    $champs['general']['active'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Afficher dans l’appli pendant ses dates'),
      '#description' => $this->t('Décoché : brouillon, rien n’est envoyé à l’appli.'),
      '#default_value' => !empty($c['active']),
    ];
    $champs['general']['dates'] = ['#type' => 'container', '#attributes' => ['class' => ['atoo-campagne__ligne']]];
    $champs['general']['dates']['du'] = [
      '#type' => 'date',
      '#title' => $this->t('Du'),
      '#description' => $this->t('Vide : dès maintenant.'),
      '#default_value' => $c['du'] ?? '',
    ];
    $champs['general']['dates']['au'] = [
      '#type' => 'date',
      '#title' => $this->t('Au'),
      '#description' => $this->t('Jour compris. Vide : sans fin.'),
      '#default_value' => $c['au'] ?? '',
    ];
    $champs['general']['modele'] = [
      '#type' => 'select',
      '#title' => $this->t('Modèle'),
      '#description' => $this->t('Couleurs et décor de la fête. Changer de modèle remplace les couleurs ; les textes vides prennent ceux du modèle.'),
      '#options' => array_map(fn ($m) => $m[0], AtooCampagne::MODELES),
      '#default_value' => $modele,
    ];

    $champs['textes'] = $this->section($this->t('Textes de la carte'), $this->t('Affichés tels quels, sans mise en forme.'));
    $champs['textes']['ligne'] = ['#type' => 'container', '#attributes' => ['class' => ['atoo-campagne__ligne']]];
    $champs['textes']['ligne']['marque'] = $this->texte($this->t('Grand chiffre ou mot'), 'marque', $val('marque', 1), $this->t('Facultatif.'), 10);
    $champs['textes']['ligne']['etiquette'] = $this->texte($this->t('Pastille'), 'etiquette', $val('etiquette', 2), $this->t('Facultatif.'));
    $champs['textes']['titre'] = $this->texte($this->t('Titre'), 'titre', $val('titre', 3), $this->t('Obligatoire pour afficher la campagne.'));
    $champs['textes']['texte'] = $this->texte($this->t('Ligne'), 'texte', $val('texte', 4), $this->t('Facultatif. La flèche s’ajoute seule.'));

    $champs['destination'] = $this->section($this->t('Écran ouvert d’un toucher'));
    $champs['destination']['destination'] = [
      '#type' => 'select',
      '#title' => $this->t('Destination'),
      '#options' => AtooCampagne::DESTINATIONS,
      '#default_value' => $c['destination'] ?? 'hotels',
    ];
    // Listes plutôt que saisie : rien à taper, et seules des cibles valables.
    $villes = AtooCampagne::villes();
    $champs['destination']['ville'] = [
      '#type' => 'select',
      '#title' => $this->t('Ville'),
      '#description' => $this->t('La recherche de l’appli s’ouvre sur ses hôtels et résidences.'),
      '#options' => $villes,
      '#empty_option' => $this->t('Choisir une ville'),
      '#default_value' => !empty($c['ville']) && isset($villes[$c['ville']]) ? $c['ville'] : '',
      '#states' => ['visible' => [':input[name="destination"]' => ['value' => 'ville']]],
    ];
    $evenements = AtooCampagne::evenements();
    $champs['destination']['evenement'] = [
      '#type' => 'select',
      '#title' => $this->t('Événement'),
      '#description' => $this->t('Publiés et pas encore terminés ; une fois passé, la carte ouvre la liste des événements.'),
      '#options' => $evenements,
      '#empty_option' => $this->t('Choisir un événement'),
      '#default_value' => !empty($c['evenement']) && isset($evenements[$c['evenement']]) ? $c['evenement'] : '',
      '#states' => ['visible' => [':input[name="destination"]' => ['value' => 'evenement']]],
    ];

    $champs['decor'] = $this->section($this->t('Décor et couleurs'), $this->t('Le décor est téléchargé par l’appli au début de la campagne, puis gardé ; il n’alourdit pas l’appli.'));
    $champs['decor']['fichier'] = [
      '#type' => 'file',
      '#title' => $this->t('Décor (SVG)'),
      '#description' => $this->t('Facultatif : sans fichier, le décor du modèle. Dessin de 358 × 168, 60 Ko au plus, tracés seulement (pas de texte, d’image ni de style).'),
      '#attributes' => ['accept' => '.svg,image/svg+xml'],
    ];
    if ($c && $c['decor']) {
      $champs['decor']['decor_modele'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Retirer le décor déposé et reprendre celui du modèle'),
      ];
    }
    $champs['decor']['couleurs'] = ['#type' => 'container', '#attributes' => ['class' => ['atoo-campagne__couleurs']]];
    foreach (AtooCampagne::COULEURS as $key => $label) {
      $champs['decor']['couleurs']["couleur_$key"] = [
        '#type' => 'color',
        '#title' => $this->t($label),
        '#default_value' => strtolower($couleurs[$key]),
      ];
    }

    // Aperçu : la carte de l'accueil, recopiée à chaque saisie (campagne.js).
    $decor = $c ? ($c['decor'] ? $form['#attached']['drupalSettings']['atooCampagne']['decorDepose'] : $this->decorModeleUrl($modele)) : $this->decorModeleUrl($modele);
    $form['colonnes']['apercu'] = [
      '#type' => 'inline_template',
      '#template' => '<aside class="atoo-campagne__apercu" aria-label="{{ label }}">
        <p class="atoo-campagne__apercu-titre">{{ label }}</p>
        <div class="atoo-campagne__tel">
          <div class="atoo-campagne__recherche">{{ recherche }}</div>
          <div class="atoo-carte" data-atoo-carte style="background: linear-gradient(160deg, {{ haut }}, {{ bas }}); color: {{ texte }};">
            <span class="atoo-carte__marque" data-atoo-carte-marque aria-hidden="true">{{ marque }}</span>
            <span class="atoo-carte__marque atoo-carte__marque--contour" data-atoo-carte-contour aria-hidden="true" style="-webkit-text-stroke-color: {{ texte }};">{{ marque }}</span>
            <img class="atoo-carte__decor" data-atoo-carte-decor alt="" {% if decor %}src="{{ decor }}"{% else %}hidden{% endif %}>
            <span class="atoo-carte__pastille" data-atoo-carte-pastille style="background: {{ pastille }}; color: {{ encre }};"{% if not etiquette %} hidden{% endif %}>{{ etiquette }}</span>
            <span class="atoo-carte__textes"><strong data-atoo-carte-titre>{{ titre }}</strong><span data-atoo-carte-texte{% if not texte_ligne %} hidden{% endif %}>{{ texte_ligne }} →</span></span>
          </div>
          <p class="atoo-campagne__lisible" data-atoo-carte-lisible hidden>{{ illisible }}</p>
        </div>
      </aside>',
      '#context' => [
        'label' => $this->t('Aperçu dans l’appli'),
        'recherche' => $this->t('Où allez-vous ?'),
        'illisible' => $this->t('Texte peu lisible sur ce fond : foncez ou éclaircissez le fond, ou changez la couleur du texte.'),
        'haut' => $couleurs['haut'],
        'bas' => $couleurs['bas'],
        'texte' => $couleurs['texte'],
        'pastille' => $couleurs['pastille'],
        'encre' => AtooCampagne::encreSur($couleurs['pastille']),
        'marque' => $val('marque', 1),
        'etiquette' => $val('etiquette', 2),
        'titre' => $val('titre', 3),
        'texte_ligne' => $val('texte', 4),
        'decor' => $decor,
      ],
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Enregistrer'),
      '#button_type' => 'primary',
    ];
    $form['actions']['annuler'] = [
      '#type' => 'link',
      '#title' => $this->t('Retour à la liste'),
      '#url' => Url::fromRoute('atoo_contenu.campagnes'),
      '#attributes' => ['class' => ['button']],
    ];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $v = $form_state->getValues();
    foreach (AtooCampagne::MAX as $key => $max) {
      if (mb_strlen(trim((string) ($v[$key] ?? ''))) > $max) {
        $form_state->setErrorByName($key, $this->t('@max caractères au plus.', ['@max' => $max]));
      }
    }
    if (!isset(AtooCampagne::MODELES[$v['modele'] ?? ''])) {
      $form_state->setErrorByName('modele', $this->t('Modèle inconnu.'));
    }
    if (!isset(AtooCampagne::DESTINATIONS[$v['destination'] ?? ''])) {
      $form_state->setErrorByName('destination', $this->t('Écran inconnu.'));
    }
    foreach (['du', 'au'] as $key) {
      if (!empty($v[$key]) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v[$key])) {
        $form_state->setErrorByName($key, $this->t('Date invalide.'));
      }
    }
    if (!empty($v['du']) && !empty($v['au']) && $v['du'] > $v['au']) {
      $form_state->setErrorByName('au', $this->t('La fin ne peut pas précéder le début.'));
    }
    if (($v['destination'] ?? '') === 'ville' && !isset(AtooCampagne::villes()[$v['ville'] ?? ''])) {
      $form_state->setErrorByName('ville', $this->t('Choisissez la ville à ouvrir.'));
    }
    if (($v['destination'] ?? '') === 'evenement' && !AtooCampagne::evenementOk(!empty($v['evenement']) ? Node::load($v['evenement']) : NULL)) {
      $form_state->setErrorByName('evenement', $this->t('Choisissez un événement publié et pas encore terminé.'));
    }
    if (!empty($v['active']) && trim((string) ($v['titre'] ?? '')) === '') {
      $form_state->setErrorByName('titre', $this->t('Un titre est nécessaire pour afficher la campagne.'));
    }

    $couleurs = [];
    foreach (array_keys(AtooCampagne::COULEURS) as $key) {
      $value = (string) ($v["couleur_$key"] ?? '');
      if (!AtooCampagne::hexOk($value)) {
        $form_state->setErrorByName("couleur_$key", $this->t('Couleur invalide.'));
        return;
      }
      $couleurs[$key] = strtoupper($value);
    }
    if (!AtooCampagne::lisible($couleurs)) {
      $form_state->setErrorByName('couleur_texte', $this->t('Texte peu lisible sur ce fond : foncez ou éclaircissez le fond, ou changez la couleur du texte.'));
    }
    $form_state->set('couleurs', $couleurs);

    // Décor déposé : lu ici, nettoyé, refusé au moindre doute.
    $files = $this->getRequest()->files->get('files', []);
    $upload = $files['fichier'] ?? NULL;
    if ($upload instanceof UploadedFile) {
      if (!$upload->isValid()) {
        $form_state->setErrorByName('fichier', $this->t('Le fichier n’a pas pu être reçu.'));
        return;
      }
      if (strtolower($upload->getClientOriginalExtension()) !== 'svg' || $upload->getSize() > AtooSvg::MAX_BYTES) {
        $form_state->setErrorByName('fichier', $this->t('Un fichier .svg de 60 Ko au plus.'));
        return;
      }
      $clean = AtooSvg::clean((string) file_get_contents($upload->getRealPath()));
      if ($clean['error'] !== NULL) {
        $form_state->setErrorByName('fichier', $this->t('Décor refusé : @raison', ['@raison' => $clean['error']]));
        return;
      }
      $form_state->set('decor', $clean['svg']);
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $v = $form_state->getValues();
    $id = $form_state->get('id');
    $values = [
      'nom' => trim((string) $v['nom']),
      'modele' => (string) $v['modele'],
      'active' => !empty($v['active']),
      'du' => ($v['du'] ?? '') ?: NULL,
      'au' => ($v['au'] ?? '') ?: NULL,
      'marque' => trim((string) ($v['marque'] ?? '')),
      'etiquette' => trim((string) ($v['etiquette'] ?? '')),
      'titre' => trim((string) ($v['titre'] ?? '')),
      'texte' => trim((string) ($v['texte'] ?? '')),
      'destination' => (string) $v['destination'],
      'ville' => ($v['destination'] === 'ville' && !empty($v['ville'])) ? (int) $v['ville'] : NULL,
      'evenement' => ($v['destination'] === 'evenement' && !empty($v['evenement'])) ? (int) $v['evenement'] : NULL,
      'couleurs' => $form_state->get('couleurs'),
    ];
    if ($form_state->get('decor')) {
      $values['decor'] = $form_state->get('decor');
    }
    elseif (!empty($v['decor_modele'])) {
      $values['decor'] = NULL;
    }
    AtooCampagne::save($id, $values);
    $this->messenger()->addStatus($this->t('Campagne enregistrée. L’appli la prend à sa prochaine ouverture.'));
    $form_state->setRedirect('atoo_contenu.campagnes');
  }

  /** Bloc de formulaire au style du back-office. */
  private function section($title, $description = NULL): array {
    return [
      '#type' => 'fieldset',
      '#title' => $title,
      '#description' => $description,
      '#attributes' => ['class' => ['atoo-form-section']],
    ];
  }

  /** Champ texte borné, avec compteur (campagne.js). */
  private function texte($title, string $key, string $value, $description, ?int $size = NULL): array {
    return [
      '#type' => 'textfield',
      '#title' => $title,
      '#description' => $description,
      '#maxlength' => AtooCampagne::MAX[$key],
      '#default_value' => $value,
      '#attributes' => ['data-atoo-compteur' => (string) AtooCampagne::MAX[$key]],
    ] + ($size ? ['#size' => $size] : []);
  }

  /** Adresse publique du décor d'un modèle (fichier du module), ou NULL. */
  private function decorModeleUrl(string $modele): ?string {
    if (!AtooCampagne::decorModele($modele)) {
      return NULL;
    }
    $path = \Drupal::service('extension.list.module')->getPath('atoo_contenu') . "/decors/$modele.svg";
    return \Drupal::service('file_url_generator')->generateString($path);
  }

  /**
   * Modèles pour l'aperçu : textes, couleurs, encre de la pastille, décor.
   *
   * @return array<string, array<string, mixed>>
   */
  private function modelesPourApercu(): array {
    $out = [];
    foreach (AtooCampagne::MODELES as $key => [, $marque, $etiquette, $titre, $texte, $couleurs]) {
      $c = array_combine(array_keys(AtooCampagne::COULEURS), $couleurs);
      $out[$key] = compact('marque', 'etiquette', 'titre', 'texte') + ['couleurs' => $c, 'decor' => $this->decorModeleUrl($key)];
    }
    return $out;
  }

}
