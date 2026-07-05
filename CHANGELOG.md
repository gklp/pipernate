# Changelog

All notable changes to this project will be documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [2.0.0] - 2026-07-05

Ground-up rewrite for PHP 8.2+. The v1 spirit (Criteria, Model, the ORM entry
point) survives; everything else is new.

### Added
- **Four databases** behind one grammar abstraction: MySQL, MariaDB, PostgreSQL
  (`INSERT … RETURNING`, `t`/`f` booleans) and SQLite — same model and query code
  on all of them.
- **Fluent Criteria query API** — `where` (string/enum operator or typed
  helpers), `whereNull`/`in`/`like`/`between` + negated twins, `whereAny`/
  `whereAll` OR-groups with arbitrary nesting, ordering/limit/projection,
  `list`/`single`/`exists`/`count`/`sum`/`max`/`min`/`paginate` terminals, and
  criteria-based bulk `update()`/`delete()`.
- **Relations** — JPA-style `#[ManyToOne]`/`#[OneToMany]`/`#[OneToOne]`/
  `#[ManyToMany]` attributes with eager (`with()`, batched, N+1-free), nested
  dot-notation, and lazy loading.
- **Models** — attribute-based mapping (`#[Table]`, `#[Id]`), typed-property
  hydration, `#[Cast]` (json/datetime/backed-enum with type inference),
  `#[Timestamps]`.
- **Writes** — `save()` with generated-id write-back, `saveAll()` single-statement
  bulk insert with automatic chunking, `upsert()` (`ON DUPLICATE KEY` /
  `ON CONFLICT`), primary-key `update()`/`delete()`.
- **Transactions** — closure-based `transaction()` with savepoint nesting and
  cache invalidation deferred to the outermost commit.
- **Native SQL** — `sql()` with positional or named parameters, model hydration,
  `scalar()`, multi-result-set `listSets()`, and full stored-procedure support
  (IN/OUT parameters, cursor hygiene).
- **Caching** — opt-in per-query result cache with per-table version
  invalidation; Array, File and dependency-free socket-based Memcached backends.
- **Resilience** — automatic one-shot reconnect on lost connections (never inside
  a transaction).
- **Security** — prepared statements everywhere, identifier validation,
  `#[\SensitiveParameter]` passwords, credential-free error messages.
- **Tooling** — model generator CLI (`bin/pipernate generate:models`), PHPStan
  level max, GitHub Actions CI (PHP 8.2–8.4 matrix + real-database e2e suite).

### Changed
- License changed to Apache-2.0.
- Requires PHP 8.2+ with PDO (the legacy `mysql_*`-based v1 no longer runs on
  any supported PHP and lives only in git history).
