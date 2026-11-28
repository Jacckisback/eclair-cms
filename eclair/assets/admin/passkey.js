// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/* ⚡ Éclair — clés d'accès (WebAuthn) : ajout depuis « Mon profil », connexion depuis la page de connexion.
   Chargé par ces deux pages seulement, quand la fonction peut servir. Ce fichier ne décide de rien : il porte les octets
   entre le serveur, qui donne le défi puis vérifie tout, et l'authentificateur (base64url d'un côté, tampons de l'autre). */
(() => {
  // « Mon profil » : le formulaire d'ajout. Page de connexion : le bouton, dans le formulaire de connexion.
  const el = document.querySelector('[data-passkey]');
  const E = window.Eclair;
  if (!el || !E) return;
  const add = el.tagName === 'FORM';
  const form = add ? el : el.form;
  const button = add ? el.querySelector('[type=submit]') : el;
  const enc = (buf) => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const dec = (text) => Uint8Array.from(atob(text.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
  // Champs du formulaire (jeton anti-CSRF compris), envoyés comme un formulaire ; la réponse est en JSON.
  const post = (fields) => fetch(el.dataset.passkey, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: new URLSearchParams(fields) })
    .then((r) => r.json())
    .catch(() => ({ ok: false, error: E.t('Erreur réseau : vérifie ta connexion.') }));

  const run = async () => {
    if (!window.PublicKeyCredential) return el.dataset.unsupported;
    // Connexion : seuls le jeton du formulaire et la page demandée partent, jamais l'e-mail ni le mot de passe saisis à côté.
    const fields = add ? Object.fromEntries(new FormData(form)) : { _ft: form.elements._ft.value, next: form.elements.next.value };
    const first = await post(fields);
    if (!first.ok) return first.error;
    // Session déjà ouverte dans un autre onglet : le serveur renvoie tout de suite vers l'administration.
    if (!first.publicKey) { location.href = first.next; return ''; }
    // Ajout : le mot de passe de confirmation n'est envoyé qu'une fois, avec la première demande.
    delete fields.confirm_password;
    const publicKey = first.publicKey;
    publicKey.challenge = dec(publicKey.challenge);
    if (add) {
      publicKey.user.id = dec(publicKey.user.id);
      publicKey.excludeCredentials.forEach((c) => { c.id = dec(c.id); });
    }
    let credential;
    try {
      credential = await (add ? navigator.credentials.create({ publicKey }) : navigator.credentials.get({ publicKey }));
    } catch (e) {
      // InvalidStateError à l'ajout : l'appareil porte déjà une des clés du compte (excludeCredentials).
      return add && e.name === 'InvalidStateError' ? el.dataset.exists : el.dataset.failed;
    }
    const r = credential.response;
    const last = await post(Object.assign(fields, { client: enc(r.clientDataJSON) }, add ? { attestation: enc(r.attestationObject) }
      : { id: enc(credential.rawId), auth: enc(r.authenticatorData), sig: enc(r.signature), user: r.userHandle ? enc(r.userHandle) : '' }));
    if (!last.ok) return last.error;
    if (add) { location.hash = 'cles'; location.reload(); } else location.href = last.next;
    return '';
  };

  el.addEventListener(add ? 'submit' : 'click', (e) => {
    e.preventDefault();
    if (button.disabled) return;
    button.disabled = true;
    run().then((error) => {
      button.disabled = false;
      if (error) E.toast(error, 'bad');
    });
  });
})();
