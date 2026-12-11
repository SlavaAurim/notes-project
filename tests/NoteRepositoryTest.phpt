<?php

declare(strict_types=1);

use App\Note\Note;
use App\Note\NoteAccessDeniedException;
use App\Note\NoteColor;
use App\Note\NoteRepository;
use Nette\Bootstrap\Configurator;
use Nette\Database\Connection;
use Nette\Security\SimpleIdentity;
use Nette\Security\User;
use Nette\Utils\FileSystem;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

withTestProject(static function (string $project): void {
    // Получаем репозиторий, соединение SQLite и пользователя из контейнера приложения.
    FileSystem::createDir($project . '/temp/sessions');
    $configurator = new Configurator;
    $configurator->setDebugMode(false);
    $configurator->setTempDirectory($project . '/temp');
    $configurator->addStaticParameters(['appDir' => $project . '/app', 'wwwDir' => $project . '/www']);
    $configurator->addConfig($project . '/config/config.neon');
    $container = $configurator->createContainer();
    $notes = $container->getByType(NoteRepository::class);
    $connection = $container->getByType(Connection::class);
    $user = $container->getByType(User::class);

    // Гость получает отказ в доступе ещё до создания файла базы.
    Assert::false(is_file($project . '/data/notes.sqlite'));
    Assert::exception($notes->list(...), NoteAccessDeniedException::class);

    $result = runProjectCommand($project, 'bin/init-db.php');
    Assert::same(0, $result['code'], $result['error']);

    // После инициализации базы у владельца пустой список заметок.
    $owner = new SimpleIdentity('owner@example.com', 'user', ['id' => 14]);
    $reader = new SimpleIdentity('reader@example.com', 'user', ['id' => 27]);
    $admin = new SimpleIdentity('admin@example.com', 'admin', ['id' => 39]);
    $user->login($owner);
    Assert::same(['items' => [], 'total' => 0, 'has_more' => false], $notes->list());

    // Создаём заметки для списка и проверяем владельца, поля, даты UTC и чтение по ID.
    $apple = $notes->create('Яблоко', "Строка с 'кавычками'\nВторая строка", NoteColor::Peach, 'https://example.com/apple');
    $melon = $notes->create('арбуз', '', NoteColor::Default, null);
    $banana = $notes->create('Банан', '', NoteColor::Lemon, null);
    $lowercaseBanana = $notes->create('банан', '', NoteColor::Lemon, null);

    Assert::same(14, $apple->userId);
    Assert::same("Строка с 'кавычками'\nВторая строка", $apple->content);
    Assert::same(NoteColor::Peach, $apple->color);
    Assert::same('https://example.com/apple', $apple->externalUrl);
    Assert::equal($apple->createdAt, $apple->updatedAt);
    Assert::same(0, $apple->createdAt->getOffset());
    Assert::equal($apple, $notes->find($apple->id));

    // При создании сохраняются нормализованные заголовок и текст для поиска.
    Assert::same('яблоко', $connection->fetchField('SELECT search_title FROM notes WHERE id = ?', $apple->id));
    Assert::same("строка с 'кавычками'\nвторая строка", $connection->fetchField('SELECT search_content FROM notes WHERE id = ?', $apple->id));

    // Другой пользователь видит только свою заметку и получает отказ при изменении чужой.
    $user->login($reader);
    $foreign = $notes->create('Ананас', '', NoteColor::Sand, null);
    Assert::same(27, $foreign->userId);
    Assert::same(1, $notes->list()['total']);
    Assert::null($notes->find($apple->id));
    Assert::exception(fn() => $notes->delete($apple->id), NoteAccessDeniedException::class);
    Assert::exception(fn() => $notes->update($apple->id, 'Чужая правка', '', NoteColor::Pink, null), NoteAccessDeniedException::class);

    // Администратор также получает пустой список и отказ при удалении чужой заметки.
    $user->login($admin);
    Assert::same(['items' => [], 'total' => 0, 'has_more' => false], $notes->list());
    Assert::null($notes->find($apple->id));
    Assert::exception(fn() => $notes->delete($apple->id), NoteAccessDeniedException::class);

    // После смены пользователя владелец снова может прочитать свою заметку.
    $user->login($owner);
    Assert::equal($apple, $notes->find($apple->id));

    $ids = static fn(array $page): array => array_map(static fn(Note $note): int => $note->id, $page['items']);

    // Проверяем границы двух страниц при сортировке по русским заголовкам.
    $page = $notes->list(limit: 2, sort: 'title');
    Assert::same([$melon->id, $banana->id], $ids($page));
    Assert::same(4, $page['total']);
    Assert::true($page['has_more']);

    $page = $notes->list(limit: 2, offset: 2, sort: 'title');
    Assert::same([$lowercaseBanana->id, $apple->id], $ids($page));
    Assert::false($page['has_more']);

    // Проверяем обратный порядок и пустую страницу при смещении за конец списка.
    Assert::same([$apple->id, $lowercaseBanana->id, $banana->id, $melon->id], $ids($notes->list(sort: 'title', order: 'desc')));
    Assert::same(['items' => [], 'total' => 4, 'has_more' => false], $notes->list(offset: 10));

    // При одинаковых датах обновления заметки упорядочиваются по ID в обоих направлениях.
    $oldDate = '2020-01-01T00:00:00Z';
    $connection->query('UPDATE notes SET updated_at = ? WHERE user_id = ?', $oldDate, $owner->getData()['id']);
    Assert::same([$lowercaseBanana->id, $banana->id, $melon->id, $apple->id], $ids($notes->list()));
    Assert::same([$apple->id, $melon->id, $banana->id, $lowercaseBanana->id], $ids($notes->list(order: 'asc')));

    // Правка сохраняет дату создания, обновляет поля и поднимает заметку в начало списка.
    $updated = $notes->update($apple->id, 'Груша', 'Изменённый текст', NoteColor::Mint, null);
    Assert::type(Note::class, $updated);
    Assert::same('Груша', $updated->title);
    Assert::same('Изменённый текст', $updated->content);
    Assert::same(NoteColor::Mint, $updated->color);
    Assert::null($updated->externalUrl);
    Assert::equal($apple->createdAt, $updated->createdAt);
    Assert::true($updated->updatedAt > new DateTimeImmutable($oldDate));
    Assert::same(0, $updated->updatedAt->getOffset());
    Assert::same($apple->id, $notes->list(limit: 1)['items'][0]->id);

    // После переподключения правка доступна, а сортировка учитывает новый заголовок.
    $connection->reconnect();
    Assert::equal($updated, $notes->find($apple->id));
    Assert::same([$melon->id, $banana->id, $lowercaseBanana->id, $apple->id], $ids($notes->list(sort: 'title')));

    // После удаления заметка недоступна для чтения, повторного удаления и правки.
    Assert::true($notes->delete($apple->id));
    Assert::null($notes->find($apple->id));
    Assert::false($notes->delete($apple->id));
    Assert::null($notes->update($apple->id, 'Удалённая заметка', '', NoteColor::Default, null));

    // Поисковые записи охватывают заголовок, текст, чужую заметку и старый формат без поисковых полей.
    $titleMatch = $notes->create('ПЛАН отпуска', 'Смета', NoteColor::Default, null);
    $contentMatch = $notes->create(
        'Встреча',
        "Переплан отпуска. 2план отпуска. Бизнес-план отпуска.\nСтрока: «Ёлка», 100%, C++",
        NoteColor::Default,
        null,
    );
    $notes->create(
        'Планы на отпуск',
        "Перепланировка. 2план отпуска. А\u{0301}план отпуска. \u{10400}план отпуска.",
        NoteColor::Default,
        null,
    );
    $connection->query(
        'INSERT INTO notes (user_id, title, content, color, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
        $owner->getData()['id'],
        'Старый план отпуска',
        'Запись про ЕЖА',
        NoteColor::Default->value,
        $oldDate,
        $oldDate,
    );
    $legacyId = (int) $connection->getInsertId();
    $user->login($reader);
    $foreignMatch = $notes->create('Чужой план отпуска', '', NoteColor::Default, null);
    Assert::same([$foreignMatch->id], $ids($notes->list(query: 'план отп')));
    $user->login($owner);

    // Поиск учитывает границы и цельность фразы, сохраняя пробелы и знаки внутри запроса.
    Assert::equal($notes->list(), $notes->list(query: " \t\n"));
    Assert::same([$contentMatch->id], $ids($notes->list(query: 'Строка: «ел')));
    Assert::same([$contentMatch->id], $ids($notes->list(query: 'БИЗНЕС-план')));
    Assert::same([$contentMatch->id], $ids($notes->list(query: 'ЁЛ')));
    Assert::same([$contentMatch->id], $ids($notes->list(query: '100%')));
    Assert::same([$contentMatch->id], $ids($notes->list(query: 'C++')));
    Assert::same([], $ids($notes->list(query: '100_')));
    Assert::same([], $ids($notes->list(query: 'план  отп')));
    Assert::same([], $ids($notes->list(query: 'еплан')));
    Assert::same([$legacyId], $ids($notes->list(query: 'ёжа')));

    // Отфильтрованные порции сохраняют обе сортировки и подсчитывают только доступные совпадения.
    $connection->query('UPDATE notes SET updated_at = ? WHERE user_id = ?', $oldDate, $owner->getData()['id']);
    $page = $notes->list(limit: 2, query: '  ПлАн ОтП  ');
    Assert::same([$legacyId, $contentMatch->id], $ids($page));
    Assert::same(3, $page['total']);
    Assert::true($page['has_more']);
    $page = $notes->list(limit: 2, offset: 2, query: 'план отп');
    Assert::same([$titleMatch->id], $ids($page));
    Assert::same(3, $page['total']);
    Assert::false($page['has_more']);
    Assert::same([$contentMatch->id, $titleMatch->id, $legacyId], $ids($notes->list(sort: 'title', query: 'план отп')));

    // Поиск видит правку после переподключения и перестаёт находить удалённую запись.
    $notes->update($titleMatch->id, 'Итог', 'Отчёт готов', NoteColor::Default, null);
    $connection->reconnect();
    Assert::same([$titleMatch->id], $ids($notes->list(query: 'отчет гот')));
    Assert::same([$legacyId, $contentMatch->id], $ids($notes->list(query: 'план отп')));
    Assert::true($notes->delete($titleMatch->id));
    Assert::same([], $ids($notes->list(query: 'отчет гот')));

    // Длинная фраза ищется буквально и не зависит от лимита размера регулярного выражения.
    $longPhrase = str_repeat('длинная ', 4_000) . 'запись';
    $longNote = $notes->create('Длинная запись', $longPhrase, NoteColor::Default, null);
    Assert::same([$longNote->id], $ids($notes->list(query: $longPhrase)));

    // Репозиторий отклоняет неположительные ID и недопустимые параметры списка.
    Assert::exception(fn() => $notes->find(0), InvalidArgumentException::class);
    Assert::exception(fn() => $notes->update(-1, 'Некорректный ID', '', NoteColor::Default, null), InvalidArgumentException::class);
    Assert::exception(fn() => $notes->delete(0), InvalidArgumentException::class);

    foreach ([['limit' => 0], ['limit' => 101], ['offset' => -1], ['sort' => 'color'], ['order' => 'up']] as $invalidOptions) {
        Assert::exception(fn() => $notes->list(...$invalidOptions), InvalidArgumentException::class);
    }

    // Учётная запись без числового ID не может получить список.
    $user->login(new SimpleIdentity('without-id@example.com'));
    Assert::exception($notes->list(...), NoteAccessDeniedException::class);

    // После выхода репозиторий отклоняет создание и чтение заметок.
    $user->login($owner);
    $user->logout();
    Assert::exception(fn() => $notes->create('Гостевая заметка', '', NoteColor::Default, null), NoteAccessDeniedException::class);
    Assert::exception(fn() => $notes->find($melon->id), NoteAccessDeniedException::class);

    $container->getByType(Nette\Http\Session::class)->close();
});
