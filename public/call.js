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
  const updateAccountForm = () => {
    const canLaunch = ['leader', 'analyst'].includes(accountRole.value);
    teamLabel.hidden = !canLaunch;
    team.disabled = !canLaunch;
    team.required = accountRole.value === 'analyst';
  };
  accountRole.addEventListener('change', updateAccountForm);
  updateAccountForm();
}

const teamTransferForm = document.querySelector('#team-transfer-form');
if (teamTransferForm) {
  const leader = teamTransferForm.querySelector('[name="leader_id"]');
  const confirm = teamTransferForm.querySelector('[name="confirm_transfer"]');
  const warning = teamTransferForm.querySelector('[data-transfer-warning]');
  const originText = teamTransferForm.querySelector('[data-transfer-origin]');

  const updateTransferWarning = () => {
    const origin = leader.selectedOptions[0]?.dataset.origin;
    warning.hidden = !origin;
    confirm.checked = false;
    confirm.disabled = !origin;
    confirm.required = Boolean(origin);
    if (origin) {
      originText.textContent = 'Equipe de origem: ' + origin + '. Se este for o único líder, a equipe ficará sem líder vinculado.';
    }
  };

  leader.addEventListener('change', updateTransferWarning);
  updateTransferWarning();
}
