import {
  formatRelativeDate,
  formatEditorDate,
  formatFullDate,
  makeExcerpt
} from './format.js';
import { NotesApi } from './notesApi.js';

const { createApp, reactive, computed, watch, onMounted, onBeforeUnmount, nextTick } = window.Vue;

const palette = JSON.parse(document.getElementById('note-colors').textContent);
const colorsByKey = new Map(palette.map(({ key, hex }) => [key, hex]));
const service = new NotesApi(colorsByKey);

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

function getSafeExternalUrl(value) {
  if (typeof value !== 'string') return null;
  const url = value.trim();
  if (!url) return null;

  try {
    const { protocol } = new URL(url);
    return protocol === 'http:' || protocol === 'https:' ? url : null;
  } catch {
    return null;
  }
}

const app = createApp({
  setup() {
    const state = reactive({
      ready: false,
      loadError: '',
      demoMode: false,
      users: [],
      currentUser: null,
      showWelcome: true,
      signedOut: false,
      notesLoading: false,
      noteRequestPending: false,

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
      authEmail: '',
      authPassword: '',
      authError: '',
      authErrorField: '',
      authPending: false,

      // Модалка подтверждения
      confirm: {
        title: 'Подтверждение',
        message: '',
        confirmLabel: 'Продолжить',
        saveLabel: '',
        danger: false
      }
    });

    let searchTimer = null;
    let observer = null;
    let pendingConfirm = null;
    let authTrigger = null;
    let activeHash = window.location.hash;
    const showNotes = computed(() => Boolean(state.currentUser) && !state.showWelcome);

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

    const safeExternalUrl = computed(() => getSafeExternalUrl(state.draft.external_url));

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
      if (pendingConfirm) return Promise.resolve('cancel');
      const modalEl = document.getElementById('confirm-modal');
      if (!modalEl || !window.UIkit?.modal) {
        return Promise.resolve(window.confirm(message) ? 'confirm' : 'cancel');
      }

      state.confirm = {
        title: options.title || 'Подтверждение',
        message,
        confirmLabel: options.confirmLabel || 'Продолжить',
        saveLabel: options.saveLabel || '',
        danger: Boolean(options.danger)
      };

      return new Promise((resolve) => {
        pendingConfirm = { resolve, choice: 'cancel', trigger: document.activeElement };
        window.UIkit.modal(modalEl).show();
      });
    }

    function resolveConfirm(choice) {
      if (!pendingConfirm) return;
      pendingConfirm.choice = choice;
      window.UIkit.modal('#confirm-modal').hide();
    }

    function onConfirmModalHidden() {
      if (!pendingConfirm) return;
      const { resolve, choice, trigger } = pendingConfirm;
      pendingConfirm = null;
      queueMicrotask(() => {
        trigger?.focus({ preventScroll: true });
        resolve(choice);
      });
    }

    async function guardUnsaved(saveLabel, confirmLabel = 'Без сохранения') {
      if (state.noteRequestPending || state.notesLoading) return false;
      if (!isDirty.value) return true;
      const choice = await confirmModal('Сохранить изменения перед тем, как продолжить?', {
        title: 'Несохранённые изменения',
        confirmLabel,
        saveLabel
      });
      if (choice === 'save') {
        const saved = await saveNote({ updateHash: false });
        if (!saved) {
          await nextTick();
          document.querySelector('.note-editor [aria-invalid="true"]')?.focus();
        }
        return saved;
      }
      return choice === 'confirm';
    }

    // Цвет карточки в списке: для активной заметки сразу показываем цвет из редактора
    function getCardColor(note) {
      const key = !state.isCreating && state.selectedId === note.id ? state.draft.color : note.color;
      return colorsByKey.get(key) ?? colorsByKey.get('default');
    }

    function refreshList(resetLimit = false) {
      if (resetLimit) state.pageLimit = 20;
      const res = service.listNotes({
        q: state.searchQuery,
        sort: state.sort,
        order: state.order,
        limit: state.pageLimit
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

    function setHash(hash, { replace = false } = {}) {
      activeHash = hash;
      if (window.location.hash === hash) return;
      const url = window.location.pathname + window.location.search + hash;
      if (replace) window.history.replaceState(null, '', url);
      else window.history.pushState(null, '', url);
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
      if (!(await guardUnsaved('Сохранить и открыть'))) return;
      const fresh = service.getNoteById(note.id);
      if (fresh) {
        openNoteIntoDraft(fresh);
      }
    }

    async function startNewNote() {
      if (!(await guardUnsaved('Сохранить и создать'))) return;
      openNewDraft();
    }

    function openNewDraft({ updateHash = true } = {}) {
      state.isCreating = true;
      state.selectedId = null;
      const d = emptyDraft();
      d.owner_email = state.currentUser?.email || '';
      state.draft = d;
      state.savedSnapshot = JSON.stringify(d);
      state.fieldErrors = {};
      state.mobileView = 'editor';
      if (updateHash) setHash('#/new');
      nextTick(() => {
        const el = document.getElementById('note-title-input');
        if (el) el.focus();
      });
    }

    async function backToListMobile() {
      if (!(await guardUnsaved('Сохранить и вернуться'))) return;
      setHash('#/');
      openNotesList();
    }

    function clearEditor() {
      state.selectedId = null;
      state.isCreating = false;
      state.draft = emptyDraft();
      state.savedSnapshot = JSON.stringify(state.draft);
      state.fieldErrors = {};
      state.mobileView = 'list';
    }

    function openNotesList() {
      clearEditor();
      if (window.innerWidth >= 960 && state.notes.length > 0) {
        openNoteIntoDraft(state.notes[0], { updateHash: false });
      }
    }

    async function saveNote({ updateHash = true } = {}) {
      if (!showNotes.value || state.noteRequestPending) return false;
      state.fieldErrors = {};

      const validation = service.validateInput(state.draft);
      if (!validation.valid) {
        state.fieldErrors = validation.fields;
        notify('Проверьте заполнение полей', 'warning');
        return false;
      }

      const creating = state.isCreating;
      state.noteRequestPending = true;
      try {
        const note = creating
          ? await service.createNote(validation.normalized)
          : await service.updateNote(state.selectedId, validation.normalized);
        openNoteIntoDraft(note, { updateHash: creating && updateHash });
        refreshList(false);
        notify(creating ? 'Заметка создана' : 'Заметка сохранена', 'success');
        return true;
      } catch (err) {
        notify(err instanceof TypeError ? 'Не удалось сохранить заметку.' : err.message, 'danger');
        return false;
      } finally {
        state.noteRequestPending = false;
      }
    }

    async function deleteActiveNote(targetNote = null) {
      if (state.noteRequestPending) return;
      const id = targetNote ? targetNote.id : state.selectedId;
      const title = targetNote ? targetNote.title : state.draft.title;
      if (!id && state.isCreating) {
        if (!(await guardUnsaved('Сохранить и закрыть'))) return;
        setHash('#/');
        openNotesList();
        return;
      }
      if (!id) return;

      const confirmed = await confirmModal(`Удалить заметку «${title || 'Без названия'}»?`, {
        title: 'Удаление заметки',
        confirmLabel: 'Удалить',
        danger: true
      });
      if (confirmed !== 'confirm' || state.noteRequestPending) return;

      state.noteRequestPending = true;
      try {
        await service.deleteNote(id);
      } catch (err) {
        notify(err instanceof TypeError ? 'Не удалось удалить заметку.' : err.message, 'danger');
        return;
      } finally {
        state.noteRequestPending = false;
      }

      notify('Заметка удалена', 'primary');
      refreshList(false);

      if (state.selectedId === id) {
        setHash('#/');
        openNotesList();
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

    async function showNotesView() {
      if (!state.currentUser || state.notesLoading || state.noteRequestPending) return;
      state.notesLoading = true;
      try {
        await service.load();
        state.showWelcome = false;
        refreshList(true);
        applyNotesRoute(window.location.hash);
      } catch (err) {
        if (err.status === 401) {
          state.currentUser = null;
          showWelcomeView();
        }
        notify(err instanceof TypeError ? 'Не удалось загрузить заметки.' : err.message, 'danger');
      } finally {
        state.notesLoading = false;
      }
    }

    function openAuthModal(event) {
      state.authError = '';
      state.authErrorField = '';
      state.authEmail = state.demoMode ? 'user@example.com' : '';
      state.authPassword = '';
      if (window.UIkit && window.UIkit.modal) {
        authTrigger = event.currentTarget;
        window.UIkit.modal('#auth-modal').show();
      }
    }

    function onAuthModalHidden() {
      const target = showNotes.value
        ? document.querySelector(window.innerWidth >= 960 ? '.app-header input[type="search"]' : '.mobile-list-header input[type="search"]')
        : authTrigger;
      authTrigger = null;
      queueMicrotask(() => target?.focus({ preventScroll: true }));
    }

    function showWelcomeView() {
      state.showWelcome = true;
      clearEditor();
      setHash('', { replace: true });
      nextTick(() => document.getElementById('welcome-title')?.focus());
    }

    async function goHome() {
      if (!(await guardUnsaved('Сохранить и перейти на главную'))) return;
      state.signedOut = false;
      showWelcomeView();
    }

    async function logout() {
      if (!(await guardUnsaved('Сохранить и выйти', 'Выйти без сохранения'))) return;
      if (state.noteRequestPending) return;
      state.noteRequestPending = true;
      try {
        const response = await fetch('/logout', {
          method: 'POST',
          headers: { 'Accept': 'application/json' }
        });
        if (!response.ok || (await response.json())?.ok !== true) {
          throw new Error('Сервер не подтвердил выход');
        }
      } catch (err) {
        console.error('Ошибка выхода:', err);
        notify('Не удалось выйти. Попробуйте ещё раз.', 'danger');
        return;
      } finally {
        state.noteRequestPending = false;
      }
      clearTimeout(searchTimer);
      service.reset();
      state.currentUser = null;
      state.searchInput = '';
      state.searchQuery = '';
      state.notes = [];
      state.total = 0;
      state.hasMore = false;
      state.signedOut = true;
      showWelcomeView();
    }

    async function submitAuthForm() {
      if (state.authPending) return;
      state.authError = '';
      state.authErrorField = '';

      const email = state.authEmail.trim();
      const password = state.authPassword;

      if (!email) {
        state.authError = 'Введите адрес электронной почты';
        state.authErrorField = 'email';
        document.getElementById('auth-email')?.focus();
        return;
      }

      if (!password) {
        state.authError = 'Введите пароль';
        state.authErrorField = 'password';
        document.getElementById('auth-pass')?.focus();
        return;
      }

      state.authPending = true;
      try {
        const response = await fetch('/login', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
          },
          body: JSON.stringify({ email, password })
        });

        const data = await response.json().catch(() => null);

        if (!response.ok) {
          state.authError = data?.error || 'Ошибка входа. Проверьте введённые данные.';
          state.authErrorField = data?.field || 'email';
          if (state.authErrorField === 'password') {
            document.getElementById('auth-pass')?.focus();
          } else {
            document.getElementById('auth-email')?.focus();
          }
          return;
        }

        const user = data?.user;
        if (!user) throw new Error('Сервер не подтвердил вход');
        state.currentUser = user;
        state.signedOut = false;
        await showNotesView();
        if (window.UIkit && window.UIkit.modal) {
          window.UIkit.modal('#auth-modal').hide();
        }
        if (state.currentUser) notify(`Добро пожаловать, ${user.name}`, 'success');
      } catch (err) {
        state.authError = 'Не удалось связаться с сервером. Попробуйте позже.';
        state.authErrorField = 'email';
      } finally {
        state.authPending = false;
      }
    }

    function fillDemoUser(user) {
      state.authEmail = user.email;
      state.authPassword = user.password_hint || 'demo123';
      state.authError = '';
      state.authErrorField = '';
    }

    function applyNotesRoute(hash) {
      activeHash = hash;
      if (hash === '#/new') {
        openNewDraft({ updateHash: false });
        return;
      }

      const match = hash.match(/^#\/n\/(-?\d+)$/);
      if (match) {
        const id = Number(match[1]);
        const note = service.getNoteById(id);
        if (note) {
          openNoteIntoDraft(note, { updateHash: false });
          return;
        }
      }

      openNotesList();
    }

    async function applyHashRoute() {
      if (!showNotes.value || pendingConfirm) return;
      const hash = window.location.hash;
      if (hash === activeHash) return;
      if (await guardUnsaved('Сохранить и перейти')) {
        applyNotesRoute(window.location.hash);
      } else {
        setHash(activeHash, { replace: true });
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
        if (showNotes.value && !pendingConfirm && (state.selectedId || state.isCreating)) {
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
        window.UIkit.util.on('#auth-modal', 'hidden', onAuthModalHidden);
      }

      try {
        const sessionEl = document.getElementById('initial-session');
        if (sessionEl) {
          try {
            const initial = JSON.parse(sessionEl.textContent || '{}');
            if (typeof initial.demoMode === 'boolean') {
              state.demoMode = initial.demoMode;
            }
            if (initial.user && typeof initial.user === 'object') {
              state.currentUser = initial.user;
            }
          } catch (e) {
            console.error('Ошибка разбора initial-session:', e);
          }
        }

        if (state.demoMode) {
          const response = await fetch('/assets/data/users.json', { cache: 'no-store' });
          if (!response.ok) throw new Error('Не удалось загрузить список демо-пользователей.');
          state.users = await response.json();
        }

        state.ready = true;
        if (state.currentUser) await showNotesView();
      } catch (err) {
        state.loadError = err.message || 'Ошибка загрузки';
      }
    });

    watch(
      showNotes,
      attachListObserver
    );

    onBeforeUnmount(() => {
      clearTimeout(searchTimer);
      window.removeEventListener('keydown', handleKeydown);
      window.removeEventListener('beforeunload', handleBeforeUnload);
      window.removeEventListener('hashchange', applyHashRoute);
      if (observer) observer.disconnect();
    });

    return {
      palette,
      state,
      showNotes,
      isDirty,
      editorStatusText,
      safeExternalUrl,
      getSafeExternalUrl,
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
      goHome,
      showNotesView,
      logout,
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
