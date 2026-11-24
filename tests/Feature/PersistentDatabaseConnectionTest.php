<?php

namespace Tests\Feature;

use PDO;
use Tests\TestCase;

class PersistentDatabaseConnectionTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->setEnv(null);

        parent::tearDown();
    }

    public function test_pgsql_uses_persistent_connections_when_db_persistent_is_true(): void
    {
        $this->setEnv('true');

        $this->assertSame([PDO::ATTR_PERSISTENT => true], $this->pgsqlOptions());
    }

    public function test_persistent_connections_are_off_by_default(): void
    {
        $this->setEnv(null);

        $this->assertSame([], $this->pgsqlOptions());
    }

    public function test_the_string_false_keeps_them_off(): void
    {
        $this->setEnv('false');

        $this->assertSame([], $this->pgsqlOptions());
    }

    public function test_the_loaded_config_has_no_persistent_option_in_tests(): void
    {
        $this->assertArrayNotHasKey(PDO::ATTR_PERSISTENT, config('database.connections.pgsql.options'));
    }

    /**
     * @return array<int, mixed>
     */
    private function pgsqlOptions(): array
    {
        $config = require config_path('database.php');

        return $config['connections']['pgsql']['options'];
    }

    private function setEnv(?string $value): void
    {
        if ($value === null) {
            putenv('DB_PERSISTENT');
            unset($_ENV['DB_PERSISTENT'], $_SERVER['DB_PERSISTENT']);

            return;
        }

        putenv("DB_PERSISTENT={$value}");
        $_ENV['DB_PERSISTENT'] = $_SERVER['DB_PERSISTENT'] = $value;
    }
}
