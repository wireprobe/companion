<?php

namespace Wireprobe\Companion\Queries;

/**
 * Decides whether a statement's values are withheld (M6.2 §5, decision 16).
 * A statement is a credential row if it references a denylisted table
 * ANYWHERE — FROM, JOIN, INTO, UPDATE, a subquery — as an identifier, with the
 * connection's table prefix applied; a false positive withholds, never leaks.
 * In an auth provider's table, naming the remember-token or password column
 * withholds the statement whole. Nothing here relies on the normalizer.
 */
final class Classifier
{
    public function __construct(private readonly CredentialTables $tables) {}

    /** @return array{withheld: string, table: string, column?: string, sql_kept: bool}|null */
    public function classify(SqlScanner $scan, string $prefix): ?array
    {
        $identifiers = array_flip($scan->identifiers);
        $prefix = strtolower($prefix);

        $match = fn (array $set) => $this->find($identifiers, array_keys($set), $prefix);

        $table = $match($this->tables->framework());
        $reason = 'credentials';
        if ($table === null && ($table = $match($this->tables->application())) !== null) {
            $reason = 'app_rule';
        }

        $column = null;
        if ($table === null) {
            foreach ($this->tables->authColumns() as $auth) {
                if ($this->find($identifiers, [$auth['table']], $prefix) === null) {
                    continue;
                }
                foreach ($auth['columns'] as $candidate) {
                    if (isset($identifiers[$candidate])) {
                        [$table, $column, $reason] = [$auth['table'], $candidate, 'credentials'];
                        break 2;
                    }
                }
            }
        }

        if ($table === null) {
            return null;
        }

        $row = ['withheld' => $reason, 'table' => $table, 'sql_kept' => $scan->literalFree()];
        if ($column !== null) {
            $row['column'] = $column;
        }

        return $row;
    }

    /**
     * @param  array<string, int>  $identifiers
     * @param  list<string>  $tables
     */
    private function find(array $identifiers, array $tables, string $prefix): ?string
    {
        foreach ($tables as $table) {
            if (isset($identifiers[$table]) || ($prefix !== '' && isset($identifiers[$prefix.$table]))) {
                return $table;
            }
        }

        return null;
    }
}
