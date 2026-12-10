import { PALETTE, normalizeSearch } from './format.js';

const VALID_COLORS = new Set(PALETTE.map((c) => c.key));

/**
 * Моковый сервис данных поверх JSON-файлов в www/assets/data/
 * Изменения хранятся в памяти вкладки (после перезагрузки возвращаются исходные заметки).
 */
export class MockNotesService {
  constructor() {
    this.notes = [];
    this.users = [];
    this.nextId = 1;
    this.loaded = false;
  }

  async init(demoMode) {
    if (this.loaded) return;
    const [notesRes, usersRes] = await Promise.all([
      fetch('/assets/data/notes.json', { cache: 'no-store' }),
      demoMode ? fetch('/assets/data/users.json', { cache: 'no-store' }) : null
    ]);

    if (!notesRes.ok || (usersRes && !usersRes.ok)) {
      throw new Error('Не удалось загрузить моковые данные из /assets/data/');
    }

    const notesData = await notesRes.json();
    const usersData = usersRes ? await usersRes.json() : [];

    this.notes = Array.isArray(notesData) ? notesData.map((n) => ({ ...n })) : [];
    this.users = Array.isArray(usersData) ? usersData.map((u) => ({ ...u })) : [];
    this.nextId = this.notes.reduce((max, n) => Math.max(max, Number(n.id) || 0), 0) + 1;
    this.loaded = true;
  }

  getUsers() {
    return this.users.map((u) => ({ ...u }));
  }

  findUserByEmail(email) {
    const normalized = String(email || '').trim().toLowerCase();
    return this.users.find((u) => u.email.toLowerCase() === normalized) || null;
  }

  canAccessNote(note, currentUser) {
    if (!currentUser || !note) return false;
    return note.owner_email === currentUser.email;
  }

  listNotes({ currentUser, q = '', sort = 'updated_at', order = null, limit = 20, offset = 0 }) {
    if (!currentUser) {
      return { items: [], total: 0, has_more: false };
    }

    const normQuery = normalizeSearch(q.trim());

    const filtered = this.notes.filter((note) => {
      if (!this.canAccessNote(note, currentUser)) {
        return false;
      }
      if (normQuery) {
        const hay = normalizeSearch(`${note.title}\n${note.content}`);
        if (!hay.includes(normQuery)) return false;
      }
      return true;
    });

    const effectiveOrder = order || (sort === 'title' ? 'asc' : 'desc');
    filtered.sort((a, b) => {
      let cmp = 0;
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
    const items = filtered.slice(offset, offset + limit).map((n) => ({ ...n }));
    return {
      items,
      total,
      has_more: offset + items.length < total
    };
  }

  getNoteById(id, currentUser) {
    const numId = Number(id);
    const note = this.notes.find((n) => n.id === numId);
    if (!note || !this.canAccessNote(note, currentUser)) return null;
    return { ...note };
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

    if (!VALID_COLORS.has(color)) {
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
      normalized: {
        title,
        content,
        color,
        external_url: externalUrl
      }
    };
  }

  createNote(payload, currentUser) {
    const check = this.validateInput(payload);
    if (!check.valid) {
      return { ok: false, fields: check.fields };
    }

    const now = new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');
    const data = check.normalized;

    const created = {
      id: this.nextId++,
      owner_email: currentUser.email,
      title: data.title,
      content: data.content,
      color: data.color,
      external_url: data.external_url,
      created_at: now,
      updated_at: now
    };

    this.notes.unshift(created);
    return { ok: true, note: { ...created } };
  }

  updateNote(id, payload, currentUser) {
    const numId = Number(id);
    const idx = this.notes.findIndex((n) => n.id === numId);
    if (idx === -1) {
      return { ok: false, error: 'Заметка не найдена' };
    }

    const existing = this.notes[idx];
    if (!this.canAccessNote(existing, currentUser)) {
      return { ok: false, error: 'Нет прав на редактирование этой заметки' };
    }

    const check = this.validateInput(payload);
    if (!check.valid) {
      return { ok: false, fields: check.fields };
    }

    const now = new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');
    const data = check.normalized;

    const updated = {
      ...existing,
      title: data.title,
      content: data.content,
      color: data.color,
      external_url: data.external_url,
      updated_at: now
    };

    this.notes[idx] = updated;
    return { ok: true, note: { ...updated } };
  }

  deleteNote(id, currentUser) {
    const numId = Number(id);
    const idx = this.notes.findIndex((n) => n.id === numId);
    if (idx === -1) return { ok: false, error: 'Заметка не найдена' };
    if (!this.canAccessNote(this.notes[idx], currentUser)) {
      return { ok: false, error: 'Нет прав на удаление этой заметки' };
    }
    this.notes.splice(idx, 1);
    return { ok: true };
  }
}
