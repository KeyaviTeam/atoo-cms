/**
 * @file
 * Aperçu « dans l'appli » du formulaire d'œuvre : recopie le nom, le peuple,
 * la région et la place dans la salle à chaque saisie.
 *
 * Seulement du texte (textContent) : rien de ce qui est tapé n'est interprété
 * comme du HTML.
 */
((Drupal, once) => {
  // Champ du formulaire → élément de l'aperçu.
  const FIELDS = {
    title: 'title[0][value]',
    people: 'field_peuple[0][target_id]',
    region: 'field_region[0][value]',
  };
  // L'autocomplétion écrit « Dan (3) » : on retire l'identifiant entre parenthèses.
  const clean = (value) => value.replace(/\s*\(\d+\)\s*$/, '');
  const kicker = (salle) => (salle === 'masque' ? 'SALLE 01 · LES MASQUES' : 'INTERMÈDE');

  Drupal.behaviors.atooApercu = {
    attach(context) {
      once('atoo-apercu', '.atoo-apercu', context).forEach((apercu) => {
        const form = apercu.closest('form');
        if (!form) return;
        const target = (key) => apercu.querySelector(`[data-atoo-apercu="${key}"]`);

        Object.entries(FIELDS).forEach(([key, name]) => {
          const input = form.querySelector(`[name="${name}"]`);
          const out = target(key);
          if (!input || !out) return;
          const sync = () => { out.textContent = clean(input.value); };
          input.addEventListener('input', sync);
          input.addEventListener('change', sync);
        });

        const salle = form.querySelector('[name="field_salle"]');
        const out = target('kicker');
        if (salle && out) {
          salle.addEventListener('change', () => { out.textContent = kicker(salle.value); });
        }
      });
    },
  };
})(Drupal, once);
