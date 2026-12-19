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
    text: normalize(element.querySelector('.person').textContent),
  }));
  let confirmed = false;

  function normalize(text) {
    return text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
  }

  function totals() {
    const exceptions = rows.filter(({control}) => control.value).length;
    return { exceptions, present: rows.length - exceptions };
  }

  function refresh() {
    const query = normalize(search.value.trim());
    let visible = 0;
    for (const {element, control, text} of rows) {
      const marked = Boolean(control.value);
      element.classList.toggle('has-exception', marked);
      element.hidden = !text.includes(query) || (onlyExceptions.checked && !marked);
      if (!element.hidden) visible++;
    }
    emptyRoster.hidden = visible > 0;
    const { exceptions, present } = totals();
    count.querySelector('strong').textContent = `${present} ${present === 1 ? 'presença' : 'presenças'}`;
    count.querySelector('small').textContent = `${exceptions} ${exceptions === 1 ? 'ocorrência' : 'ocorrências'}`;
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
    const { exceptions, present } = totals();
    const message = `A chamada será fechada com ${present} ${present === 1 ? 'presença' : 'presenças'} e ${exceptions} ${exceptions === 1 ? 'ocorrência' : 'ocorrências'}.`;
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
