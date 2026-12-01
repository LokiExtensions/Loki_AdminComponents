<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\Stub;

use Loki\AdminComponents\Provider\ArrayProviderInterface;

class SensitiveArrayProvider implements ArrayProviderInterface
{
    public function getColumns(): array
    {
        return [];
    }

    public function getData(): array
    {
        return [
            [
                'id' => 1,
                'username' => 'admin',
                'password' => 'abc:123',
                'rp_token' => 'secret-token',
                'rp_token_created_at' => '2026-01-01 00:00:00',
            ],
            [
                'id' => 2,
                'username' => 'editor',
                'password' => 'def:456',
                'rp_token' => 'other-token',
                'rp_token_created_at' => '2026-01-01 00:00:00',
            ],
        ];
    }

    public function getPrimaryKey(): string
    {
        return 'id';
    }
}
