'use strict';
/* ============================================================
   CONTACT — formulaire envoyé à l'équipe du club (api/contact.php)
   Le serveur valide et limite les envois ; la page ne fait que guider la saisie et afficher sa réponse.
============================================================ */

/* #/contact : ouvert à tous. Un membre inscrit trouve son pseudo et son adresse déjà remplis. */
defineRoute('contact', () => {
  showView('contact');
  if (isRegistered()) {
    if (!$('contactName').value) $('contactName').value = currentUser.pseudo || '';
    if (!$('contactEmail').value) $('contactEmail').value = currentUser.email || '';
  }
});

const CONTACT_MAX = 5000;

function updateContactCount() {
  $('contactCount').textContent = $('contactMessage').value.length + ' / ' + CONTACT_MAX;
}
$('contactMessage').addEventListener('input', updateContactCount);

/* Champs marqués invalides par la saisie : repérés par aria-invalid, levé dès qu'on les corrige. */
$('contactForm').addEventListener('input', e => { e.target.removeAttribute('aria-invalid'); });

$('contactForm').addEventListener('submit', async e => {
  e.preventDefault();
  const form = $('contactForm');
  const button = $('contactSend');
  $('contactError').textContent = '';
  $('contactDone').textContent = '';

  /* Premier contrôle dans le navigateur, pour guider la saisie ; le serveur refait le sien. */
  const invalid = [...form.elements].filter(el => el.name && el.name !== 'website' && !el.checkValidity());
  invalid.forEach(el => el.setAttribute('aria-invalid', 'true'));
  if (invalid.length) {
    $('contactError').textContent = invalid[0].id === 'contactEmail'
      ? tx('Adresse e-mail invalide.')
      : tx('Remplis chaque champ : nom (2 caractères au moins), e-mail, sujet et message (10 caractères au moins).');
    invalid[0].focus();
    return;
  }

  button.disabled = true;
  button.textContent = tx('Envoi…');
  try {
    const res = await api('contact', 'send', {
      name: $('contactName').value,
      email: $('contactEmail').value,
      topic: $('contactTopic').value,
      message: $('contactMessage').value,
      website: $('contactWebsite').value
    });
    if (res.sent) {
      $('contactTopic').value = '';
      $('contactMessage').value = '';
      updateContactCount();
      $('contactDone').textContent = tx('Merci, ton message est parti. On te répond à l’adresse indiquée.');
    } else {
      $('contactError').textContent = tx('Le message n’a pas pu partir. Écris-nous directement à contact@le-cercle.space.');
    }
  } catch (err) {
    $('contactError').textContent = err.message;
  } finally {
    button.disabled = false;
    button.textContent = tx('Envoyer');
  }
});
