// Утилиты форматирования, палитра и буфер обмена

export const PALETTE = [
  { key: 'default', label: 'Без цвета (белый)', hex: '#FFFFFF' },
  { key: 'pastel-1', label: 'Мягкий персиковый', hex: '#FDE8D7' },
  { key: 'pastel-2', label: 'Нежно-розовый', hex: '#FADCE6' },
  { key: 'pastel-3', label: 'Пастельно-лавандовый', hex: '#E8E0F8' },
  { key: 'pastel-4', label: 'Небесно-голубой', hex: '#DCEEFB' },
  { key: 'pastel-5', label: 'Мятно-салатовый', hex: '#DCF5E7' },
  { key: 'pastel-6', label: 'Лимонно-кремовый', hex: '#FAF3CC' },
  { key: 'pastel-7', label: 'Светло-бирюзовый', hex: '#D8F3F2' },
  { key: 'pastel-8', label: 'Тёплый песочный', hex: '#EAE6DF' }
];

const timeFmt = new Intl.DateTimeFormat('ru-RU', {
  hour: '2-digit',
  minute: '2-digit'
});

const shortDateFmt = new Intl.DateTimeFormat('ru-RU', {
  day: 'numeric',
  month: 'short'
});

const shortDateYearFmt = new Intl.DateTimeFormat('ru-RU', {
  day: 'numeric',
  month: 'short',
  year: 'numeric'
});

const fullDateFmt = new Intl.DateTimeFormat('ru-RU', {
  day: 'numeric',
  month: 'long',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit'
});

function startOfLocalDay(date) {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate());
}

/**
 * Форматирует дату для карточки: «Сегодня, 14:32», «Вчера, 21:05», «3 дек»
 */
export function formatRelativeDate(isoString) {
  if (!isoString) return '';
  const date = new Date(isoString);
  if (Number.isNaN(date.getTime())) return '';

  const now = new Date();
  const diffDays = Math.round((startOfLocalDay(now) - startOfLocalDay(date)) / 86400000);

  if (diffDays === 0) {
    return `Сегодня, ${timeFmt.format(date)}`;
  }
  if (diffDays === 1) {
    return `Вчера, ${timeFmt.format(date)}`;
  }
  if (date.getFullYear() === now.getFullYear()) {
    return shortDateFmt.format(date).replace(/\.$/, '');
  }
  return shortDateYearFmt.format(date).replace(/\s*г\.?$/, '');
}

/**
 * Форматирует строку статуса в редакторе: «Изменено сегодня в 14:32»
 */
export function formatEditorDate(isoString) {
  if (!isoString) return 'Новая заметка';
  const date = new Date(isoString);
  if (Number.isNaN(date.getTime())) return '';

  const now = new Date();
  const diffDays = Math.round((startOfLocalDay(now) - startOfLocalDay(date)) / 86400000);

  if (diffDays === 0) {
    return `Изменено сегодня в ${timeFmt.format(date)}`;
  }
  if (diffDays === 1) {
    return `Изменено вчера в ${timeFmt.format(date)}`;
  }
  if (date.getFullYear() === now.getFullYear()) {
    return `Изменено ${shortDateFmt.format(date).replace(/\.$/, '')} в ${timeFmt.format(date)}`;
  }
  return `Изменено ${shortDateYearFmt.format(date).replace(/\s*г\.?$/, '')}`;
}

export function formatFullDate(isoString) {
  if (!isoString) return '';
  const date = new Date(isoString);
  if (Number.isNaN(date.getTime())) return '';
  return fullDateFmt.format(date);
}

export function makeExcerpt(content, maxLen = 140) {
  if (!content) return 'Нет текста';
  const flat = String(content).replace(/\s+/g, ' ').trim();
  if (!flat) return 'Нет текста';
  if (flat.length <= maxLen) return flat;
  return flat.slice(0, maxLen).trimEnd() + '…';
}

export function normalizeSearch(text) {
  return String(text || '')
    .toLowerCase()
    .replace(/ё/g, 'е');
}

export function generateShareToken(length = 8) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_-';
  const bytes = new Uint8Array(length);
  if (window.crypto && window.crypto.getRandomValues) {
    window.crypto.getRandomValues(bytes);
  } else {
    for (let i = 0; i < length; i += 1) {
      bytes[i] = Math.floor(Math.random() * 256);
    }
  }
  let token = '';
  for (let i = 0; i < length; i += 1) {
    token += alphabet[bytes[i] % alphabet.length];
  }
  return token;
}

export async function copyToClipboard(text) {
  if (navigator.clipboard && window.isSecureContext) {
    try {
      await navigator.clipboard.writeText(text);
      return true;
    } catch (_) {
      // Переходим к запасному варианту ниже
    }
  }
  const ta = document.createElement('textarea');
  ta.value = text;
  ta.setAttribute('readonly', '');
  ta.style.position = 'fixed';
  ta.style.opacity = '0';
  document.body.appendChild(ta);
  ta.select();
  let ok = false;
  try {
    ok = document.execCommand('copy');
  } catch (_) {
    ok = false;
  }
  document.body.removeChild(ta);
  return ok;
}
