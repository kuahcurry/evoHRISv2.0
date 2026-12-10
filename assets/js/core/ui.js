import EvoDialog from '../../../components/EvoDialog.js';
import EvoLoader from '../../../components/EvoLoader.js';

let sharedLoader = null;
let dialogCounter = 0;

/**
 * Escapes HTML special characters to prevent XSS when rendering untrusted values.
 */
export const evoEscHtml = (str) => {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
};

/**
 * Shows the shared EvoLoader modal, delegating to main.html global helper when present.
 */
export const showLoader = (label = 'Memuat data...') => {
  if (typeof window.showLoader === 'function') {
    window.showLoader(label);
    return;
  }
  if (!sharedLoader) {
    sharedLoader = new EvoLoader('evoSharedLoader');
  }
  sharedLoader.show({ label });
};

/**
 * Hides the shared EvoLoader modal.
 */
export const hideLoader = () => {
  if (typeof window.hideLoader === 'function') {
    window.hideLoader();
  }
  if (sharedLoader) {
    sharedLoader.hide();
  }
};

export const evoShowLoader = showLoader;
export const evoHideLoader = hideLoader;
export const ShowLoader = showLoader;
export const HideLoader = hideLoader;

const normalizePopupArgs = (title, isHtml) => {
  if (typeof title === 'boolean') {
    return { resolvedTitle: null, resolvedIsHtml: title };
  }
  if (title && typeof title === 'object') {
    return {
      resolvedTitle: title.title ?? null,
      resolvedIsHtml: Boolean(title.isHtml ?? isHtml)
    };
  }
  return { resolvedTitle: title, resolvedIsHtml: Boolean(isHtml) };
};

const formatDialogBody = (message, isHtml, isWarning = false) => {
  const colorClass = isWarning ? 'text-danger' : 'text-black';
  const content = isHtml ? String(message ?? '') : evoEscHtml(message);
  return `<span class="${colorClass}">${content}</span>`;
};

/**
 * Displays an interactive EvoDialog alert and resolves when closed.
 */
export const evoAlert = (message, type = 'info', title = null, isHtml = false) => new Promise((resolve) => {
  const id = `evoUiDialog_${++dialogCounter}`;
  const d = new EvoDialog(id);
  const typeTitles = {
    info: '<span class="text-black">Informasi</span>',
    success: '<span class="text-black">Berhasil</span>',
    warning: '<span class="text-danger">Peringatan</span>',
    question: '<span class="text-black">Konfirmasi</span>'
  };
  const normType = type === 'error' || type === 'danger' ? 'warning' : (typeTitles[type] ? type : 'info');
  const { resolvedTitle, resolvedIsHtml } = normalizePopupArgs(title, isHtml);
  const bodyHtml = formatDialogBody(message, resolvedIsHtml, normType === 'warning');
  let settled = false;

  d.on('onClosed', () => {
    document.getElementById(id)?.remove();
    if (!settled) {
      settled = true;
      resolve();
    }
  });

  d.open({ size: 'small', theme: 'onleftborder' }, {
    type: normType,
    title: resolvedTitle ?? typeTitles[normType],
    label: bodyHtml,
    buttons: [{
      label: 'OK',
      class: 'btn-primary',
      onClick: () => d.close()
    }]
  });
});

/**
 * Displays an auto-closing non-interactive EvoDialog toast notification.
 */
export const evoToast = (message, type = 'success', title = null, isHtml = false) => {
  const normType = type === 'error' || type === 'danger' ? 'warning' : (['info', 'success', 'warning', 'question'].includes(type) ? type : 'success');
  const { resolvedTitle, resolvedIsHtml } = normalizePopupArgs(title, isHtml);
  const bodyHtml = formatDialogBody(message, resolvedIsHtml, normType === 'warning');
  const defaultTitle = normType === 'warning' ? '<span class="text-danger">Peringatan</span>' : '<span class="text-black">Informasi</span>';

  if (typeof window.showDialog === 'function') {
    window.showDialog({
      ui: 'non-interactive',
      type: normType,
      title: resolvedTitle ?? defaultTitle,
      label: bodyHtml,
      size: 'small',
      theme: 'onleftborder'
    });
    return;
  }

  const id = `evoUiToast_${++dialogCounter}`;
  const d = new EvoDialog(id);
  d.on('onClosed', () => document.getElementById(id)?.remove());
  d.open({ size: 'small', theme: 'onleftborder', autoclose: true, autoCloseAfter: 2000 }, {
    type: normType,
    title: resolvedTitle ?? defaultTitle,
    label: bodyHtml,
    buttons: []
  });
};

/**
 * Displays a confirmation EvoDialog and resolves true if confirmed, false otherwise.
 */
