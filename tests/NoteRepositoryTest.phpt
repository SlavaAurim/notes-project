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

    // Для новой записи поисковое поле заголовка пустое.
    Assert::same('', $connection->fetchField('SELECT search_title FROM notes WHERE id = ?', $apple->id));

    // Другой пользователь видит только свою заметку и получает отказ при изменении чужой.
    $user->login($reader);
    $foreign = $notes->create('Ананас', '', NoteColor::Sand, null);
    Assert::same(27, $foreign->userId);
    Assert::same(1, $notes->list()['total']);
    Assert::null($notes->find($apple->id));
    Assert::exception(fn () => $notes->delete($apple->id), NoteAccessDeniedException::class);
    Assert::exception(fn () => $notes->update($apple->id, 'Чужая правка', '', NoteColor::Pink, null), NoteAccessDeniedException::class);

    // Администратор также получает пустой список и отказ при удалении чужой заметки.
    $user->login($admin);
    Assert::same(['items' => [], 'total' => 0, 'has_more' => false], $notes->list());
    Assert::null($notes->find($apple->id));
    Assert::exception(fn () => $notes->delete($apple->id), NoteAccessDeniedException::class);

    // После смены пользователя владелец снова может прочитать свою заметку.
    $user->login($owner);
    Assert::equal($apple, $notes->find($apple->id));

    $ids = static fn (array $page): array => array_map(static fn (Note $note): int => $note->id, $page['items']);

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

    // Репозиторий отклоняет неположительные ID и недопустимые параметры списка.
    Assert::exception(fn () => $notes->find(0), InvalidArgumentException::class);
    Assert::exception(fn () => $notes->update(-1, 'Некорректный ID', '', NoteColor::Default, null), InvalidArgumentException::class);
    Assert::exception(fn () => $notes->delete(0), InvalidArgumentException::class);

    foreach ([['limit' => 0], ['limit' => 101], ['offset' => -1], ['sort' => 'color'], ['order' => 'up']] as $invalidOptions) {
        Assert::exception(fn () => $notes->list(...$invalidOptions), InvalidArgumentException::class);
    }

    // Учётная запись без числового ID не может получить список.
    $user->login(new SimpleIdentity('without-id@example.com'));
    Assert::exception($notes->list(...), NoteAccessDeniedException::class);

    // После выхода репозиторий отклоняет создание и чтение заметок.
    $user->login($owner);
    $user->logout();
    Assert::exception(fn () => $notes->create('Гостевая заметка', '', NoteColor::Default, null), NoteAccessDeniedException::class);
    Assert::exception(fn () => $notes->find($melon->id), NoteAccessDeniedException::class);

    $container->getByType(Nette\Http\Session::class)->close();
});
