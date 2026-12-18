/**
 * @file
 * Formulaire d'une campagne de l'accueil : aperçu de la carte recopié à
 * chaque saisie, compteurs de caractères, modèle qui remplit les couleurs.
 *
 * Seulement du texte (textContent) et des couleurs « #rrggbb » vérifiées :
 * rien de ce qui est tapé n'est interprété comme du HTML. Le décor choisi sur
 * le poste est montré dans une balise <img> (un SVG n'y exécute rien) ; le
 * serveur le nettoie de toute façon à l'enregistrement.
 */
((Drupal, drupalSettings, once) => {
  const HEX = /^#[0-9a-f]{6}$/i;

  // Contraste WCAG 2, comme AtooCampagne::lisible().
  const lum = (hex) => [1, 3, 5]
    .map((i) => parseInt(hex.slice(i, i + 2), 16) / 255)
    .map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4))
    .reduce((sum, v, i) => sum + v * [0.2126, 0.7152, 0.0722][i], 0);
  const contrast = (a, b) => { const [x, y] = [lum(a), lum(b)]; return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
  const mid = (a, b) => `#${[1, 3, 5].map((i) => Math.round((parseInt(a.slice(i, i + 2), 16) + parseInt(b.slice(i, i + 2), 16)) / 2).toString(16).padStart(2, '0')).join('')}`;

  Drupal.behaviors.atooCampagne = {
    attach(context) {
      once('atoo-campagne', '.atoo-campagne-form', context).forEach((form) => {
        const settings = drupalSettings.atooCampagne || {};
        const card = form.querySelector('[data-atoo-carte]');
        if (!card) return;
        const $ = (name) => form.querySelector(`[name="${name}"]`);
        const part = (key) => card.parentElement.querySelector(`[data-atoo-carte-${key}]`);
        let uploaded = null;

        const colors = () => Object.fromEntries(['haut', 'bas', 'texte', 'pastille'].map((k) => [k, ($(`couleur_${k}`) || {}).value || '#000000']));

        const render = () => {
          const c = colors();
          if (![c.haut, c.bas, c.texte, c.pastille].every((v) => HEX.test(v))) return;
          card.style.background = `linear-gradient(160deg, ${c.haut}, ${c.bas})`;
          card.style.color = c.texte;
          const mark = $('marque').value.trim();
          ['marque', 'contour'].forEach((key) => {
            const el = part(key);
            el.textContent = mark;
            el.classList.toggle('is-mot', mark.length > 2 && mark.length <= 4);
            el.classList.toggle('is-long', mark.length > 4);
          });
          part('contour').style.webkitTextStrokeColor = c.texte;
          const tag = part('pastille');
          tag.textContent = $('etiquette').value.trim();
          tag.hidden = !tag.textContent;
          tag.style.background = c.pastille;
          tag.style.color = contrast(settings.encre, c.pastille) >= contrast('#ffffff', c.pastille) ? settings.encre : '#ffffff';
          part('titre').textContent = $('titre').value.trim();
          const line = $('texte').value.trim();
          part('texte').textContent = line ? `${line} →` : '';
          part('texte').hidden = !line;
          const decor = part('decor');
          const modele = (settings.modeles || {})[$('modele').value] || {};
          const removeUploaded = $('decor_modele') && $('decor_modele').checked;
          const src = uploaded || (!removeUploaded && settings.decorDepose) || modele.decor || null;
          decor.hidden = !src;
          if (src) decor.src = src;
          const ok = contrast(c.texte, mid(c.haut, c.bas)) >= 4.5 && contrast(c.texte, c.haut) >= 3 && contrast(c.texte, c.bas) >= 3;
          part('lisible').hidden = ok;
        };

        // Compteurs « 14/20 » sous les champs bornés.
        form.querySelectorAll('[data-atoo-compteur]').forEach((input) => {
          const out = document.createElement('span');
          out.className = 'atoo-compteur';
          input.insertAdjacentElement('afterend', out);
          const sync = () => { out.textContent = `${input.value.length}/${input.dataset.atooCompteur}`; };
          input.addEventListener('input', sync);
          sync();
        });

        // Changer de modèle : ses couleurs ; ses textes là où rien n'est saisi.
        $('modele').addEventListener('change', () => {
          const m = (settings.modeles || {})[$('modele').value];
          if (!m) return;
          Object.entries(m.couleurs).forEach(([k, v]) => { const input = $(`couleur_${k}`); if (input) input.value = v.toLowerCase(); });
          ['marque', 'etiquette', 'titre', 'texte'].forEach((k) => { const input = $(k); if (input && !input.value.trim() && m[k]) { input.value = m[k]; input.dispatchEvent(new Event('input')); } });
          render();
        });

        const file = $('files[fichier]');
        if (file) {
          file.addEventListener('change', () => {
            const f = file.files && file.files[0];
            if (!f) { uploaded = null; render(); return; }
            const reader = new FileReader();
            reader.onload = () => { uploaded = String(reader.result); render(); };
            reader.readAsDataURL(f);
          });
        }

        form.addEventListener('input', render);
        form.addEventListener('change', render);
        render();
      });
    },
  };
})(Drupal, drupalSettings, once);
