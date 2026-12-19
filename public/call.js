const form = document.querySelector('#call-form');
if (form) {
  const search = document.querySelector('#person-search');
  const count = document.querySelector('#call-count');
  const rows = Array.from(form.querySelectorAll('.roster li'));
  const normalize = text => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
  const totals = () => {
    const exceptions = rows.filter(row => row.querySelector('select').value).length;
    return { exceptions, present: rows.length - exceptions };
  };
  search.addEventListener('input', () => {
    const value = normalize(search.value.trim());
    for (const row of rows) row.hidden = !normalize(row.querySelector('span').textContent).includes(value);
  });
  form.addEventListener('change', () => {
    const { exceptions, present } = totals();
    count.textContent = `${exceptions} ocorrências · ${present} presenças ao salvar`;
  });
  form.addEventListener('submit', event => {
    const { exceptions, present } = totals();
    if (!confirm(`Fechar chamada com ${exceptions} ocorrências e ${present} presenças?`)) {
      event.preventDefault();
      return;
    }
    form.querySelector('button').disabled = true;
  });
}
