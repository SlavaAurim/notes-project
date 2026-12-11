import { normalizeSearch } from './format.js';

const NOTES_PATH = '/api/notes';

async function request(path, { method = 'GET', fields } = {}) {
  const headers = { Accept: 'application/json' };
  if (fields !== undefined) {
    headers['Content-Type'] = 'application/json';
  }
  const response = await fetch(path, { method, headers, body: JSON.stringify(fields) });
  const data = await response.json().catch(() => null);
  if (!response.ok) {
    const error = new Error(data?.error || 'Не удалось выполнить запрос к заметкам.');
    error.status = response.status;
    throw error;
  }
  return data;
}

// Сервер читает исходные заметки. Успешные демо-команды меняют копию в текущей вкладке.
export class NotesApi {
  #validColors;
  notes = null;
  nextId = -1;

  constructor(validColors) {
    this.#validColors = validColors;
  }

  async load() {
    if (this.notes !== null) return;

    const notes = [];
    let page;
    do {
      page = await request(`${NOTES_PATH}?limit=20&offset=${notes.length}`);
      if (!Array.isArray(page?.items) || typeof page.has_more !== 'boolean' || (page.has_more && !page.items.length)) {
        throw new Error('Сервер вернул некорректный список заметок.');
      }
      notes.push(...page.items);
    } while (page.has_more);

    this.notes = notes;
  }

  reset() {
    this.notes = null;
    this.nextId = -1;
  }

  listNotes({ q = '', sort = 'updated_at', order = null, limit = 20 }) {
    const normQuery = normalizeSearch(q.trim());
    const filtered = (this.notes ?? []).filter((note) =>
      !normQuery || normalizeSearch(`${note.title}\n${note.content}`).includes(normQuery));

    const effectiveOrder = order || (sort === 'title' ? 'asc' : 'desc');
    filtered.sort((a, b) => {
      let cmp;
      if (sort === 'title') {
        cmp = a.title.localeCompare(b.title, 'ru', { sensitivity: 'base' });
      } else {
        cmp = new Date(a.updated_at).getTime() - new Date(b.updated_at).getTime();
      }
      if (cmp === 0) {
        cmp = a.id - b.id;
      }
      return effectiveOrder === 'asc' ? cmp : -cmp;
    });

    const total = filtered.length;
    const items = filtered.slice(0, limit);
    return { items, total, has_more: items.length < total };
  }

  getNoteById(id) {
    return this.notes?.find((note) => note.id === id);
  }

  validateInput(payload) {
    const fields = {};
    const title = String(payload.title ?? '').trim();
    const content = String(payload.content ?? '');
    const color = String(payload.color ?? 'default');
    const rawUrl = String(payload.external_url ?? '').trim();

    if (title.length < 1) {
      fields.title = 'Введите название заметки';
    } else if (title.length > 200) {
      fields.title = 'Название не должно превышать 200 символов';
    }

    if (content.length > 50000) {
      fields.content = 'Текст не должен превышать 50 000 символов';
    }

    if (!this.#validColors.has(color)) {
      fields.color = 'Выбран недопустимый цвет';
    }

    let externalUrl = null;
    if (rawUrl) {
      if (rawUrl.length > 2048) {
        fields.external_url = 'Ссылка слишком длинная (максимум 2048 символов)';
      } else {
        try {
          const parsed = new URL(rawUrl);
          if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
            fields.external_url = 'Разрешены только ссылки http:// или https://';
          } else {
            externalUrl = rawUrl;
          }
        } catch (_) {
          fields.external_url = 'Укажите корректный URL (например, https://example.com)';
        }
      }
    }

    return {
      valid: Object.keys(fields).length === 0,
      fields,
      normalized: { title, content, color, external_url: externalUrl }
    };
  }

  async createNote(fields) {
    const result = await request(NOTES_PATH, { method: 'POST', fields });
    if (result?.simulated !== true || !result.note) {
      throw new Error('Сервер не подтвердил создание заметки.');
    }
    const note = { ...result.note, id: this.nextId-- };
    this.notes.unshift(note);
    return note;
  }

  async updateNote(id, fields) {
    const index = this.notes.findIndex((note) => note.id === id);
    if (index === -1) {
      throw new Error('Заметка не найдена.');
    }
    const result = await request(`${NOTES_PATH}/${id}`, { method: 'PUT', fields });
    if (result?.simulated !== true || !result.note) {
      throw new Error('Сервер не подтвердил сохранение заметки.');
    }
    const note = { ...this.notes[index], ...result.note };
    this.notes[index] = note;
    return note;
  }

  async deleteNote(id) {
    const result = await request(`${NOTES_PATH}/${id}`, { method: 'DELETE' });
    if (result?.simulated !== true) {
      throw new Error('Сервер не подтвердил удаление заметки.');
    }
    this.notes = this.notes.filter((note) => note.id !== id);
  }
}
