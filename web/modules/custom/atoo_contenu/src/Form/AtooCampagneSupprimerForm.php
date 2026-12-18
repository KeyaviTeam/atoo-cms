<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu\Form;

use Drupal\atoo_contenu\AtooCampagne;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Supprimer une campagne de l'accueil, après confirmation.
 */
final class AtooCampagneSupprimerForm extends ConfirmFormBase {

  private ?string $id = NULL;

  private array $campagne = [];

  public function getFormId(): string {
    return 'atoo_campagne_supprimer_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, string $id = ''): array {
    $c = AtooCampagne::idOk($id) ? AtooCampagne::get($id) : NULL;
    if ($c === NULL) {
      throw new NotFoundHttpException();
    }
    $this->id = $id;
    $this->campagne = $c;
    return parent::buildForm($form, $form_state);
  }

  public function getQuestion(): TranslatableMarkup {
    return $this->t('Supprimer la campagne « @nom » ?', ['@nom' => $this->campagne['nom'] ?: $this->campagne['titre']]);
  }

  public function getDescription(): TranslatableMarkup {
    return $this->t('Elle disparaît de l’appli à sa prochaine ouverture. Cette suppression est définitive.');
  }

  public function getConfirmText(): TranslatableMarkup {
    return $this->t('Supprimer');
  }

  public function getCancelUrl(): Url {
    return Url::fromRoute('atoo_contenu.campagnes');
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    AtooCampagne::delete((string) $this->id);
    $this->messenger()->addStatus($this->t('Campagne supprimée.'));
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
