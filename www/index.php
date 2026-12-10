<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Заметки</title>
  <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg?v=<?= filemtime(__DIR__ . '/assets/favicon.svg') ?>">
  <link rel="stylesheet" href="/assets/vendor/uikit/uikit.min.css">
  <link rel="stylesheet" href="/assets/css/app.css?v=<?= filemtime(__DIR__ . '/assets/css/app.css') ?>">
</head>
<body>
  <div id="app" v-cloak>
    <!-- Экран ошибки загрузки -->
    <div v-if="state.loadError" class="empty-state" style="min-height: 100vh;">
      <h2 class="empty-state__title">Не удалось загрузить данные</h2>
      <p class="empty-state__text">[[ state.loadError ]]</p>
    </div>

    <!-- Основной интерфейс приложения -->
    <div v-else-if="state.ready" class="app-shell">
      <header class="app-header" :class="{ 'app-header--welcome': !showNotes }">
        <a href="/" class="app-header__brand app-brand uk-flex uk-flex-middle" aria-label="Заметки, на главную" @click.prevent="goHome">
          <img class="app-logo" src="/assets/logo.svg?v=<?= filemtime(__DIR__ . '/assets/logo.svg') ?>" width="38" height="38" alt="">
          <span class="app-header__title">Заметки</span>
        </a>

        <div class="app-header__main uk-flex uk-flex-between uk-flex-middle">
          <div v-if="showNotes" class="app-header__search">
            <span class="app-header__search-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            </span>
            <input
              v-model="state.searchInput"
              type="search"
              class="app-header__search-input"
              placeholder="Поиск по заметкам"
              aria-label="Поиск по заметкам"
            >
            <button
              v-if="state.searchInput"
              type="button"
              class="app-header__search-clear"
              aria-label="Очистить поиск"
              @click="clearSearch"
            >
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
            </button>
          </div>

          <div class="app-header__actions uk-margin-auto-left uk-flex uk-flex-middle">
            <div v-if="state.currentUser" class="user-chip">
              <span class="user-chip__icon" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              </span>
              <span class="user-chip__name">[[ state.currentUser.name ]]</span>
              <button
                type="button"
                class="btn-icon user-chip__logout"
                title="Выйти из аккаунта"
                aria-label="Выйти из аккаунта"
                @click="logout"
              >
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
              </button>
            </div>
            <button v-else type="button" class="app-button uk-button uk-button-default" @click="openAuthModal">
              Войти
            </button>
          </div>
        </div>
      </header>

      <!-- Рабочая область -->
      <main class="app-layout" v-if="showNotes">
        <!-- Левая колонка / экран списка на смартфоне -->
        <aside
          class="note-list-pane"
          :class="{ 'note-list-pane--hidden-mobile': state.mobileView === 'editor' }"
        >
          <!-- Мобильная шапка списка -->
          <div class="mobile-list-header">
            <div class="mobile-list-header__top uk-flex uk-flex-between uk-flex-middle">
              <a href="/" class="mobile-list-header__brand app-brand uk-flex uk-flex-middle" aria-label="Заметки, на главную" @click.prevent="goHome">
                <img class="app-logo" src="/assets/favicon.svg" width="30" height="30" alt="">
                <span class="mobile-list-header__title">Заметки</span>
              </a>

              <div class="user-chip">
                <span class="user-chip__icon" aria-hidden="true">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                </span>
                <span class="user-chip__name">[[ state.currentUser.name ]]</span>
                <button
                  type="button"
                  class="btn-icon user-chip__logout"
                  title="Выйти из аккаунта"
                  aria-label="Выйти из аккаунта"
                  @click="logout"
                >
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                </button>
              </div>
            </div>

            <div class="app-header__search" style="max-width: none;">
              <span class="app-header__search-icon">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
              </span>
              <input
                v-model="state.searchInput"
                type="search"
                class="app-header__search-input"
                placeholder="Поиск по заметкам"
                aria-label="Поиск по заметкам"
              >
              <button
                v-if="state.searchInput"
                type="button"
                class="app-header__search-clear"
                aria-label="Очистить поиск"
                @click="clearSearch"
              >
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
              </button>
            </div>
          </div>

          <!-- Сортировка -->
          <div class="note-filters">
            <div class="note-filters__top">
              <span class="note-filters__count">[[ countLabel ]]</span>
              <div class="note-filters__controls">
                <button
                  type="button"
                  class="note-filters__chip"
                  :class="{ 'note-filters__chip--active': state.sort === 'updated_at' }"
                  @click="setSort('updated_at')"
                >
                  По дате [[ state.sort === 'updated_at' ? (state.order === 'desc' ? '↓' : '↑') : '' ]]
                </button>
                <button
                  type="button"
                  class="note-filters__chip"
                  :class="{ 'note-filters__chip--active': state.sort === 'title' }"
                  @click="setSort('title')"
                >
                  По названию [[ state.sort === 'title' ? (state.order === 'asc' ? '↑' : '↓') : '' ]]
                </button>
              </div>
            </div>
          </div>

          <!-- Список карточек -->
          <div class="note-list-scroll">
            <div v-if="state.notes.length === 0" class="empty-state" style="padding: 32px 12px;">
              <h3 class="empty-state__title">
                [[ state.searchQuery ? 'Ничего не найдено' : 'Пока нет заметок' ]]
              </h3>
              <p class="empty-state__text">
                [[ state.searchQuery ? 'Попробуйте изменить поисковый запрос.' : 'Создайте первую заметку кнопкой выше.' ]]
              </p>
            </div>

            <article
              v-for="note in state.notes"
              :key="note.id"
              class="app-card note-card"
              :class="[
                'note-card--' + getCardColor(note),
                { 'note-card--active': !state.isCreating && state.selectedId === note.id }
              ]"
              @click="selectNote(note)"
            >
              <div class="note-card__header">
                <h2 class="note-card__title">
                  <button type="button" class="note-card__open" @click.stop="selectNote(note)">[[ note.title ]]</button>
                </h2>
                <div v-if="note.external_url" class="note-card__quick-actions" @click.stop>
                  <a
                    :href="note.external_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="btn-icon note-card__icon-btn"
                    title="Открыть внешнюю ссылку"
                    aria-label="Открыть внешнюю ссылку"
                  >
                    <svg width="14" height="14" style="width:14px" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                  </a>
                </div>
              </div>

              <p class="note-card__excerpt">[[ makeExcerpt(note.content) ]]</p>

              <div class="note-card__meta">
                <span :title="formatFullDate(note.updated_at)">[[ formatRelativeDate(note.updated_at) ]]</span>
              </div>
            </article>

            <div id="note-list-sentinel" style="height: 1px;"></div>
          </div>

          <!-- Круглая кнопка «+» на смартфоне -->
          <button
            type="button"
            class="note-fab"
            aria-label="Новая заметка"
            @click="startNewNote"
          >
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
          </button>
        </aside>

        <!-- Правая колонка / экран редактора на смартфоне -->
        <section
          class="note-editor"
          :class="{ 'note-editor--hidden-mobile': state.mobileView !== 'editor' }"
        >
          <div v-if="!state.selectedId && !state.isCreating" class="empty-state">
            <h2 class="empty-state__title">Выберите заметку или создайте новую</h2>
            <p class="empty-state__text">
              Кликните по любой карточке слева для просмотра и редактирования.
            </p>
            <button type="button" class="app-button uk-button uk-button-primary" @click="startNewNote">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
              Новая заметка
            </button>
          </div>

          <div v-else class="note-editor__inner">
            <!-- Мобильная верхняя панель редактора -->
            <div class="mobile-editor-header">
              <button type="button" class="mobile-editor-header__back" @click="backToListMobile">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                Заметки
              </button>
              <button
                type="button"
                class="btn-icon mobile-editor-header__delete"
                aria-label="Удалить заметку"
                @click="deleteActiveNote()"
              >
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>
              </button>
            </div>

            <!-- Заголовок заметки и кнопка создания (десктоп) -->
            <div class="note-editor__title-row">
              <input
                id="note-title-input"
                v-model="state.draft.title"
                type="text"
                class="note-editor__title"
                placeholder="Название заметки"
                aria-label="Название заметки"
                :aria-invalid="Boolean(state.fieldErrors.title)"
                :aria-describedby="state.fieldErrors.title ? 'note-title-error' : null"
                maxlength="200"
              >
              <button
                type="button"
                class="app-button uk-button uk-button-primary note-editor__new-btn"
                @click="startNewNote"
              >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
                Новая заметка
              </button>
            </div>
            <div v-if="state.fieldErrors.title" id="note-title-error" class="field-error">[[ state.fieldErrors.title ]]</div>

            <!-- Строка статуса -->
            <div class="note-editor__status">
              <span :title="formatFullDate(state.draft.updated_at)">[[ editorStatusText ]]</span>
              <span>·</span>
              <span v-if="isDirty" class="note-editor__status-dirty">Есть несохранённые изменения</span>
              <span v-else-if="!state.isCreating">Сохранено</span>
              <span v-else>Черновик</span>
            </div>

            <!-- Основной текст (plain text) -->
            <div class="note-editor__body-wrap">
              <textarea
                v-model="state.draft.content"
                class="app-field note-editor__textarea"
                placeholder="Начните писать текст заметки..."
                aria-label="Текст заметки"
                :aria-invalid="Boolean(state.fieldErrors.content)"
                :aria-describedby="state.fieldErrors.content ? 'note-content-error' : null"
              ></textarea>
              <div v-if="state.fieldErrors.content" id="note-content-error" class="field-error">[[ state.fieldErrors.content ]]</div>
            </div>

            <!-- Компактная панель настроек: цвет и внешний URL -->
            <div class="app-card note-toolbar">
              <div class="note-toolbar__group">
                <span class="note-toolbar__label">Цвет</span>
                <div class="color-palette" role="radiogroup" aria-label="Цвет заметки">
                  <button
                    v-for="item in PALETTE"
                    :key="item.key"
                    type="button"
                    class="color-swatch"
                    :class="{ 'color-swatch--active': state.draft.color === item.key }"
                    :style="{ backgroundColor: item.hex }"
                    :title="item.label"
                    :aria-label="item.label"
                    :aria-checked="state.draft.color === item.key"
                    role="radio"
                    @click="state.draft.color = item.key"
                  ></button>
                </div>
              </div>

              <div class="note-toolbar__divider" aria-hidden="true"></div>

              <div class="external-url-field">
                <div class="external-url-field__input-wrap">
                  <span class="external-url-field__icon">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                  </span>
                  <input
                    v-model="state.draft.external_url"
                    type="url"
                    class="external-url-field__input"
                    :class="{ 'external-url-field__input--error': state.fieldErrors.external_url }"
                    placeholder="Внешняя ссылка (https://...)"
                    aria-label="Внешняя ссылка"
                    :aria-invalid="Boolean(state.fieldErrors.external_url)"
                    :aria-describedby="state.fieldErrors.external_url ? 'note-url-error' : null"
                  >
                </div>
                <a
                  v-if="safeExternalUrl"
                  :href="safeExternalUrl"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="app-button uk-button uk-button-default btn-compact external-url-field__open-btn"
                  title="Открыть внешнюю ссылку"
                  aria-label="Открыть внешнюю ссылку"
                >
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                </a>
              </div>
            </div>
            <div v-if="state.fieldErrors.external_url" id="note-url-error" class="field-error">
              [[ state.fieldErrors.external_url ]]
            </div>

            <!-- Действия десктоп-редактора -->
            <div class="note-editor__actions">
              <button type="button" class="app-button uk-button uk-button-primary" @click="saveNote">
                Сохранить
              </button>
              <button type="button" class="app-button uk-button uk-button-danger-outline" @click="deleteActiveNote()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>
                Удалить
              </button>
            </div>

            <!-- Нижняя фиксированная кнопка на смартфоне -->
            <div class="mobile-editor-footer">
              <button type="button" class="app-button uk-button uk-button-primary mobile-editor-footer__save" @click="saveNote">
                Сохранить
              </button>
            </div>
          </div>
        </section>
      </main>

      <main v-else class="welcome uk-flex uk-flex-column uk-flex-center uk-flex-middle uk-text-center uk-padding-small uk-margin-bottom">
        <h1 id="welcome-title" class="welcome__title" tabindex="-1">
          [[ state.signedOut ? 'Вы вышли из аккаунта' : 'Добро пожаловать в Заметки!' ]]
        </h1>
        <p v-if="!state.currentUser && !state.signedOut" class="uk-margin-remove-top uk-margin-bottom">
          Войдите, чтобы открыть приложение.
        </p>
        <button v-if="state.currentUser" type="button" class="app-button uk-button uk-button-primary" @click="showNotesView">
          К заметкам
        </button>
        <button v-else type="button" class="app-button uk-button uk-button-primary" @click="openAuthModal">
          Войти в заметки
        </button>
      </main>
    </div>

    <!-- Модальное окно подтверждения действия -->
    <div id="confirm-modal" class="app-modal app-modal--confirm uk-flex-top" uk-modal="container: false">
      <div class="uk-modal-dialog app-card uk-margin-auto-vertical" aria-labelledby="confirm-title" aria-describedby="confirm-message">
        <div class="uk-padding-small">
          <h2 id="confirm-title" class="app-modal__title">[[ state.confirm.title ]]</h2>
          <p id="confirm-message" class="app-modal__message">[[ state.confirm.message ]]</p>
        </div>
        <div class="app-modal__footer uk-padding-small uk-flex uk-flex-right uk-flex-middle uk-flex-wrap">
          <button type="button" class="app-button uk-button uk-button-default" autofocus @click="resolveConfirm('cancel')">
            Отмена
          </button>
          <button
            type="button"
            class="app-button uk-button"
            :class="state.confirm.danger ? 'uk-button-danger' : 'uk-button-default'"
            @click="resolveConfirm('confirm')"
          >
            [[ state.confirm.confirmLabel ]]
          </button>
          <button v-if="state.confirm.saveLabel" type="button" class="app-button uk-button uk-button-primary" @click="resolveConfirm('save')">
            [[ state.confirm.saveLabel ]]
          </button>
        </div>
      </div>
    </div>

    <!-- Модальное окно авторизации (.auth-modal) -->
    <div id="auth-modal" class="app-modal uk-flex-top" uk-modal="container: false">
      <div class="uk-modal-dialog app-card uk-margin-auto-vertical uk-padding-small" aria-labelledby="auth-title">
        <button class="btn-icon uk-modal-close-default" type="button" aria-label="Закрыть окно входа" uk-close></button>
        <h2 id="auth-title" class="app-modal__title uk-margin-bottom">Вход в заметки</h2>

        <form @submit.prevent="submitAuthForm" class="uk-form-stacked">
          <div class="uk-margin-small-bottom">
            <label class="uk-form-label" for="auth-email">Электронная почта</label>
            <input id="auth-email" v-model="state.authEmail" type="email" class="uk-input app-field" autocomplete="username" autofocus required
              :aria-invalid="state.authErrorField === 'email'" :aria-describedby="state.authErrorField === 'email' ? 'auth-email-error' : null">
            <p v-if="state.authErrorField === 'email'" id="auth-email-error" class="field-error uk-margin-remove-bottom" role="alert">[[ state.authError ]]</p>
          </div>
          <div class="uk-margin-bottom">
            <label class="uk-form-label" for="auth-pass">Пароль</label>
            <input id="auth-pass" v-model="state.authPassword" type="password" class="uk-input app-field" autocomplete="current-password" required
              :aria-invalid="state.authErrorField === 'password'" :aria-describedby="state.authErrorField === 'password' ? 'auth-pass-error' : null">
            <p v-if="state.authErrorField === 'password'" id="auth-pass-error" class="field-error uk-margin-remove-bottom" role="alert">[[ state.authError ]]</p>
          </div>

          <div v-if="state.users.length" class="auth-demo uk-margin-bottom" role="group" aria-labelledby="auth-demo-label">
            <p id="auth-demo-label" class="auth-demo__label uk-margin-small-bottom">Демо-пользователи:</p>
            <div class="app-modal__choices uk-flex uk-flex-wrap">
              <button
                v-for="u in state.users"
                :key="u.email"
                type="button"
                class="app-button uk-button uk-button-default btn-compact"
                @click="fillDemoUser(u)"
              >
                [[ u.name ]]
              </button>
            </div>
          </div>

          <button type="submit" class="app-button uk-button uk-button-primary uk-width-1-1">
            Войти
          </button>
        </form>
      </div>
    </div>
  </div>

  <script src="/assets/vendor/uikit/uikit.min.js"></script>
  <script src="/assets/vendor/uikit/uikit-icons.min.js"></script>
  <script src="/assets/vendor/vue/vue.global.prod.js"></script>
  <script type="module" src="/assets/js/app.js?v=<?= filemtime(__DIR__ . '/assets/js/app.js') ?>"></script>
</body>
</html>
