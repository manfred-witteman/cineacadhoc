(() => {
  const form = document.getElementById('application');
  const status = document.getElementById('status');
  const apiUrl = location.hostname === 'events.cineac.amsterdam' ? '/api/applications' : 'https://events.cineac.amsterdam/api/applications';
  const values = name => [...form.querySelectorAll(`[name="${name}"]:checked`)].map(input => input.value);
  form.addEventListener('submit', async event => {
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    const data = new FormData(form);
    const one = name => String(data.get(name) || '').trim();
    const answers = {
      activityTitle: one('activityTitle'), description: one('description'),
      audience: values('audience'), audienceOther: one('audienceOther'), when: one('when'), schedule: one('schedule'),
      attendance: one('attendance'), cooperation: one('cooperation'), access: one('access'), ticket: one('ticket'),
      price: one('price'), needs: values('needs'), needsOther: one('needsOther'), foodDrink: one('foodDrink'), extra: one('extra')
    };
    button.disabled = true;
    status.hidden = false; status.dataset.error = 'false'; status.textContent = 'Je aanvraag wordt verstuurd…';
    try {
      const response = await fetch(apiUrl, {
        method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ contactName: one('contactName'), email: one('email'), phone: one('phone'), organization: one('organization'), answers, acknowledgement: data.has('acknowledgement'), website: one('website') })
      });
      const result = await response.json();
      if (!response.ok || result.received !== true) throw new Error(result.error || 'Versturen lukte niet.');
      form.hidden = true;
      status.textContent = `Dank je voor je idee. Je aanvraag is ontvangen${result.reference ? ` onder referentie ${result.reference}` : ''}. `
        + (result.receiptSent ? 'Je krijgt een ontvangstbevestiging per e-mail.' : 'De ontvangstbevestiging per e-mail kon niet worden verstuurd.')
        + (result.partnerNotifications === 0 ? ' Het team is nog niet ingesteld om e-mailmeldingen te ontvangen.' : '')
        + (result.mailErrors > 0 ? ' Een of meer e-mailmeldingen zijn niet bezorgd; de aanvraag staat wel in het dashboard.' : '');
    } catch (error) {
      status.dataset.error = 'true'; status.textContent = error.message || 'Versturen lukte niet. Probeer het later opnieuw.'; button.disabled = false;
    }
  });
})();
