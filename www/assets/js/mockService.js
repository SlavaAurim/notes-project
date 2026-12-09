import { PALETTE, generateShareToken, normalizeSearch } from './format.js';

const VALID_COLORS = new Set(PALETTE.map((c) => c.key));

/**
 * Моковый сервис данных поверх JSON-файлов в www/assets/data/
 * Изменения хранятся в памяти вкладки (после перезагрузки возвращаются исходные 10 заметок).
 */
export class MockNotesService {
  constructor() {
    this.notes = [];
    this.users = [];
    this.nextId = 1;
    this.loaded = false;
  }

  async init() {
    if (this.loaded) return;
    const [notesRes, usersRes] = await Promise.all([
      fetch('/assets/data/notes.json', { cache: 'no-store' }),
      fetch('/assets/data/users.json', { cache: 'no-store' })
    ]);

    if (!notesRes.ok || !usersRes.ok) {
      throw new Error('Не удалось загрузить моковые данные из /assets/data/');
    }

    const notesData = await notesRes.json();
    const usersData = await usersRes.json();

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

  getUserName(email) {
    const u = this.findUserByEmail(email);
    return u ? u.name : email;
  }

  canViewNote(note, currentUser, adminScopeAll = false) {
    if (!currentUser || !note) return false;
    if (currentUser.role === 'admin' && adminScopeAll) return true;
    if (note.owner_email === currentUser.email) return true;
    return note.visibility === 'shared_group';
  }

  canEditNote(note, currentUser) {
    if (!currentUser || !note) return false;
    if (currentUser.role === 'admin') return true;
    return note.owner_email === currentUser.email;
  }

  listNotes({ currentUser, q = '', sort = 'updated_at', order = null, scope = 'mine', limit = 20, offset = 0 }) {
    if (!currentUser) {
      return { items: [], total: 0, has_more: false };
    }

    const adminAll = currentUser.role === 'admin' && scope === 'all';
    const normQuery = normalizeSearch(q.trim());

    let filtered = this.notes.filter((note) => {
      if (!this.canViewNote(note, currentUser, adminAll)) {
        return false;
      }
      if (scope === 'only_mine' && note.owner_email !== currentUser.email) {
        return false;
      }
      if (scope === 'shared_group' && note.visibility !== 'shared_group') {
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

  getNoteById(id, currentUser, adminScopeAll = true) {
    const numId = Number(id);
    const note = this.notes.find((n) => n.id === numId);
    if (!note) return null;
    if (!this.canViewNote(note, currentUser, adminScopeAll)) return null;
    return { ...note };
  }

  getPublicNoteByToken(token) {
    if (!token) return null;
    const note = this.notes.find((n) => n.share_enabled && n.share_token === token);
    return note ? { ...note } : null;
  }

  validateInput(payload) {
    const fields = {};
    const title = String(payload.title ?? '').trim();
    const content = String(payload.content ?? '');
    const color = String(payload.color ?? 'default');
    const visibility = String(payload.visibility ?? 'private');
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

    if (visibility !== 'private' && visibility !== 'shared_group') {
      fields.visibility = 'Недопустимый режим доступа';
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
        visibility,
        share_enabled: Boolean(payload.share_enabled),
        share_token: payload.share_token || null,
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
    const shareToken = data.share_enabled ? (data.share_token || generateShareToken(8)) : null;

    const created = {
      id: this.nextId++,
      owner_email: currentUser.email,
      title: data.title,
      content: data.content,
      color: data.color,
      visibility: data.visibility,
      share_enabled: data.share_enabled,
      share_token: shareToken,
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
    if (!this.canEditNote(existing, currentUser)) {
      return { ok: false, error: 'Нет прав на редактирование этой заметки' };
    }

    const check = this.validateInput(payload);
    if (!check.valid) {
      return { ok: false, fields: check.fields };
    }

    const now = new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');
    const data = check.normalized;
    let shareToken = existing.share_token;

    if (data.share_enabled && !shareToken) {
      shareToken = data.share_token || generateShareToken(8);
    } else if (data.share_enabled && data.share_token) {
      shareToken = data.share_token;
    }

    const updated = {
      ...existing,
      title: data.title,
      content: data.content,
      color: data.color,
      visibility: data.visibility,
      share_enabled: data.share_enabled,
      share_token: shareToken,
      external_url: data.external_url,
      updated_at: now
    };

    this.notes[idx] = updated;
    return { ok: true, note: { ...updated } };
  }

  regenerateShareToken(id, currentUser) {
    const numId = Number(id);
    const idx = this.notes.findIndex((n) => n.id === numId);
    if (idx === -1) return null;
    if (!this.canEditNote(this.notes[idx], currentUser)) return null;

    const newToken = generateShareToken(8);
    this.notes[idx] = {
      ...this.notes[idx],
      share_enabled: true,
      share_token: newToken,
      updated_at: new Date().toISOString().replace(/\.\d{3}Z$/, 'Z')
    };
    return { ...this.notes[idx] };
  }

  deleteNote(id, currentUser) {
    const numId = Number(id);
    const idx = this.notes.findIndex((n) => n.id === numId);
    if (idx === -1) return { ok: false, error: 'Заметка не найдена' };
    if (!this.canEditNote(this.notes[idx], currentUser)) {
      return { ok: false, error: 'Нет прав на удаление этой заметки' };
    }
    this.notes.splice(idx, 1);
    return { ok: true };
  }
}
