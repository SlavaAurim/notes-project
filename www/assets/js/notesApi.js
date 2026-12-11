const NOTES_PATH = '/api/notes';

async function request(path, { method = 'GET', fields } = {}) {
  const headers = { Accept: 'application/json' };
  if (fields !== undefined) {
    headers['Content-Type'] = 'application/json';
  }
  const response = await fetch(path, { method, headers, body: JSON.stringify(fields) });
  if (response.status === 204) return null;
  const data = await response.json().catch(() => null);
  if (!response.ok) {
    const error = new Error(data?.error || 'Не удалось выполнить запрос к заметкам.');
    error.status = response.status;
    error.fields = data?.fields;
    throw error;
  }
  return data;
}

export class NotesApi {
  #validColors;

  constructor(validColors) {
    this.#validColors = validColors;
  }

  async listNotes({ q, sort, order, offset }) {
    const params = new URLSearchParams({ q, sort, order, limit: 20, offset });
    const page = await request(`${NOTES_PATH}?${params}`);
    if (!Array.isArray(page?.items) || !Number.isInteger(page.total)
        || typeof page.has_more !== 'boolean' || (page.has_more && !page.items.length)) {
      throw new Error('Сервер вернул некорректный список заметок.');
    }
    return page;
  }

  async getNoteById(id) {
    const note = await request(`${NOTES_PATH}/${id}`);
    if (note?.id !== id) throw new Error('Сервер вернул некорректную заметку.');
    return note;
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
    if (!Number.isSafeInteger(result?.note?.id) || result.note.id <= 0) {
      throw new Error('Сервер не подтвердил создание заметки.');
    }
    return result.note;
  }

  async updateNote(id, fields) {
    const result = await request(`${NOTES_PATH}/${id}`, { method: 'PUT', fields });
    if (result?.note?.id !== id) throw new Error('Сервер не подтвердил сохранение заметки.');
    return result.note;
  }

  async deleteNote(id) {
    await request(`${NOTES_PATH}/${id}`, { method: 'DELETE' });
  }
}
