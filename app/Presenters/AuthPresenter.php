<?php

declare(strict_types=1);

namespace App\Presenters;

use App\DemoUsers;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\UI\Presenter;
use Nette\Security\AuthenticationException;
use Nette\Security\Authenticator;

final class AuthPresenter extends Presenter
{
    public function __construct(
        private readonly bool $demoMode,
        private readonly DemoUsers $demoUsers,
    ) {
    }

    public function actionLogin(): void
    {
        $httpRequest = $this->getHttpRequest();
        if (!$httpRequest->isMethod('POST')) {
            $this->rejectMethod('POST');
        }

        $user = $this->getUser();
        if ($user->getAuthenticatorIfExists() === null) {
            $this->getHttpResponse()->setCode(503);
            $this->sendResponse(new JsonResponse([
                'error' => 'Вход пока недоступен. Пользователи не настроены.',
            ]));
        }

        $rawBody = (string) $httpRequest->getRawBody();
        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            $data = $httpRequest->getPost();
        }

        $email = trim((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        if ($email === '') {
            $this->getHttpResponse()->setCode(422);
            $this->sendResponse(new JsonResponse([
                'error' => 'Введите адрес электронной почты',
                'field' => 'email',
            ]));
        }

        if ($password === '') {
            $this->getHttpResponse()->setCode(422);
            $this->sendResponse(new JsonResponse([
                'error' => 'Введите пароль',
                'field' => 'password',
            ]));
        }

        try {
            if ($this->demoMode) {
                $identity = $this->demoUsers->identity($email);
                if ($identity === null) {
                    throw new AuthenticationException('User not found.', Authenticator::IdentityNotFound);
                }
                $user->login($identity);
            } else {
                $user->login($email, $password);
            }
        } catch (AuthenticationException $e) {
            $code = $e->getCode();
            $field = match ($code) {
                Authenticator::IdentityNotFound => 'email',
                Authenticator::InvalidCredential => 'password',
                default => 'email',
            };
            $message = match ($code) {
                Authenticator::IdentityNotFound => 'Пользователь с таким email не найден',
                Authenticator::InvalidCredential => 'Неверный пароль',
                default => 'Ошибка авторизации',
            };

            $this->getHttpResponse()->setCode(401);
            $this->sendResponse(new JsonResponse([
                'error' => $message,
                'field' => $field,
            ]));
        }

        $identity = $user->getIdentity();
        $roles = $identity?->getRoles() ?? [];
        $role = $roles[0] ?? 'user';
        $name = (string) ($identity?->getData()['name'] ?? $email);

        $this->sendResponse(new JsonResponse([
            'user' => [
                'email' => (string) $identity?->getId(),
                'name' => $name,
                'role' => $role,
            ],
        ]));
    }

    public function actionLogout(): void
    {
        if (!$this->getHttpRequest()->isMethod('POST')) {
            $this->rejectMethod('POST');
        }

        $this->getUser()->logout(true);

        $this->sendResponse(new JsonResponse([
            'ok' => true,
        ]));
    }

    public function actionSession(): void
    {
        if (!$this->getHttpRequest()->isMethod('GET')) {
            $this->rejectMethod('GET');
        }

        $user = $this->getUser();
        if (!$user->isLoggedIn()) {
            $this->getHttpResponse()->setCode(401);
            $this->sendResponse(new JsonResponse([
                'authenticated' => false,
                'user' => null,
            ]));
        }

        $identity = $user->getIdentity();
        $roles = $identity?->getRoles() ?? [];
        $role = $roles[0] ?? 'user';
        $name = (string) ($identity?->getData()['name'] ?? $identity?->getId());

        $this->sendResponse(new JsonResponse([
            'authenticated' => true,
            'user' => [
                'email' => (string) $identity?->getId(),
                'name' => $name,
                'role' => $role,
            ],
        ]));
    }

    private function rejectMethod(string $allowedMethod): never
    {
        $this->getHttpResponse()->setCode(405);
        $this->getHttpResponse()->setHeader('Allow', $allowedMethod);
        $this->sendResponse(new JsonResponse([
            'error' => "Метод не поддерживается. Используйте $allowedMethod.",
        ]));
    }
}
