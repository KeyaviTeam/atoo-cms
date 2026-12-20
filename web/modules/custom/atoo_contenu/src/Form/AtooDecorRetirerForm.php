<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu\Form;

use Drupal\atoo_contenu\AtooDecors;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Retirer de la banque un décor ajouté par l'équipe, après confirmation.
 */
final class AtooDecorRetirerForm extends ConfirmFormBase {

  private string $id = '';

  private string $nom = '';

  public function getFormId(): string {
    return 'atoo_decor_retirer_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, string $id = ''): array {
    $decor = AtooDecors::get($id);
    if ($decor === NULL) {
      throw new NotFoundHttpException();
    }
    $this->id = $id;
    $this->nom = $decor['nom'];
    return parent::buildForm($form, $form_state);
  }

  public function getQuestion(): TranslatableMarkup {
    return $this->t('Retirer « @nom » de la banque ?', ['@nom' => $this->nom]);
  }

  public function getDescription(): TranslatableMarkup {
    return $this->t('Les campagnes qui l’utilisent gardent leur dessin. Pour le remettre dans la banque, il faudra redéposer le fichier.');
  }

  public function getConfirmText(): TranslatableMarkup {
    return $this->t('Retirer');
  }

  public function getCancelUrl(): Url {
    return Url::fromRoute('atoo_contenu.campagnes');
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    AtooDecors::delete($this->id);
    $this->messenger()->addStatus($this->t('Décor retiré de la banque.'));
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
