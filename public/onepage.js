const trigger = document.querySelector('#generate-onepage');
const onepageDialog = document.querySelector('#onepage-dialog');

if (trigger && typeof onepageDialog?.showModal === 'function') {
  const dailyReport = JSON.parse(document.querySelector('#onepage-data').content.textContent);
  const message = document.querySelector('#onepage-message');
  const preview = document.querySelector('#onepage-preview');
  const download = document.querySelector('#download-onepage');
  const share = document.querySelector('#share-onepage');
  const close = document.querySelector('#close-onepage');
  let imageFile;
  let imageUrl;
  let generating = false;

  trigger.hidden = false;
  close.addEventListener('click', () => onepageDialog.close());

  trigger.addEventListener('click', async () => {
    onepageDialog.showModal();
    if (imageUrl || generating) return;
    generating = true;
    message.textContent = 'Gerando imagem…';
    try {
      const png = await createOnepage(dailyReport);
      const name = `Absenteismo_${dailyReport.day}.png`;
      imageUrl = URL.createObjectURL(png);
      preview.src = imageUrl;
      preview.hidden = false;
      download.href = imageUrl;
      download.download = name;
      download.hidden = false;

      if (typeof File === 'function' && navigator.canShare && navigator.share) {
        imageFile = new File([png], name, { type: 'image/png' });
        share.hidden = !navigator.canShare({ files: [imageFile] });
      }
      message.textContent = share.hidden
        ? 'Baixe o PNG e anexe a imagem na conversa do WhatsApp.'
        : 'Toque em Compartilhar e selecione o WhatsApp.';
    } catch {
      message.textContent = 'Não foi possível gerar a imagem. Feche esta tela e tente novamente.';
    } finally {
      generating = false;
    }
  });

  share.addEventListener('click', async () => {
    try {
      await navigator.share({ files: [imageFile] });
    } catch (error) {
      if (error.name !== 'AbortError') {
        message.textContent = 'Baixe o PNG e anexe a imagem na conversa do WhatsApp.';
      }
    }
  });

  window.addEventListener('pagehide', event => {
    if (!event.persisted && imageUrl) URL.revokeObjectURL(imageUrl);
  });
}

function createOnepage(report) {
  const canvas = document.createElement('canvas');
  const width = 1080;
  const inset = 58;
  const tableY = 660;
  const rowHeight = 56;
  const rows = report.breakdown;
  const tableEnd = tableY + 90 + Math.max(rows.length, 1) * rowHeight;
  canvas.width = width;
  canvas.height = tableEnd + 90;
  const ctx = canvas.getContext('2d');
  if (!ctx) return Promise.reject(new Error('Canvas indisponível'));

  const color = { background: '#10151d', tile: '#19212d', line: '#303b4b', text: '#e6edf6', muted: '#aab8ca', accent: '#8aefc6' };
  const block = (x, y, w, h, fill) => {
    ctx.fillStyle = fill;
    ctx.fillRect(x, y, w, h);
  };
  const text = (value, x, y, size, fill = color.text, weight = 500, maxWidth = width - 2 * inset) => {
    ctx.fillStyle = fill;
    ctx.font = `${weight} ${size}px system-ui, sans-serif`;
    ctx.fillText(String(value), x, y, maxWidth);
  };
  const date = report.day.split('-').reverse().join('/');
  const columns = [
    ['Ausências', report.absent], ['Presenças', report.present], ['Chamadas fechadas', report.closed],
    ['Faltas', report.faltas], ['Atestados', report.atestados], ['Folgas', report.folgas],
  ];

  block(0, 0, width, canvas.height, color.background);
  block(inset, 54, 46, 4, color.accent);
  text('CONTROLE DE ABSENTEÍSMO', inset, 93, 25, color.accent, 750);
  text('Resumo diário', inset, 168, 64, color.text, 800);
  text(`${date}  •  ${report.shift ? 'Turno ' + report.shift : 'Todos os turnos'}`, inset, 218, 31, color.muted);

  const tileWidth = (width - inset * 2 - 32) / 3;
  columns.forEach(([label, value], index) => {
    const x = inset + (index % 3) * (tileWidth + 16);
    const y = 260 + Math.floor(index / 3) * 148;
    block(x, y, tileWidth, 132, index === 0 ? '#20382f' : color.tile);
    text(label, x + 22, y + 40, 25, color.muted, 650, tileWidth - 44);
    text(value, x + 22, y + 104, 54, index === 0 ? color.accent : color.text, 800, tileWidth - 44);
  });

  const coverage = report.closed === 0
    ? 'Nenhuma chamada fechada no recorte'
    : 'Indicadores apurados nas chamadas fechadas';
  const status = report.pending === null ? coverage : `${coverage}  •  ${report.pending} sem fechamento`;
  text(status, inset, 610, 26, color.muted);
  text('Resumo por turno', inset, tableY, 36, color.text, 750);

  const positions = [74, 335, 510, 656, 828];
  const labels = ['Turno', 'Presenças', 'Faltas', 'Atestados', 'Chamadas'];
  block(inset, tableY + 24, width - inset * 2, 50, color.tile);
  labels.forEach((label, index) => text(label, positions[index], tableY + 56, 24, color.muted, 700, 165));

  if (!rows.length) text('Sem registros neste dia e turno.', inset + 16, tableY + 117, 26, color.muted);
  for (const [index, row] of rows.entries()) {
    const y = tableY + 80 + index * rowHeight;
    block(inset, y + rowHeight - 1, width - inset * 2, 1, color.line);
    const values = [row.shift, row.present, row.faltas, row.atestados, row.closed];
    values.forEach((value, column) => text(value, positions[column], y + 36, 28, color.text, column === 0 ? 700 : 500, column === 0 ? 245 : 157));
  }
  text('Absenteísmo | Gestão operacional', inset, tableEnd + 48, 22, color.muted);

  return new Promise((resolve, reject) => {
    canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('Exportação PNG indisponível')), 'image/png');
  });
}