export const evoConfirm = (message, opts = {}) => new Promise((resolve) => {
  const normalizedOpts = typeof opts === 'boolean' ? { isHtml: opts } : (opts || {});
  const {
    title = '<span class="text-black">Konfirmasi</span>',
    confirmLabel = 'Ya, Lanjutkan',
    confirmClass = 'btn-danger',
    cancelLabel = 'Batal',
    type = 'question',
    isHtml = false
  } = normalizedOpts;

  const id = `evoUiConfirm_${++dialogCounter}`;
  const d = new EvoDialog(id);
  const bodyHtml = formatDialogBody(message, isHtml, false);
  let confirmed = false;
  let settled = false;

  d.on('onClosed', () => {
    document.getElementById(id)?.remove();
    if (!settled) {
      settled = true;
      resolve(confirmed);
    }
  });

  d.open({ size: 'small', theme: 'onleftborder' }, {
    type,
    title,
    label: bodyHtml,
    buttons: [
      {
        label: cancelLabel,
        class: 'btn-secondary',
        onClick: () => {
          confirmed = false;
          d.close();
        }
      },
      {
        label: confirmLabel,
        class: confirmClass,
        onClick: () => {
          confirmed = true;
          d.close();
        }
      }
    ]
  });
});

/**
 * Exports either a pre-built HTML table string or structured (filename, headers, rows, options) data as an Excel (.xls) download.
 */
export const evoExportExcel = (arg1, arg2 = 'Laporan.xls', arg3 = 'Laporan', arg4 = {}) => {
  let tableHtml = '';
  let filename = 'Laporan.xls';
  let sheetName = 'Laporan';

  if (Array.isArray(arg2)) {
    filename = String(arg1 || 'Laporan.xls');
    if (!filename.toLowerCase().endsWith('.xls')) {
      filename += '.xls';
    }
    const headers = arg2;
    const rows = Array.isArray(arg3) ? arg3 : [];
    const options = (arg4 && typeof arg4 === 'object') ? arg4 : {};
    sheetName = String(options.sheetName || 'Laporan');

    const titleRow = options.title && headers.length > 0
      ? `<tr><th colspan="${headers.length}" style="font-size: 13pt; background-color: #e2e8f0; color: #0f172a; text-align: center;">${evoEscHtml(options.title)}</th></tr>`
      : '';
    const headerRow = `<tr>${headers.map(h => `<th style="background-color: #1e293b; color: #ffffff; font-weight: bold; text-align: center;">${evoEscHtml(h)}</th>`).join('')}</tr>`;
    const bodyRows = rows.map(row => {
      const cells = Array.isArray(row) ? row : [];
      return `<tr>${cells.map(cell => {
        const str = String(cell ?? '-');
        const isTextNum = /^\d{8,}$/.test(str) || /^0\d{2,}$/.test(str);
        return `<td${isTextNum ? ' class="text"' : ''}>${evoEscHtml(str)}</td>`;
      }).join('')}</tr>`;
    }).join('');
    const footerHtml = Array.isArray(options.footerRow) && options.footerRow.length > 0
      ? `<tfoot><tr>${options.footerRow.map(c => `<td style="font-weight: bold; background-color: #f1f5f9;">${evoEscHtml(c)}</td>`).join('')}</tr></tfoot>`
      : '';

    tableHtml = `<table border="1"><thead>${titleRow}${headerRow}</thead><tbody>${bodyRows}</tbody>${footerHtml}</table>`;
  } else {
    tableHtml = String(arg1 ?? '');
    filename = String(arg2 || 'Laporan.xls');
    sheetName = String(arg3 || 'Laporan');
  }

  const safeSheet = evoEscHtml(sheetName);
  const excelTemplate = `
    <html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
    <head>
      <meta http-equiv="Content-Type" content="application/vnd.ms-excel; charset=utf-8">
      <!--[if gte mso 9]>
      <xml>
        <x:ExcelWorkbook>
          <x:ExcelWorksheets>
            <x:ExcelWorksheet>
              <x:Name>${safeSheet}</x:Name>
              <x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions>
            </x:ExcelWorksheet>
          </x:ExcelWorksheets>
        </x:ExcelWorkbook>
      </xml>
      <![endif]-->
      <style>
        .text { mso-number-format: "\\@"; }
        th { border: 0.5pt solid #000000; padding: 6px; background-color: #f8fafc; font-weight: bold; }
        td { border: 0.5pt solid #cbd5e1; padding: 4px 6px; }
      </style>
    </head>
    <body>${tableHtml}</body>
    </html>
  `;
  const blob = new Blob([excelTemplate], { type: 'application/vnd.ms-excel;charset=utf-8;' });
  const downloadUrl = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = downloadUrl;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(downloadUrl);
};
