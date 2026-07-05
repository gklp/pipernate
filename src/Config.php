<?php

declare(strict_types=1);

namespace Pipernate;

use Pipernate\Exception\PipernateException;

/**
 * Immutable database configuration. Replaces the legacy define("DB_HOST", ...)
 * constants with a value object you pass to {@see Pipernate}.
 *
 * Prefer the mysql()/sqlite() factories over building a DSN by hand.
 */
final class Config
{
    /**
     * @param array<int, mixed> $pdoOptions        Extra PDO driver options, merged over the defaults.
     * @param ?int              $maxBindParameters Bind-parameter budget per statement, used by
     *                                             saveAll() chunking; null = the driver's default
     *                                             (60000 for MySQL/MariaDB/PostgreSQL, 999 for SQLite).
     */
    public function __construct(
        public readonly string $dsn,
        public readonly ?string $username = null,
        public readonly ?string $password = null,
        public readonly array $pdoOptions = [],
        public readonly ?int $maxBindParameters = null,
    ) {
        if ($maxBindParameters !== null && $maxBindParameters < 1) {
            throw new PipernateException('maxBindParameters must be >= 1.');
        }
    }

    /**
     * A copy of this config with a custom bind-parameter budget (chunk size
     * control for saveAll()):
     *
     *   $config = Config::mysql(...)->withMaxBindParameters(20000);
     */
    public function withMaxBindParameters(int $maxBindParameters): self
    {
        return new self($this->dsn, $this->username, $this->password, $this->pdoOptions, $maxBindParameters);
    }

    public static function mysql(
        string $host,
        string $database,
        string $username,
        #[\SensitiveParameter] string $password,
        int $port = 3306,
        string $charset = 'utf8mb4',
    ): self {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $database, $charset);

        return new self($dsn, $username, $password);
    }

    /**
     * MariaDB is wire-compatible with MySQL and uses the same pdo_mysql driver,
     * so this builds a mysql: DSN. Provided as a distinct factory for clarity.
     */
    public static function mariadb(
        string $host,
        string $database,
        string $username,
        #[\SensitiveParameter] string $password,
        int $port = 3306,
        string $charset = 'utf8mb4',
    ): self {
        return self::mysql($host, $database, $username, $password, $port, $charset);
    }

    public static function postgres(
        string $host,
        string $database,
        string $username,
        #[\SensitiveParameter] string $password,
        int $port = 5432,
    ): self {
        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $database);

        return new self($dsn, $username, $password);
    }

    public static function sqlite(string $path = ':memory:'): self
    {
        return new self('sqlite:' . $path);
    }

    /**
     * The driver scheme portion of the DSN ("mysql", "sqlite", ...).
     */
    public function driver(): string
    {
        return strstr($this->dsn, ':', true) ?: '';
    }
}
