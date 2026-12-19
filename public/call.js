const form = document.querySelector('#call-form');

if (form) {
  const search = document.querySelector('#person-search');
  const filterLabel = document.querySelector('#exceptions-filter');
  const onlyExceptions = document.querySelector('#only-exceptions');
  const emptyRoster = document.querySelector('#empty-roster');
  const count = document.querySelector('#call-count');
  const save = document.querySelector('#save-call');
  const dialog = document.querySelector('#confirm-call');
  const summary = document.querySelector('#confirm-summary');
  const rows = [...form.querySelectorAll('.roster li')].map(element => ({
    element,
    control: element.querySelector('select'),
    planned: element.dataset.planned === 'true',
    text: normalize(element.querySelector('.person').textContent),
  }));
  let confirmed = false;

  function normalize(text) {
    return text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
  }

  function totals() {
    const exceptions = rows.filter(({control}) => control?.value).length;
    const scheduled = rows.filter(({planned}) => planned).length;
    return { exceptions, scheduled, present: rows.length - exceptions - scheduled };
  }

  function refresh() {
    const query = normalize(search.value.trim());
    let visible = 0;
    for (const {element, control, planned, text} of rows) {
      const marked = planned || Boolean(control?.value);
      element.classList.toggle('has-exception', marked && !planned);
      element.hidden = !text.includes(query) || (onlyExceptions.checked && !marked);
      if (!element.hidden) visible++;
    }
    emptyRoster.hidden = visible > 0;
    const { exceptions, scheduled, present } = totals();
    count.querySelector('strong').textContent = `${present} ${present === 1 ? 'presença' : 'presenças'}`;
    count.querySelector('small').textContent = `${exceptions} ${exceptions === 1 ? 'ocorrência' : 'ocorrências'} · ${scheduled} do RH`;
  }

  filterLabel.hidden = false;
  search.addEventListener('input', refresh);
  form.addEventListener('change', refresh);
  document.querySelector('#review-call').addEventListener('click', () => dialog.close());
  document.querySelector('#confirm-save').addEventListener('click', () => {
    dialog.close();
    confirmed = true;
    form.requestSubmit(save);
  });

  form.addEventListener('submit', event => {
    if (confirmed) {
      save.disabled = true;
      save.textContent = 'Salvando…';
      return;
    }
    const { exceptions, scheduled, present } = totals();
    const message = `A chamada será fechada com ${present} ${present === 1 ? 'presença' : 'presenças'} e ${exceptions} ${exceptions === 1 ? 'ocorrência' : 'ocorrências'}, além de ${scheduled} ${scheduled === 1 ? 'período do RH' : 'períodos do RH'}.`;
    if (typeof dialog.showModal !== 'function') {
      if (!window.confirm(message)) event.preventDefault();
      else save.disabled = true;
      return;
    }
    event.preventDefault();
    summary.textContent = message;
    dialog.showModal();
  });

  refresh();
}

const accountRole = document.querySelector('#account-role');
if (accountRole) {
  const teamLabel = document.querySelector('#account-team');
  const team = teamLabel.querySelector('select');
  const secret = document.querySelector('#account-secret');
  const secretLabel = document.querySelector('#account-secret-label');
  const help = document.querySelector('#account-secret-help');
  const updateAccountForm = () => {
    const leader = accountRole.value === 'leader';
    teamLabel.hidden = !leader;
    team.disabled = !leader;
    team.required = leader;
    secret.inputMode = leader ? 'numeric' : 'text';
    secret.minLength = leader ? 6 : 12;
    secret.maxLength = leader ? 12 : 72;
    secretLabel.textContent = leader ? 'PIN individual' : 'Senha inicial';
    help.textContent = leader ? 'Use de 6 a 12 dígitos.' : 'Use pelo menos 12 caracteres.';
  };
  accountRole.addEventListener('change', () => {
    secret.value = '';
    updateAccountForm();
  });
  updateAccountForm();
}
