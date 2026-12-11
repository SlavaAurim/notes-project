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
const notesPath = '/notes';

function notePath(id) {
  return `${notesPath}/${id}`;
}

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
      listError: '',
      nextOffset: 0,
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
    let listVersion = 0;
    let routeVersion = 0;
    let pendingConfirm = null;
    let authTrigger = null;
    let activePath = window.location.pathname;
    const showNotes = computed(() => Boolean(state.currentUser) && !state.showWelcome);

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
      if (state.noteRequestPending) return false;
      if (!isDirty.value) return true;
      const choice = await confirmModal('Сохранить изменения перед тем, как продолжить?', {
        title: 'Несохранённые изменения',
        confirmLabel,
        saveLabel
      });
      if (choice === 'save') {
        const saved = await saveNote({ updatePath: false });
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

    async function fetchPage(offset, version) {
      state.notesLoading = true;
      state.listError = '';
      try {
        const page = await service.listNotes({
          q: state.searchQuery, sort: state.sort, order: state.order, offset
        });
        if (version !== listVersion) return;
        if (offset === 0) {
          state.notes = page.items;
        } else {
          const loaded = new Set(state.notes.map(note => note.id));
          state.notes.push(...page.items.filter(note => !loaded.has(note.id)));
        }
        state.nextOffset = offset + page.items.length;
        state.hasMore = page.has_more;
        state.total = page.total;
      } catch (err) {
        if (version !== listVersion) return;
        state.listError = err instanceof TypeError ? 'Не удалось загрузить список заметок.' : err.message;
      } finally {
        if (version === listVersion) state.notesLoading = false;
      }
    }

    function refreshList(clear = true) {
      state.hasMore = false;
      state.nextOffset = 0;
      if (clear) {
        state.notes = [];
        state.total = 0;
      }
      return fetchPage(0, ++listVersion);
    }

    function loadMoreNotes() {
      if (showNotes.value && !state.notesLoading && (state.hasMore || state.listError)) {
        return fetchPage(state.nextOffset, listVersion);
      }
    }

    function setPath(path, { replace = false } = {}) {
      ++routeVersion;
      activePath = path;
      if (window.location.pathname === path && !window.location.hash) return;
      const url = path + window.location.search;
      if (replace) window.history.replaceState(null, '', url);
      else window.history.pushState(null, '', url);
    }

    function migrateLegacyLink() {
      const { pathname, hash } = window.location;
      if (pathname !== '/' && !/^\/notes\/?$/.test(pathname)) return;
      const note = hash.match(/^#\/n\/([1-9]\d*)$/);
      if (note) setPath(notePath(note[1]), { replace: true });
      else if (hash === '#/new') setPath(`${notesPath}/new`, { replace: true });
      else if (hash === '#/') setPath(notesPath, { replace: true });
    }

    function openNoteIntoDraft(note, { updatePath = true } = {}) {
      state.isCreating = false;
      state.selectedId = note.id;
      const d = noteToDraft(note);
      state.draft = d;
      state.savedSnapshot = JSON.stringify(d);
      state.fieldErrors = {};
      state.mobileView = 'editor';
      if (updatePath) setPath(notePath(note.id));
    }

    async function selectNote(note) {
      if (!state.isCreating && state.selectedId === note.id && state.mobileView === 'editor') {
        if (activePath !== notePath(note.id)) setPath(notePath(note.id));
        return;
      }
      if (!(await guardUnsaved('Сохранить и открыть'))) return;
      openNoteIntoDraft(note);
    }

    async function startNewNote() {
      if (!(await guardUnsaved('Сохранить и создать'))) return;
      openNewDraft();
    }

    function openNewDraft({ updatePath = true } = {}) {
      state.isCreating = true;
      state.selectedId = null;
      const d = emptyDraft();
      d.owner_email = state.currentUser?.email || '';
      state.draft = d;
      state.savedSnapshot = JSON.stringify(d);
      state.fieldErrors = {};
      state.mobileView = 'editor';
      if (updatePath) setPath(`${notesPath}/new`);
      nextTick(() => {
        const el = document.getElementById('note-title-input');
        if (el) el.focus();
      });
    }

    async function backToListMobile() {
      if (!(await guardUnsaved('Сохранить и вернуться'))) return;
      setPath(notesPath);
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
        openNoteIntoDraft(state.notes[0], { updatePath: false });
      }
    }

    async function saveNote({ updatePath = true } = {}) {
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
        if (creating && updatePath) setPath(notePath(note.id), { replace: true });
        openNoteIntoDraft(note, { updatePath: false });
        refreshList(false);
        notify(creating ? 'Заметка создана' : 'Заметка сохранена', 'success');
        return true;
      } catch (err) {
        state.fieldErrors = err.fields || {};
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
        setPath(notesPath);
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

      state.notes = state.notes.filter(note => note.id !== id);
      notify('Заметка удалена', 'primary');
      refreshList(false);

      if (state.selectedId === id) {
        setPath(notesPath, { replace: true });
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

    function showNotesView() {
      if (!state.currentUser || showNotes.value) return;
      state.showWelcome = false;
      if (window.location.pathname === '/') setPath(notesPath, { replace: true });
      const path = window.location.pathname;
      const version = routeVersion;
      const loadingList = refreshList();
      if (/^\/notes\/?$/.test(path)) {
        // При входе в список десктопный редактор может сразу показать первую карточку.
        loadingList.then(() => {
          if (version === routeVersion && showNotes.value) applyNotesRoute(path);
        });
      } else {
        applyNotesRoute(path);
      }
    }

    function openAuthModal(event) {
      state.authError = '';
      state.authErrorField = '';
      state.authEmail = '';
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
      ++listVersion;
      state.notesLoading = false;
      state.showWelcome = true;
      clearEditor();
      nextTick(() => document.getElementById('welcome-title')?.focus());
    }

    async function goHome() {
      if (!(await guardUnsaved('Сохранить и перейти на главную'))) return;
      state.signedOut = false;
      setPath('/');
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
      state.currentUser = null;
      state.searchInput = '';
      state.searchQuery = '';
      state.notes = [];
      state.total = 0;
      state.hasMore = false;
      state.signedOut = true;
      setPath('/', { replace: true });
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
        showNotesView();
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
      state.authPassword = 'demo5555555';
      state.authError = '';
      state.authErrorField = '';
    }

    async function applyNotesRoute(path) {
      const version = ++routeVersion;
      activePath = path;
      if (path === `${notesPath}/new` || path === `${notesPath}/new/`) {
        openNewDraft({ updatePath: false });
        return;
      }

      const match = path.match(/^\/notes\/([1-9]\d*)\/?$/);
      if (match) {
        const id = Number(match[1]);
        try {
          if (!Number.isSafeInteger(id)) {
            const error = new Error('Заметка не найдена.');
            error.status = 404;
            throw error;
          }
          let note = state.notes.find(item => item.id === id);
          if (!note) {
            clearEditor();
            note = await service.getNoteById(id);
          }
          if (version === routeVersion) openNoteIntoDraft(note, { updatePath: false });
          return;
        } catch (err) {
          if (version !== routeVersion) return;
          notify(err instanceof TypeError ? 'Не удалось открыть заметку.' : err.message, 'danger');
          if (err.status !== 404) return;
          setPath(notesPath, { replace: true });
        }
      }

      openNotesList();
    }

    async function onHistoryNavigation() {
      if (!state.currentUser || pendingConfirm || window.location.pathname === activePath) return;
      if (!(await guardUnsaved('Сохранить и перейти'))) {
        setPath(activePath, { replace: true });
        return;
      }
      const path = window.location.pathname;
      if (path === '/') {
        setPath('/');
        showWelcomeView();
      } else if (showNotes.value) {
        applyNotesRoute(path);
      } else {
        showNotesView();
      }
    }

    watch(
      () => state.searchInput,
      (val) => {
        clearTimeout(searchTimer);
        if (!showNotes.value || val === state.searchQuery) return;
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
      window.addEventListener('popstate', onHistoryNavigation);
      migrateLegacyLink();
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
            if (state.demoMode && Array.isArray(initial.demoUsers)) {
              state.users = initial.demoUsers;
            }
            if (initial.user && typeof initial.user === 'object') {
              state.currentUser = initial.user;
            }
          } catch (e) {
            console.error('Ошибка разбора initial-session:', e);
          }
        }

        state.ready = true;
        if (state.currentUser) showNotesView();
      } catch (err) {
        state.loadError = err.message || 'Ошибка загрузки';
      }
    });

    watch(
      () => showNotes.value && state.hasMore && !state.notesLoading && !state.listError,
      (ready, _, onCleanup) => {
        if (!ready || !('IntersectionObserver' in window)) return;
        const observer = new IntersectionObserver(entries => {
          if (entries.some(entry => entry.isIntersecting)) loadMoreNotes();
        }, { rootMargin: '250px' });
        observer.observe(document.getElementById('note-list-sentinel'));
        onCleanup(() => observer.disconnect());
      },
      { flush: 'post' }
    );

    onBeforeUnmount(() => {
      clearTimeout(searchTimer);
      window.removeEventListener('keydown', handleKeydown);
      window.removeEventListener('beforeunload', handleBeforeUnload);
      window.removeEventListener('popstate', onHistoryNavigation);
      ++routeVersion;
      ++listVersion;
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
      notePath,
      selectNote,
      startNewNote,
      backToListMobile,
      saveNote,
      deleteActiveNote,
      setSort,
      loadMoreNotes,
      resolveConfirm,
      openAuthModal,
      goHome,
      showNotesView,
      logout,
      submitAuthForm,
      fillDemoUser,
      clearSearch: () => {
        state.searchInput = '';
      }
    };
  }
});

app.config.compilerOptions.delimiters = ['[[', ']]'];
app.mount('#app');
