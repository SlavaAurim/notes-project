import {
  PALETTE,
  formatRelativeDate,
  formatEditorDate,
  formatFullDate,
  makeExcerpt
} from './format.js';
import { MockNotesService } from './mockService.js';

const { createApp, reactive, computed, watch, onMounted, onBeforeUnmount, nextTick } = window.Vue;

const service = new MockNotesService();

function emptyDraft() {
  return {
    id: null,
    owner_email: '',
    title: '',
    content: '',
    color: 'default',
    external_url: '',
    created_at: null,
    updated_at: null
  };
}

function noteToDraft(note) {
  return {
    id: note.id,
    owner_email: note.owner_email,
    title: note.title || '',
    content: note.content || '',
    color: note.color || 'default',
    external_url: note.external_url || '',
    created_at: note.created_at || null,
    updated_at: note.updated_at || null
  };
}

const app = createApp({
  setup() {
    const state = reactive({
      ready: false,
      loadError: '',
      users: [],
      currentUser: null,

      // Поиск, сортировка и список
      searchInput: '',
      searchQuery: '',
      sort: 'updated_at',
      order: 'desc',
      pageLimit: 20,
      notes: [],
      total: 0,
      hasMore: false,

      // Текущий экран и редактор
      mobileView: 'list', // 'list' | 'editor'
      selectedId: null,
      isCreating: false,
      draft: emptyDraft(),
      savedSnapshot: JSON.stringify(emptyDraft()),
      fieldErrors: {},

      // Модалка входа
      authEmail: 'user@example.com',
      authPassword: '',
      authError: '',

      // Модалка подтверждения
      confirm: {
        title: 'Подтверждение',
        message: '',
        confirmLabel: 'Продолжить',
        cancelLabel: 'Отмена',
        danger: false
      }
    });

    let searchTimer = null;
    let observer = null;
    let confirmResolver = null;

    function attachListObserver() {
      if (observer) {
        observer.disconnect();
        observer = null;
      }
      nextTick(() => {
        const sentinelEl = document.getElementById('note-list-sentinel');
        if (sentinelEl && 'IntersectionObserver' in window) {
          observer = new IntersectionObserver(
            (entries) => {
              if (entries.some((entry) => entry.isIntersecting)) {
                loadMoreNotes();
              }
            },
            { rootMargin: '250px' }
          );
          observer.observe(sentinelEl);
        }
      });
    }

    const isDirty = computed(() => {
      if (!state.selectedId && !state.isCreating) return false;
      const comparable = {
        ...state.draft,
        external_url: state.draft.external_url || ''
      };
      return JSON.stringify(comparable) !== state.savedSnapshot;
    });

    const editorStatusText = computed(() => {
      if (state.isCreating) return 'Новая заметка';
      return formatEditorDate(state.draft.updated_at);
    });

    const safeExternalUrl = computed(() => {
      const raw = (state.draft.external_url || '').trim();
      if (!raw) return null;
      try {
        const u = new URL(raw);
        if (u.protocol === 'http:' || u.protocol === 'https:') return raw;
      } catch (_) {
        return null;
      }
      return null;
    });

    const countLabel = computed(() => {
      if (state.searchQuery) return `Найдено · ${state.total}`;
      return `Все заметки · ${state.total}`;
    });

    const TOAST_ICONS = {
      success:
        '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>',
      primary:
        '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>',
      warning:
        '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>',
      danger:
        '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></svg>'
    };

    function escapeHtml(text) {
      return String(text || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    function notify(message, status = 'primary') {
      if (window.UIkit && window.UIkit.notification) {
        const icon = TOAST_ICONS[status] || TOAST_ICONS.primary;
        const html = `<span class="app-toast__inner"><span class="app-toast__icon" aria-hidden="true">${icon}</span><span class="app-toast__text">${escapeHtml(message)}</span></span>`;
        window.UIkit.notification({
          message: html,
          status,
          pos: 'bottom-center',
          timeout: 2600
        });
      }
    }

    function confirmModal(message, options = {}) {
      if (!window.UIkit || !window.UIkit.modal) {
        return Promise.resolve(window.confirm(message));
      }

      if (confirmResolver) {
        confirmResolver(false);
        confirmResolver = null;
      }

      state.confirm = {
        title: options.title || 'Подтверждение',
        message,
        confirmLabel: options.confirmLabel || 'Продолжить',
        cancelLabel: options.cancelLabel || 'Отмена',
        danger: Boolean(options.danger)
      };

      return new Promise((resolve) => {
        confirmResolver = resolve;
        const modalEl = document.getElementById('confirm-modal');
        if (!modalEl) {
          confirmResolver = null;
          resolve(window.confirm(message));
          return;
        }
        window.UIkit.modal(modalEl).show();
      });
    }

    function resolveConfirm(accepted) {
      const resolver = confirmResolver;
      confirmResolver = null;
      const modalEl = document.getElementById('confirm-modal');
      if (modalEl && window.UIkit && window.UIkit.modal) {
        window.UIkit.modal(modalEl).hide();
      }
      if (resolver) {
        resolver(accepted);
      }
    }

    function onConfirmModalHidden() {
      if (confirmResolver) {
        const resolver = confirmResolver;
        confirmResolver = null;
        resolver(false);
      }
    }

    async function guardUnsaved() {
      if (!isDirty.value) return true;
      return confirmModal('Есть несохранённые изменения. Закрыть без сохранения?', {
        title: 'Несохранённые изменения',
        confirmLabel: 'Закрыть'
      });
    }

    // Цвет карточки в списке: для активной заметки сразу показываем цвет из редактора
    function getCardColor(note) {
      if (!state.isCreating && state.selectedId === note.id) {
        return state.draft.color || 'default';
      }
      return note.color || 'default';
    }

    function refreshList(resetLimit = false) {
      if (resetLimit) state.pageLimit = 20;
      const res = service.listNotes({
        currentUser: state.currentUser,
        q: state.searchQuery,
        sort: state.sort,
        order: state.order,
        limit: state.pageLimit,
        offset: 0
      });
      state.notes = res.items;
      state.total = res.total;
      state.hasMore = res.has_more;
    }

    function loadMoreNotes() {
      if (!state.hasMore) return;
      state.pageLimit += 20;
      refreshList(false);
    }

    function setHash(hash) {
      if (window.location.hash !== hash) {
        window.location.hash = hash;
      }
    }

    function openNoteIntoDraft(note, { updateHash = true } = {}) {
      state.isCreating = false;
      state.selectedId = note.id;
      const d = noteToDraft(note);
      state.draft = d;
      state.savedSnapshot = JSON.stringify(d);
      state.fieldErrors = {};
      state.mobileView = 'editor';
      if (updateHash) {
        setHash(`#/n/${note.id}`);
      }
    }

    async function selectNote(note) {
      if (!state.isCreating && state.selectedId === note.id && state.mobileView === 'editor') {
        return;
      }
      if (!(await guardUnsaved())) return;
      const fresh = service.getNoteById(note.id, state.currentUser);
      if (fresh) {
        openNoteIntoDraft(fresh);
      }
    }

    async function startNewNote() {
      if (!(await guardUnsaved())) return;
      state.isCreating = true;
      state.selectedId = null;
      const d = emptyDraft();
      d.owner_email = state.currentUser?.email || '';
      state.draft = d;
      state.savedSnapshot = JSON.stringify(d);
      state.fieldErrors = {};
      state.mobileView = 'editor';
      setHash('#/new');
      nextTick(() => {
        const el = document.getElementById('note-title-input');
        if (el) el.focus();
      });
    }

    async function backToListMobile() {
      if (!(await guardUnsaved())) return;
      state.mobileView = 'list';
      setHash('#/');
    }

    function saveNote() {
      if (!state.currentUser) return;
      state.fieldErrors = {};

      if (state.isCreating) {
        const res = service.createNote(state.draft, state.currentUser);
        if (!res.ok) {
          state.fieldErrors = res.fields || {};
          notify('Проверьте заполнение полей', 'warning');
          return;
        }
        refreshList(false);
        openNoteIntoDraft(res.note);
        notify('Заметка создана', 'success');
        return;
      }

      const res = service.updateNote(state.selectedId, state.draft, state.currentUser);
      if (!res.ok) {
        if (res.fields) {
          state.fieldErrors = res.fields;
          notify('Проверьте заполнение полей', 'warning');
        } else {
          notify(res.error || 'Ошибка сохранения', 'danger');
        }
        return;
      }

      const d = noteToDraft(res.note);
      state.draft = d;
      state.savedSnapshot = JSON.stringify(d);
      refreshList(false);
      notify('Заметка сохранена', 'success');
    }

    async function deleteActiveNote(targetNote = null) {
      const id = targetNote ? targetNote.id : state.selectedId;
      const title = targetNote ? targetNote.title : state.draft.title;
      if (!id && state.isCreating) {
        state.isCreating = false;
        state.mobileView = 'list';
        if (state.notes.length > 0 && window.innerWidth >= 960) {
          openNoteIntoDraft(state.notes[0]);
        } else {
          state.draft = emptyDraft();
          state.savedSnapshot = JSON.stringify(emptyDraft());
          setHash('#/');
        }
        return;
      }
      if (!id) return;

      const confirmed = await confirmModal(`Удалить заметку «${title || 'Без названия'}»?`, {
        title: 'Удаление заметки',
        confirmLabel: 'Удалить',
        danger: true
      });
      if (!confirmed) return;

      const res = service.deleteNote(id, state.currentUser);
      if (!res.ok) {
        notify(res.error || 'Не удалось удалить заметку', 'danger');
        return;
      }

      notify('Заметка удалена', 'primary');
      refreshList(false);

      if (state.selectedId === id) {
        state.selectedId = null;
        state.isCreating = false;
        if (window.innerWidth >= 960 && state.notes.length > 0) {
          openNoteIntoDraft(state.notes[0]);
        } else {
          state.draft = emptyDraft();
          state.savedSnapshot = JSON.stringify(emptyDraft());
          state.mobileView = 'list';
          setHash('#/');
        }
      }
    }

    function setSort(sortField) {
      if (state.sort === sortField) {
        state.order = state.order === 'asc' ? 'desc' : 'asc';
      } else {
        state.sort = sortField;
        state.order = sortField === 'title' ? 'asc' : 'desc';
      }
      refreshList(true);
    }

    function applyLoginUser(user) {
      state.currentUser = { ...user };
      refreshList(true);
      if (window.innerWidth >= 960) {
        const currentStillVisible = state.notes.find((n) => n.id === state.selectedId);
        if (currentStillVisible) {
          openNoteIntoDraft(currentStillVisible, { updateHash: false });
        } else if (state.notes.length > 0) {
          openNoteIntoDraft(state.notes[0]);
        } else {
          state.selectedId = null;
          state.draft = emptyDraft();
          state.savedSnapshot = JSON.stringify(emptyDraft());
        }
      } else {
        state.mobileView = 'list';
      }
    }

    function openAuthModal() {
      state.authError = '';
      state.authEmail = state.currentUser?.email || 'user@example.com';
      state.authPassword = '';
      if (window.UIkit && window.UIkit.modal) {
        window.UIkit.modal('#auth-modal').show();
      }
    }

    function logoutToModal() {
      clearTimeout(searchTimer);
      state.currentUser = null;
      state.searchInput = '';
      state.searchQuery = '';
      state.notes = [];
      state.total = 0;
      state.selectedId = null;
      state.isCreating = false;
      state.draft = emptyDraft();
      state.savedSnapshot = JSON.stringify(emptyDraft());
      openAuthModal();
    }

    function submitAuthForm() {
      state.authError = '';
      const user = service.findUserByEmail(state.authEmail);
      if (!user) {
        state.authError = 'Пользователь с таким email не найден';
        return;
      }
      if (!state.authPassword.trim()) {
        state.authError = 'Введите пароль (для демо подойдёт подсказка ниже)';
        return;
      }
      applyLoginUser(user);
      if (window.UIkit && window.UIkit.modal) {
        window.UIkit.modal('#auth-modal').hide();
      }
      notify(`Добро пожаловать, ${user.name}`, 'success');
    }

    function fillDemoUser(user) {
      state.authEmail = user.email;
      state.authPassword = user.password_hint || 'demo123';
      state.authError = '';
    }

    function applyHashRoute() {
      if (!state.currentUser) return;

      const hash = window.location.hash || '#/';

      if (hash === '#/new') {
        if (!state.isCreating) startNewNote();
        return;
      }

      const match = hash.match(/^#\/n\/(\d+)$/);
      if (match) {
        const id = Number(match[1]);
        const note = service.getNoteById(id, state.currentUser);
        if (note) {
          openNoteIntoDraft(note, { updateHash: false });
        } else {
          state.mobileView = 'list';
        }
        return;
      }

      state.mobileView = 'list';
      if (window.innerWidth >= 960 && !state.selectedId && !state.isCreating && state.notes.length > 0) {
        openNoteIntoDraft(state.notes[0], { updateHash: false });
      }
    }

    watch(
      () => state.searchInput,
      (val) => {
        clearTimeout(searchTimer);
        if (!state.currentUser) return;
        searchTimer = setTimeout(() => {
          state.searchQuery = val;
          refreshList(true);
        }, 250);
      }
    );

    function handleKeydown(e) {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's') {
        if (state.currentUser && (state.selectedId || state.isCreating)) {
          e.preventDefault();
          saveNote();
        }
      }
    }

    function handleBeforeUnload(e) {
      if (isDirty.value) {
        e.preventDefault();
        e.returnValue = '';
      }
    }

    onMounted(async () => {
      window.addEventListener('keydown', handleKeydown);
      window.addEventListener('beforeunload', handleBeforeUnload);
      window.addEventListener('hashchange', applyHashRoute);
      if (window.UIkit && window.UIkit.util) {
        window.UIkit.util.on('#confirm-modal', 'hidden', onConfirmModalHidden);
      }

      try {
        await service.init();
        state.users = service.getUsers();
        const defaultUser = state.users[0] || {
          email: 'user@example.com',
          name: 'Вячеслав',
          role: 'user'
        };
        state.currentUser = { ...defaultUser };
        refreshList(true);
        state.ready = true;
        applyHashRoute();
        attachListObserver();
      } catch (err) {
        state.loadError = err.message || 'Ошибка загрузки';
      }
    });

    watch(
      () => Boolean(state.currentUser),
      (loggedIn) => {
        if (state.ready && loggedIn) {
          attachListObserver();
        }
      }
    );

    onBeforeUnmount(() => {
      clearTimeout(searchTimer);
      window.removeEventListener('keydown', handleKeydown);
      window.removeEventListener('beforeunload', handleBeforeUnload);
      window.removeEventListener('hashchange', applyHashRoute);
      if (observer) observer.disconnect();
    });

    return {
      PALETTE,
      state,
      isDirty,
      editorStatusText,
      safeExternalUrl,
      countLabel,
      formatRelativeDate,
      formatEditorDate,
      formatFullDate,
      makeExcerpt,
      getCardColor,
      selectNote,
      startNewNote,
      backToListMobile,
      saveNote,
      deleteActiveNote,
      setSort,
      resolveConfirm,
      openAuthModal,
      logoutToModal,
      submitAuthForm,
      fillDemoUser,
      clearSearch: () => {
        state.searchInput = '';
        state.searchQuery = '';
        refreshList(true);
      }
    };
  }
});

app.config.compilerOptions.delimiters = ['[[', ']]'];
app.mount('#app');
