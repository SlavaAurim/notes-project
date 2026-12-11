<?php

declare(strict_types=1);

namespace App;

use Nette\Neon\Neon;
use Nette\Security\SimpleIdentity;

final class DemoUsers
{
    public function __construct(private readonly string $configFile)
    {
    }

    /** @return list<array{email: string, name: string}> */
    public function options(): array
    {
        $options = [];
        foreach ($this->users() as $email => $user) {
            $options[] = ['email' => $email, 'name' => (string) ($user['data']['name'] ?? $email)];
        }

        return $options;
    }

    public function identity(string $email): ?SimpleIdentity
    {
        foreach ($this->users() as $configuredEmail => $user) {
            if (strcasecmp($configuredEmail, $email) === 0) {
                return new SimpleIdentity($configuredEmail, $user['roles'] ?? null, $user['data'] ?? []);
            }
        }

        return null;
    }

    /** @return array<string, array<string, mixed>> */
    private function users(): array
    {
        if (!is_file($this->configFile)) {
            return [];
        }

        $config = Neon::decodeFile($this->configFile);
        $users = $config['security']['users'] ?? [];
        foreach ($users as $email => $user) {
            if (!is_array($user)) {
                $users[$email] = ['password' => $user];
            }
        }

        return $users;
    }
}
