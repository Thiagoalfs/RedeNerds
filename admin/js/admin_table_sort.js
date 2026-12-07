/**
 * admin_table_sort.js — Ordenação interativa universal para tabelas .table-admin
 * Suporta texto pt-BR, números, moeda (R$), percentuais, tamanhos (B/KB/MB/GB),
 * versões semânticas (v1.0.1) e datas BR (dd/mm/yyyy HH:ii).
 */
(function (window, document) {
  'use strict';

  const NON_SORTABLE_HEADERS = new Set([
    '',
    'ações',
    'acoes',
    'foto',
    'imagem',
    'ícone',
    'icone',
    'capa',
    'preview',
    'miniatura',
    'avatar',
    'thumb',
  ]);

  function isEmptyStateRow(tr) {
    if (!tr) return true;
    if (tr.classList.contains('empty-row')) return true;
    if (tr.id && tr.id.startsWith('linha-sem-')) return true;
    if (tr.querySelector('.admin-empty-state')) return true;
    const tds = tr.querySelectorAll('td');
    if (tds.length === 1 && Number(tds[0].getAttribute('colspan') || 0) > 1) return true;
    return false;
  }

  function parseCellValue(td) {
    if (!td) return { type: 'text', value: '' };
    const explicit = td.getAttribute('data-sort-value');
    const raw = (explicit !== null ? explicit : (td.textContent || '')).replace(/\s+/g, ' ').trim();
    if (!raw || raw === '—' || raw === '-') return { type: 'empty', value: '' };

    // Data BR: dd/mm/yyyy ou dd/mm/yyyy HH:ii(:ss)
    const mDate = raw.match(/(\d{2})\/(\d{2})\/(\d{4})(?:\s+(\d{2}):(\d{2})(?::(\d{2}))?)?/);
    if (mDate) {
      const ts = new Date(
        Number(mDate[3]),
        Number(mDate[2]) - 1,
        Number(mDate[1]),
        Number(mDate[4] || 0),
        Number(mDate[5] || 0),
        Number(mDate[6] || 0)
      ).getTime();
      if (Number.isFinite(ts)) return { type: 'number', value: ts };
    }

    // Tamanho de arquivo: 1,54 MB / 512 KB / 2.1 GB / 300 B
    const mSize = raw.match(/^([\d.,]+)\s*(B|KB|MB|GB|TB)$/i);
    if (mSize) {
      const num = parseFloat(mSize[1].replace(/\./g, '').replace(',', '.'));
      const mult = { B: 1, KB: 1024, MB: 1024 ** 2, GB: 1024 ** 3, TB: 1024 ** 4 }[mSize[2].toUpperCase()] || 1;
      if (Number.isFinite(num)) return { type: 'number', value: num * mult };
    }

    // Versão semântica: v1.0.1 / 1.10.0
    const mVer = raw.match(/^v?(\d+(?:\.\d+){1,3})/i);
    if (mVer) {
      const parts = mVer[1].split('.').map((n) => Number(n));
      const score = (parts[0] || 0) * 1e9 + (parts[1] || 0) * 1e6 + (parts[2] || 0) * 1e3 + (parts[3] || 0);
      return { type: 'number', value: score };
    }

    // Moeda (R$ 29,90) ou Percentual (15,0% OFF) ou número puro com milhar/decimal BR
    const cleanedNum = raw
      .replace(/^R\$\s*/i, '')
      .replace(/%\s*OFF$/i, '')
      .replace(/%$/, '')
      .replace(/\s*(compras?|usos?|downloads?|vers[õo]es?|itens?|dias?)$/i, '')
      .trim();
    if (/^-?[\d.]+(?:,\d+)?$/.test(cleanedNum)) {
      const num = parseFloat(cleanedNum.replace(/\./g, '').replace(',', '.'));
      if (Number.isFinite(num)) return { type: 'number', value: num };
    }

    return { type: 'text', value: raw.toLowerCase() };
  }

  function compareParsed(a, b, dir) {
    if (a.type === 'empty' && b.type === 'empty') return 0;
    if (a.type === 'empty') return 1;
    if (b.type === 'empty') return -1;

    let res = 0;
    if (a.type === 'number' && b.type === 'number') {
      res = a.value - b.value;
    } else {
      res = String(a.value).localeCompare(String(b.value), 'pt-BR', { numeric: true, sensitivity: 'base' });
    }
    return dir === 'asc' ? res : -res;
  }

  function initSortableTable(table) {
    if (!table || table.dataset.sortInitialized === '1') return;
    if (table.dataset.noSort === 'true' || table.querySelector('tbody.membros-dropzone')) return;

    const thead = table.querySelector('thead');
    const tbody = table.querySelector('tbody');
    if (!thead || !tbody) return;

    const ths = Array.from(thead.querySelectorAll('tr:first-child th'));
    if (ths.length === 0) return;

    table.dataset.sortInitialized = '1';

    ths.forEach((th, colIdx) => {
      if (th.dataset.noSort === 'true') return;
      const label = (th.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();
      if (NON_SORTABLE_HEADERS.has(label)) return;

      th.classList.add('is-sortable');
      th.setAttribute('role', 'button');
      th.setAttribute('tabindex', '0');
      th.setAttribute('aria-sort', 'none');

      const icon = document.createElement('span');
      icon.className = 'admin-sort-icon';
      icon.setAttribute('aria-hidden', 'true');
      icon.innerHTML = '<i class="fa-solid fa-sort"></i>';
      th.appendChild(icon);

      const triggerSort = () => {
        const rows = Array.from(tbody.querySelectorAll(':scope > tr'));
        const dataRows = rows.filter((tr) => !isEmptyStateRow(tr));
        if (dataRows.length < 2) return;

        const currentDir = th.dataset.sortDir || 'none';
        const nextDir = currentDir === 'asc' ? 'desc' : 'asc';

        ths.forEach((otherTh) => {
          if (otherTh === th) return;
          delete otherTh.dataset.sortDir;
          otherTh.classList.remove('sort-asc', 'sort-desc');
          otherTh.setAttribute('aria-sort', 'none');
          const otherIcon = otherTh.querySelector('.admin-sort-icon i');
          if (otherIcon) otherIcon.className = 'fa-solid fa-sort';
        });

        th.dataset.sortDir = nextDir;
        th.classList.toggle('sort-asc', nextDir === 'asc');
        th.classList.toggle('sort-desc', nextDir === 'desc');
        th.setAttribute('aria-sort', nextDir === 'asc' ? 'ascending' : 'descending');

        const activeIcon = th.querySelector('.admin-sort-icon i');
        if (activeIcon) {
          activeIcon.className = nextDir === 'asc' ? 'fa-solid fa-sort-up' : 'fa-solid fa-sort-down';
        }

        const decorated = dataRows.map((tr, idx) => ({
          tr,
          idx,
          parsed: parseCellValue(tr.children[colIdx]),
        }));

        decorated.sort((a, b) => {
          const cmp = compareParsed(a.parsed, b.parsed, nextDir);
          return cmp !== 0 ? cmp : a.idx - b.idx;
        });

        const frag = document.createDocumentFragment();
        decorated.forEach((item) => frag.appendChild(item.tr));
        rows.filter(isEmptyStateRow).forEach((emptyTr) => frag.appendChild(emptyTr));
        tbody.appendChild(frag);
      };

      th.addEventListener('click', triggerSort);
      th.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter' || ev.key === ' ') {
          ev.preventDefault();
          triggerSort();
        }
      });
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('table.table-admin').forEach(initSortableTable);
  });
})(window, document);
