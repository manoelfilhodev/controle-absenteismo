const triggers = [...document.querySelectorAll('[data-onepage]')];
const onepageDialog = document.querySelector('#onepage-dialog');

if (triggers.length && typeof onepageDialog?.showModal === 'function') {
  const report = JSON.parse(document.querySelector('#onepage-data').content.textContent);
  const message = document.querySelector('#onepage-message');
  const preview = document.querySelector('#onepage-preview');
  const title = document.querySelector('#onepage-title');
  const download = document.querySelector('#download-onepage');
  const share = document.querySelector('#share-onepage');
  const close = document.querySelector('#close-onepage');
  const generated = new Map();
  let imageFile;

  close.addEventListener('click', () => onepageDialog.close());

  for (const trigger of triggers) {
    trigger.hidden = false;
    trigger.addEventListener('click', async () => {
      const mode = trigger.dataset.onepage;
      title.textContent = mode === 'contract' ? 'Próprios e terceiros' : 'Onepage geral';
      message.textContent = 'Gerando imagem…';
      preview.hidden = download.hidden = share.hidden = true;
      triggers.forEach(button => button.disabled = true);
      onepageDialog.showModal();
      try {
        if (!generated.has(mode)) {
          const png = await createOnepage(report, mode);
          generated.set(mode, { png, url: URL.createObjectURL(png) });
        }
        const { png, url } = generated.get(mode);
        const suffix = mode === 'contract' ? '_Proprios_e_Terceiros' : '_Geral';
        const name = `Absenteismo_${report.day}${suffix}.png`;
        preview.src = url;
        preview.hidden = false;
        download.href = url;
        download.download = name;
        download.hidden = false;
        imageFile = typeof File === 'function' ? new File([png], name, { type: 'image/png' }) : null;
        if (imageFile && navigator.canShare && navigator.share) {
          share.hidden = !navigator.canShare({ files: [imageFile] });
        }
        message.textContent = share.hidden
          ? 'Baixe o PNG e anexe a imagem na conversa do WhatsApp.'
          : 'Toque em Compartilhar e selecione o WhatsApp.';
      } catch {
        message.textContent = 'Não foi possível gerar a imagem. Feche esta tela e tente novamente.';
      } finally {
        triggers.forEach(button => button.disabled = false);
      }
    });
  }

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
    if (!event.persisted) for (const {url} of generated.values()) URL.revokeObjectURL(url);
  });
}

function createOnepage(report, mode) {
  const canvas = document.createElement('canvas');
  const width = 1080;
  const inset = 58;
  const tableY = 684;
  const rowHeight = 56;
  const separate = mode === 'contract';
  const sections = separate ? report.contractGroups : [{ label: 'Resumo por turno', breakdown: report.breakdown }];
  const sectionHeight = section => 90 + Math.max(section.breakdown.length, 1) * rowHeight;
  const tableEnd = tableY + sections.reduce((height, section) => height + sectionHeight(section), 0);

  canvas.width = width;
  canvas.height = tableEnd + 90;
  const ctx = canvas.getContext('2d');
  if (!ctx) return Promise.reject(new Error('Canvas indisponível'));

  const theme = getComputedStyle(document.documentElement);
  const token = name => theme.getPropertyValue(name).trim();
  const color = {
    background: token('--bg-primary'),
    tile: token('--bg-card'),
    line: token('--border-secondary'),
    text: token('--text-primary'),
    muted: token('--text-secondary'),
    accent: token('--accent-primary'),
    emphasis: token('--surface-hover'),
  };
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
  const formatRate = rate => rate === null ? '—' : `${rate.toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
  const columns = [
    ['Absenteísmo geral', formatRate(report.rate)], ['Ausências', report.absent], ['Previstos apurados', report.base],
    ['Faltas', report.faltas], ['Atestados', report.atestados], ['Chamadas fechadas', report.closed],
  ];

  block(0, 0, width, canvas.height, color.background);
  block(inset, 54, 46, 4, color.accent);
  text('CONTROLE DE ABSENTEÍSMO', inset, 93, 25, color.accent, 750);
  text(separate ? 'Próprios e terceiros' : 'Resumo diário', inset, 168, 64, color.text, 800);
  text(`${date}  •  ${report.client || 'Todos os turnos'}`, inset, 218, 31, color.muted);

  const tileWidth = (width - inset * 2 - 32) / 3;
  columns.forEach(([label, value], index) => {
    const x = inset + (index % 3) * (tileWidth + 16);
    const y = 260 + Math.floor(index / 3) * 148;
    block(x, y, tileWidth, 132, index === 0 ? color.emphasis : color.tile);
    text(label, x + 22, y + 40, 25, color.muted, 650, tileWidth - 44);
    text(value, x + 22, y + 104, 54, index === 0 ? color.accent : color.text, 800, tileWidth - 44);
  });

  const coverage = report.closed === 0
    ? 'Nenhuma chamada fechada no recorte'
    : 'Indicadores apurados nas chamadas fechadas';
  const status = report.pending === null ? coverage : `${coverage}  •  ${report.pending} sem fechamento`;
  text(status, inset, 595, 25, color.muted);
  text('Taxa = (faltas + atestados) ÷ previstos nas chamadas fechadas', inset, 630, 23, color.muted);
  const positions = [74, 265, 420, 572, 721, 874];
  const labels = ['Turno', 'Previstos', 'Faltas', 'Atestados', 'Ausências', 'Abs. %'];
  let top = tableY;
  for (const section of sections) {
    const heading = separate
      ? `${section.label}  •  ${section.absent}/${section.base}  •  ${formatRate(section.rate)}`
      : section.label;
    text(heading, inset, top, 36, color.text, 750);
    block(inset, top + 24, width - inset * 2, 50, color.tile);
    labels.forEach((label, index) => text(label, positions[index], top + 56, 24, color.muted, 700, 165));
    if (!section.breakdown.length) text('Sem registros neste recorte.', inset + 16, top + 117, 26, color.muted);
    for (const [index, row] of section.breakdown.entries()) {
      const y = top + 80 + index * rowHeight;
      block(inset, y + rowHeight - 1, width - inset * 2, 1, color.line);
      const values = [row.shift, row.base, row.faltas, row.atestados, row.absent, formatRate(row.rate)];
      values.forEach((value, column) => text(value, positions[column], y + 36, 28, color.text, column === 0 ? 700 : 500, column === 0 ? 175 : 140));
    }
    top += sectionHeight(section);
  }
  text('Absenteísmo | Gestão operacional', inset, tableEnd + 48, 22, color.muted);

  return new Promise((resolve, reject) => {
    canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('Exportação PNG indisponível')), 'image/png');
  });
}
