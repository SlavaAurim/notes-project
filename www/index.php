<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Заметки — интерактивный прототип</title>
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

    <!-- Публичная страница просмотра по ссылке (#/s/{token}) -->
    <div v-else-if="state.publicRouteToken" class="share-page">
      <div
        v-if="state.publicNote"
        class="share-page__card"
        :class="'note-card--' + state.publicNote.color"
      >
        <div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap: 10px; margin-bottom: 16px;">
          <span class="note-badge note-badge--link">Публичная заметка (только чтение)</span>
          <button type="button" class="uk-button uk-button-default btn-compact" @click="closePublicPreview">
            ← Вернуться в прототип
          </button>
        </div>

        <h1 class="note-editor__title" style="margin-bottom: 8px;">[[ state.publicNote.title ]]</h1>
        <div class="note-editor__status" :title="formatFullDate(state.publicNote.updated_at)">
          [[ formatEditorDate(state.publicNote.updated_at) ]]
        </div>

        <div v-if="state.publicNote.external_url" style="margin-top: 12px;">
          <a
            :href="state.publicNote.external_url"
            target="_blank"
            rel="noopener noreferrer"
            class="uk-button uk-button-default btn-compact"
          >
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
            [[ state.publicNote.external_url ]]
          </a>
        </div>

        <div class="share-page__content">[[ state.publicNote.content || 'Заметка пуста.' ]]</div>
      </div>

      <div v-else class="share-page__card note-card--default" style="text-align: center;">
        <h2 class="empty-state__title">Ссылка недействительна (404)</h2>
        <p class="empty-state__text" style="margin: 8px auto 18px;">
          Доступ по этому токену отключён, ссылка была перегенерирована или заметка удалена.
        </p>
        <button type="button" class="uk-button uk-button-primary" @click="closePublicPreview">
          Вернуться в приложение
        </button>
      </div>
    </div>

    <!-- Основной интерфейс приложения -->
    <div v-else-if="state.ready" class="app-shell">
      <!-- Десктоп-шапка -->
      <header class="app-header">
        <div class="app-header__brand">
          <svg class="app-logo" width="34" height="34" viewBox="0 0 40 40" fill="none" aria-hidden="true">
            <defs>
              <linearGradient id="header-logo-star" x1="24" y1="6" x2="35" y2="17" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="#FFD426"/>
                <stop offset="100%" stop-color="#FFAE00"/>
              </linearGradient>
            </defs>
            <rect x="7.4" y="8.6" width="2.4" height="5.4" rx="1.2" transform="rotate(-44 8.6 11.3)" fill="#FFD016"/>
            <rect x="12.6" y="5.7" width="2.4" height="5.4" rx="1.2" transform="rotate(-17 13.8 8.4)" fill="#FFD016"/>
            <rect x="7" y="11" width="23" height="23" rx="5.5" transform="rotate(-12 18.5 22.5)" fill="#5D17EB"/>
            <g transform="translate(20 21) rotate(-9)">
              <path d="M-6.5 -11H3.6C4.4 -11 5 -10.5 5.2 -9.7C5.7 -7.4 7.4 -5.7 9.7 -5.2C10.5 -5 11 -4.4 11 -3.6V6.5C11 9 9 11 6.5 11H-6.5C-9 11 -11 9 -11 6.5V-6.5C-11 -9 -9 -11 -6.5 -11Z" fill="#FFFFFF"/>
              <rect x="-6.5" y="-5.2" width="9.5" height="2.6" rx="1.3" fill="#6F2DF5"/>
              <rect x="-6.5" y="-0.7" width="13.2" height="2.6" rx="1.3" fill="#6F2DF5"/>
              <rect x="-6.5" y="3.8" width="7.2" height="2.6" rx="1.3" fill="#6F2DF5"/>
            </g>
            <path d="M29.6 5.4C30 4.6 31.1 4.6 31.5 5.4L32.8 8.1C33 8.4 33.3 8.7 33.7 8.7L36.6 9.1C37.5 9.3 37.9 10.3 37.2 10.9L35.1 13C34.8 13.2 34.7 13.6 34.8 14L35.3 16.9C35.4 17.8 34.5 18.4 33.7 18L31.1 16.6C30.8 16.4 30.4 16.4 30 16.6L27.4 18C26.6 18.4 25.7 17.8 25.8 16.9L26.3 14C26.4 13.6 26.3 13.2 26 13L23.9 10.9C23.2 10.3 23.6 9.3 24.5 9.1L27.4 8.7C27.8 8.7 28.1 8.4 28.3 8.1L29.6 5.4Z" fill="url(#header-logo-star)"/>
          </svg>
          <h1 class="app-header__title">Заметки</h1>
        </div>

        <div class="app-header__main">
          <div class="app-header__search">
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

          <div class="app-header__actions">
            <div v-if="state.currentUser" class="user-chip">
              <span class="user-chip__icon" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              </span>
              <span class="user-chip__name">[[ state.currentUser.name ]]</span>
              <button
                type="button"
                class="btn-icon user-chip__logout"
                title="Выйти или сменить пользователя"
                aria-label="Выйти из аккаунта"
                @click="logoutToModal"
              >
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
              </button>
            </div>
            <button v-else type="button" class="uk-button uk-button-default" @click="openAuthModal">
              Войти
            </button>

            <button
              v-if="state.currentUser"
              type="button"
              class="uk-button uk-button-primary"
              @click="startNewNote"
            >
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
              Новая заметка
            </button>
          </div>
        </div>
      </header>

      <!-- Рабочая область -->
      <main class="app-layout" v-if="state.currentUser">
        <!-- Левая колонка / экран списка на смартфоне -->
        <aside
          class="note-list-pane"
          :class="{ 'note-list-pane--hidden-mobile': state.mobileView === 'editor' }"
        >
          <!-- Мобильная шапка списка -->
          <div class="mobile-list-header">
            <div class="mobile-list-header__top">
              <div class="mobile-list-header__brand">
                <svg class="app-logo" width="30" height="30" viewBox="0 0 40 40" fill="none" aria-hidden="true">
                  <defs>
                    <linearGradient id="mobile-logo-star" x1="24" y1="6" x2="35" y2="17" gradientUnits="userSpaceOnUse">
                      <stop offset="0%" stop-color="#FFD426"/>
                      <stop offset="100%" stop-color="#FFAE00"/>
                    </linearGradient>
                  </defs>
                  <rect x="7.4" y="8.6" width="2.4" height="5.4" rx="1.2" transform="rotate(-44 8.6 11.3)" fill="#FFD016"/>
                  <rect x="12.6" y="5.7" width="2.4" height="5.4" rx="1.2" transform="rotate(-17 13.8 8.4)" fill="#FFD016"/>
                  <rect x="7" y="11" width="23" height="23" rx="5.5" transform="rotate(-12 18.5 22.5)" fill="#5D17EB"/>
                  <g transform="translate(20 21) rotate(-9)">
                    <path d="M-6.5 -11H3.6C4.4 -11 5 -10.5 5.2 -9.7C5.7 -7.4 7.4 -5.7 9.7 -5.2C10.5 -5 11 -4.4 11 -3.6V6.5C11 9 9 11 6.5 11H-6.5C-9 11 -11 9 -11 6.5V-6.5C-11 -9 -9 -11 -6.5 -11Z" fill="#FFFFFF"/>
                    <rect x="-6.5" y="-5.2" width="9.5" height="2.6" rx="1.3" fill="#6F2DF5"/>
                    <rect x="-6.5" y="-0.7" width="13.2" height="2.6" rx="1.3" fill="#6F2DF5"/>
                    <rect x="-6.5" y="3.8" width="7.2" height="2.6" rx="1.3" fill="#6F2DF5"/>
                  </g>
                  <path d="M29.6 5.4C30 4.6 31.1 4.6 31.5 5.4L32.8 8.1C33 8.4 33.3 8.7 33.7 8.7L36.6 9.1C37.5 9.3 37.9 10.3 37.2 10.9L35.1 13C34.8 13.2 34.7 13.6 34.8 14L35.3 16.9C35.4 17.8 34.5 18.4 33.7 18L31.1 16.6C30.8 16.4 30.4 16.4 30 16.6L27.4 18C26.6 18.4 25.7 17.8 25.8 16.9L26.3 14C26.4 13.6 26.3 13.2 26 13L23.9 10.9C23.2 10.3 23.6 9.3 24.5 9.1L27.4 8.7C27.8 8.7 28.1 8.4 28.3 8.1L29.6 5.4Z" fill="url(#mobile-logo-star)"/>
                </svg>
                <h1 class="mobile-list-header__title">Заметки</h1>
              </div>

              <div class="user-chip">
                <span class="user-chip__icon" aria-hidden="true">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                </span>
                <span class="user-chip__name">[[ state.currentUser.name ]]</span>
                <button
                  type="button"
                  class="btn-icon user-chip__logout"
                  title="Выйти или сменить пользователя"
                  aria-label="Выйти из аккаунта"
                  @click="logoutToModal"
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

          <!-- Фильтры и сортировка -->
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

            <div class="note-filters__controls">
              <button
                type="button"
                class="note-filters__chip"
                :class="{ 'note-filters__chip--active': state.scope === 'mine' }"
                @click="setScope('mine')"
              >
                Мои и общие
              </button>
              <button
                type="button"
                class="note-filters__chip"
                :class="{ 'note-filters__chip--active': state.scope === 'only_mine' }"
                @click="setScope('only_mine')"
              >
                Только мои
              </button>
              <button
                type="button"
                class="note-filters__chip"
                :class="{ 'note-filters__chip--active': state.scope === 'shared_group' }"
                @click="setScope('shared_group')"
              >
                Для группы
              </button>
              <button
                v-if="state.currentUser.role === 'admin'"
                type="button"
                class="note-filters__chip"
                :class="{ 'note-filters__chip--active': state.scope === 'all' }"
                @click="setScope('all')"
              >
                Все (админ)
              </button>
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
              class="note-card"
              :class="[
                'note-card--' + getCardColor(note),
                { 'note-card--active': !state.isCreating && state.selectedId === note.id }
              ]"
              @click="selectNote(note)"
            >
              <div class="note-card__header">
                <h2 class="note-card__title">[[ note.title ]]</h2>
                <div class="note-card__quick-actions" @click.stop>
                  <a
                    v-if="note.external_url"
                    :href="note.external_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="btn-icon note-card__icon-btn"
                    title="Открыть внешнюю ссылку"
                    aria-label="Открыть внешнюю ссылку"
                  >
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                  </a>
                  <button
                    v-if="note.share_enabled && note.share_token"
                    type="button"
                    class="btn-icon note-card__icon-btn"
                    title="Скопировать публичную ссылку"
                    aria-label="Скопировать публичную ссылку"
                    @click="copyCardShareLink(note)"
                  >
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
                  </button>
                </div>
              </div>

              <p class="note-card__excerpt">[[ makeExcerpt(note.content) ]]</p>

              <div class="note-card__meta">
                <span :title="formatFullDate(note.updated_at)">[[ formatRelativeDate(note.updated_at) ]]</span>
                <div class="note-card__badges">
                  <span v-if="note.visibility === 'shared_group'" class="note-badge note-badge--group">
                    Для группы
                  </span>
                  <span v-if="note.share_enabled" class="note-badge note-badge--link">
                    По ссылке
                  </span>
                  <span
                    v-if="note.owner_email !== state.currentUser.email"
                    class="note-badge"
                    :title="note.owner_email"
                  >
                    [[ getAuthorName(note.owner_email) ]]
                  </span>
                </div>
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
            <button type="button" class="uk-button uk-button-primary" @click="startNewNote">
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
                v-if="canEditActive"
                type="button"
                class="btn-icon mobile-editor-header__delete"
                aria-label="Удалить заметку"
                @click="deleteActiveNote()"
              >
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>
              </button>
            </div>

            <!-- Заголовок заметки -->
            <input
              id="note-title-input"
              v-model="state.draft.title"
              type="text"
              class="note-editor__title"
              placeholder="Название заметки"
              :readonly="!canEditActive"
              maxlength="200"
            >
            <div v-if="state.fieldErrors.title" class="field-error">[[ state.fieldErrors.title ]]</div>

            <!-- Строка статуса -->
            <div class="note-editor__status">
              <span :title="formatFullDate(state.draft.updated_at)">[[ editorStatusText ]]</span>
              <span>·</span>
              <span v-if="isDirty" class="note-editor__status-dirty">Есть несохранённые изменения</span>
              <span v-else-if="!state.isCreating">Сохранено</span>
              <span v-else>Черновик</span>

              <span v-if="!canEditActive" class="note-editor__readonly-pill">
                Только чтение · автор [[ getAuthorName(state.draft.owner_email) ]]
              </span>
              <span
                v-else-if="!state.isCreating && state.draft.owner_email !== state.currentUser.email"
                class="note-editor__readonly-pill"
              >
                Автор: [[ getAuthorName(state.draft.owner_email) ]] (права админа)
              </span>
            </div>

            <!-- Компактная панель настроек: цвет, видимость, публичная ссылка, внешний URL -->
            <div class="note-toolbar">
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
                    :disabled="!canEditActive"
                    @click="state.draft.color = item.key"
                  ></button>
                </div>
              </div>

              <div class="note-toolbar__divider" aria-hidden="true"></div>

              <div class="note-toolbar__group">
                <div class="visibility-switch" role="group" aria-label="Видимость">
                  <button
                    type="button"
                    class="visibility-switch__btn"
                    :class="{ 'visibility-switch__btn--active': state.draft.visibility === 'private' }"
                    :disabled="!canEditActive"
                    @click="state.draft.visibility = 'private'"
                  >
                    Личная
                  </button>
                  <button
                    type="button"
                    class="visibility-switch__btn"
                    :class="{ 'visibility-switch__btn--active': state.draft.visibility === 'shared_group' }"
                    :disabled="!canEditActive"
                    @click="state.draft.visibility = 'shared_group'"
                  >
                    Для группы
                  </button>
                </div>
              </div>

              <div class="note-toolbar__group">
                <label class="share-toggle">
                  <input
                    v-model="state.draft.share_enabled"
                    type="checkbox"
                    :disabled="!canEditActive"
                    @change="onToggleShareEnabled"
                  >
                  <span>По ссылке</span>
                </label>
              </div>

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
                    :readonly="!canEditActive"
                    aria-label="Внешняя ссылка"
                  >
                </div>
                <a
                  v-if="safeExternalUrl"
                  :href="safeExternalUrl"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="uk-button uk-button-default btn-compact"
                >
                  Открыть
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                </a>
              </div>
            </div>
            <div v-if="state.fieldErrors.external_url" class="field-error" style="margin: -8px 0 12px;">
              [[ state.fieldErrors.external_url ]]
            </div>

            <!-- Блок управления публичной ссылкой (.note-share-box) -->
            <div v-if="state.draft.share_enabled && state.draft.share_token" class="note-share-box">
              <div class="note-share-box__url">
                <span class="note-toolbar__label">Публичная ссылка:</span>
                <code class="note-share-box__code">/s/[[ state.draft.share_token ]]</code>
              </div>
              <div class="note-share-box__actions">
                <button type="button" class="uk-button uk-button-default btn-compact" @click="copyShareLink()">
                  Копировать
                </button>
                <button
                  v-if="canEditActive"
                  type="button"
                  class="uk-button uk-button-default btn-compact"
                  @click="regenerateShareLink"
                >
                  Перегенерировать
                </button>
                <button type="button" class="uk-button uk-button-default btn-compact" @click="openPublicPreview()">
                  Предпросмотр
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                </button>
              </div>
            </div>

            <!-- Основной текст (plain text) -->
            <div class="note-editor__body-wrap">
              <textarea
                v-model="state.draft.content"
                class="note-editor__textarea"
                placeholder="Начните писать текст заметки..."
                :readonly="!canEditActive"
              ></textarea>
              <div v-if="state.fieldErrors.content" class="field-error">[[ state.fieldErrors.content ]]</div>
            </div>

            <!-- Действия десктоп-редактора -->
            <div v-if="canEditActive" class="note-editor__actions">
              <button type="button" class="uk-button uk-button-primary" @click="saveNote">
                Сохранить
              </button>
              <button type="button" class="uk-button uk-button-danger-outline" @click="deleteActiveNote()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>
                Удалить
              </button>
            </div>

            <!-- Нижняя фиксированная кнопка на смартфоне -->
            <div v-if="canEditActive" class="mobile-editor-footer">
              <button type="button" class="uk-button uk-button-primary mobile-editor-footer__save" @click="saveNote">
                Сохранить
              </button>
            </div>
          </div>
        </section>
      </main>

      <!-- Экран если пользователь нажал «Выйти» -->
      <div v-else class="empty-state" style="min-height: calc(100vh - var(--header-height));">
        <h2 class="empty-state__title">Вы вышли из аккаунта</h2>
        <p class="empty-state__text">Войдите под одним из тестовых пользователей, чтобы продолжить работу с прототипом.</p>
        <button type="button" class="uk-button uk-button-primary" @click="openAuthModal">
          Открыть окно входа
        </button>
      </div>
    </div>

    <!-- Модальное окно подтверждения действия -->
    <div id="confirm-modal" class="app-modal app-modal--confirm" uk-modal>
      <div class="uk-modal-dialog">
        <div class="app-modal__body">
          <h3 class="app-modal__title">[[ state.confirm.title ]]</h3>
          <p class="app-modal__message">[[ state.confirm.message ]]</p>
        </div>
        <div class="app-modal__footer">
          <button type="button" class="uk-button uk-button-default" @click="resolveConfirm(false)">
            [[ state.confirm.cancelLabel ]]
          </button>
          <button
            type="button"
            class="uk-button"
            :class="state.confirm.danger ? 'uk-button-danger' : 'uk-button-primary'"
            @click="resolveConfirm(true)"
          >
            [[ state.confirm.confirmLabel ]]
          </button>
        </div>
      </div>
    </div>

    <!-- Модальное окно авторизации (.auth-modal) -->
    <div id="auth-modal" class="app-modal auth-modal" uk-modal>
      <div class="uk-modal-dialog">
        <button class="uk-modal-close-default" type="button" uk-close></button>
        <div class="app-modal__body">
          <h2 class="app-modal__title">Вход в Заметки</h2>
          <p class="app-modal__subtitle">
            Демо-форма из ТЗ (сессия прототипа на моковых данных).
          </p>

          <form @submit.prevent="submitAuthForm" class="uk-form-stacked">
            <div class="uk-margin-small">
              <label class="uk-form-label" for="auth-email">Email</label>
              <input id="auth-email" v-model="state.authEmail" type="email" class="uk-input app-input" required>
            </div>
            <div class="uk-margin-small">
              <label class="uk-form-label" for="auth-pass">Пароль</label>
              <input id="auth-pass" v-model="state.authPassword" type="password" class="uk-input app-input" placeholder="Любой (или выберите ниже)" required>
            </div>

            <div v-if="state.authError" class="field-error" style="margin-bottom: 10px;">
              [[ state.authError ]]
            </div>

            <div style="margin-bottom: 18px;">
              <div class="app-modal__hint">Быстрый выбор профиля:</div>
              <div class="auth-modal__demo-chips">
                <button
                  v-for="u in state.users"
                  :key="u.email"
                  type="button"
                  class="note-filters__chip"
                  @click="fillDemoUser(u)"
                >
                  [[ u.name ]] ([[ u.role ]])
                </button>
              </div>
            </div>

            <button type="submit" class="uk-button uk-button-primary uk-width-1-1">
              Войти
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <script src="/assets/vendor/uikit/uikit.min.js"></script>
  <script src="/assets/vendor/uikit/uikit-icons.min.js"></script>
  <script src="/assets/vendor/vue/vue.global.prod.js"></script>
  <script type="module" src="/assets/js/app.js?v=<?= filemtime(__DIR__ . '/assets/js/app.js') ?>"></script>
</body>
</html>
