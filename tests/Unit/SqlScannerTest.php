<?php

use Wireprobe\Companion\Queries\SqlScanner;

describe('the normalizer', function () {
    it('blanks single-quoted contents, so inlined strings group', function () {
        $a = SqlScanner::scan("select * from orders where ref = 'AB-1042'", 'sqlite')->normalized;
        $b = SqlScanner::scan("select * from orders where ref = 'AB-1043'", 'sqlite')->normalized;

        expect($a)->toBe("select * from orders where ref = '?'")->and($a)->toBe($b);
    });

    it('handles a doubled quote, and a backslash escape on MySQL only', function () {
        expect(SqlScanner::scan("select 'it''s', 1", 'pgsql')->normalized)->toBe("select '?', 1")
            ->and(SqlScanner::scan("select 'it\\'s', 1", 'mysql')->normalized)->toBe("select '?', 1");
    });

    it('leaves builder placeholders, identifiers and numbers alone', function () {
        $sql = 'select * from "users" where "id" = ? limit 1';

        expect(SqlScanner::scan($sql, 'sqlite')->normalized)->toBe($sql);
    });

    // The documented gaps: each costs a missed merge on an ordinary row, and
    // this test fails the day one of them closes, so the docs get updated.
    it('does not catch the documented gaps', function (string $driver, string $a, string $b) {
        expect(SqlScanner::scan($a, $driver)->normalized)->not->toBe(SqlScanner::scan($b, $driver)->normalized);
    })->with([
        'Postgres dollar-quoting' => ['pgsql', 'select $$a$$', 'select $$b$$'],
        'MySQL double-quoted strings' => ['mysql', 'select "a"', 'select "b"'],
        'values inside comments' => ['sqlite', 'select 1 -- a', 'select 1 -- b'],
        'bare numeric literals' => ['sqlite', 'select * from ships where id = 1', 'select * from ships where id = 2'],
    ]);
});

describe('identifiers', function () {
    it('reads every identifier outside literals, quoted the dialect\'s way', function (string $driver, string $sql) {
        expect(SqlScanner::scan($sql, $driver)->identifiers)->toContain('sessions');
    })->with([
        'MySQL backticks' => ['mysql', 'select * from `sessions` where `id` = ?'],
        'MariaDB backticks' => ['mariadb', 'select * from `sessions`'],
        'Postgres double quotes' => ['pgsql', 'select * from "sessions"'],
        'SQLite double quotes' => ['sqlite', 'select * from "sessions"'],
        'SQL Server brackets' => ['sqlsrv', 'select * from [sessions]'],
        'unquoted, from raw SQL' => ['sqlite', 'SELECT * FROM Sessions'],
        'schema-qualified' => ['pgsql', 'select * from "public"."sessions"'],
        'a join' => ['sqlite', 'select * from users join sessions on sessions.user_id = users.id'],
        'a subquery' => ['sqlite', 'select * from users where id in (select user_id from sessions)'],
    ]);

    it('does not read a string as an identifier', function () {
        expect(SqlScanner::scan("select * from logs where note = 'sessions'", 'sqlite')->identifiers)->not->toContain('sessions')
            ->and(SqlScanner::scan('select * from logs where note = "sessions"', 'mysql')->identifiers)->not->toContain('sessions');
    });
});

describe('the literal-free check', function () {
    it('passes a builder statement, numbers included', function () {
        expect(SqlScanner::scan('select * from "sessions" where "id" = ? limit 1', 'sqlite')->literalFree())->toBeTrue();
    });

    it('fails on any literal or comment the dialect allows', function (string $driver, string $sql) {
        expect(SqlScanner::scan($sql, $driver)->literalFree())->toBeFalse();
    })->with([
        'single-quoted' => ['sqlite', "select * from sessions where id = 'abc'"],
        'dollar-quoted on Postgres' => ['pgsql', 'select * from sessions where id = $$abc$$'],
        'tagged dollar-quoted' => ['pgsql', 'select * from sessions where id = $t$abc$t$'],
        'double-quoted on MySQL' => ['mysql', 'select * from sessions where id = "abc"'],
        'double-quoted on SQL Server' => ['sqlsrv', 'select * from sessions where id = "abc"'],
        'a line comment' => ['sqlite', "select * from sessions -- abc\n"],
        'a block comment' => ['sqlite', 'select * from sessions /* abc */'],
        'a MySQL hash comment' => ['mysql', "select * from sessions # abc\n"],
    ]);
});
