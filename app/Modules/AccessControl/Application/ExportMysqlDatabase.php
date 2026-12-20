<?php

namespace App\Modules\AccessControl\Application;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/** Export du schéma applicatif et de ses données depuis un instantané InnoDB en lecture seule. */
final class ExportMysqlDatabase
{
    private const TRANSIENT_TABLES = [
        'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'password_reset_tokens', 'sessions',
    ];

    public function write(string $path): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('MySQL est requis pour cet export.');
        }

        $pdo = $connection->getPdo();
        if ($pdo->inTransaction()) {
            throw new RuntimeException('L’export nécessite une connexion hors transaction.');
        }

        $timezone = $pdo->query('SELECT @@session.time_zone')->fetchColumn();
        $buffered = $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        $file = fopen($path, 'wb');
        if ($file === false) {
            throw new RuntimeException('Impossible d’ouvrir le fichier SQL.');
        }

        try {
            $pdo->exec("SET SESSION time_zone = '+00:00'");
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $pdo->beginTransaction();

            $this->append($file, <<<'SQL'
                -- Functional Builder | MySQL
                -- Importer dans une base vierge.
                SET NAMES utf8mb4;
                SET @fb_saved_time_zone = @@SESSION.time_zone, @fb_saved_sql_mode = @@SESSION.sql_mode, @fb_saved_foreign_keys = @@SESSION.foreign_key_checks;
                SET SESSION time_zone = '+00:00', SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO', SESSION foreign_key_checks = 0;

                SQL);

            $tables = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
            foreach ($tables as [$table, $type]) {
                if ($type !== 'BASE TABLE') {
                    throw new RuntimeException('Une vue ou un objet hors du schéma applicatif empêche cet export.');
                }

                $name = $this->identifier($table);
                $statement = $pdo->query("SHOW CREATE TABLE $name");
                $definition = $statement->fetch(PDO::FETCH_NUM)[1] ?? '';
                $statement->closeCursor();
                if (! preg_match('/\bENGINE=InnoDB\b/i', $definition)) {
                    throw new RuntimeException('Les tables à exporter doivent utiliser InnoDB.');
                }

                $this->append($file, "\n".$definition.";\n");
                if (! in_array($table, self::TRANSIENT_TABLES, true)) {
                    $this->writeRows($pdo, $file, $table);
                }
            }

            $pdo->commit();
            $this->append($file, "\nSET SESSION foreign_key_checks = @fb_saved_foreign_keys, SESSION sql_mode = @fb_saved_sql_mode, SESSION time_zone = @fb_saved_time_zone;\n");
            if (! fflush($file)) {
                throw new RuntimeException('Impossible de finaliser le fichier SQL.');
            }
        } finally {
            fclose($file);
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
            $pdo->exec('SET SESSION time_zone = '.$pdo->quote($timezone));
        }
    }

    /** @param resource $file */
    private function writeRows(PDO $pdo, $file, string $table): void
    {
        $name = $this->identifier($table);
        $columns = [];
        $binary = [];
        $selected = [];
        foreach ($pdo->query("SHOW FULL COLUMNS FROM $name")->fetchAll(PDO::FETCH_ASSOC) as $column) {
            if (preg_match('/\b(?:VIRTUAL|STORED) GENERATED\b/i', $column['Extra'])) {
                continue;
            }

            $field = $this->identifier($column['Field']);
            $columns[] = $field;
            $binary[] = preg_match('/^(?:varbinary|binary|(?:tiny|medium|long)?blob)\b/i', $column['Type']) === 1;
            // Keep the account, but require a new remember-me token after reinstallation.
            $selected[] = $table === 'users' && $column['Field'] === 'remember_token' ? 'NULL' : $field;
        }

        $prefix = "INSERT INTO $name (".implode(', ', $columns).') VALUES ';
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $rows = $pdo->query('SELECT '.implode(', ', $selected)." FROM $name");
            try {
                while (($row = $rows->fetch(PDO::FETCH_NUM)) !== false) {
                    $values = [];
                    foreach ($row as $index => $value) {
                        $values[] = $this->literal($value, $binary[$index]);
                    }
                    $this->append($file, $prefix.'('.implode(', ', $values).");\n");
                }
            } finally {
                $rows->closeCursor();
            }
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }
    }

    private function identifier(string $value): string
    {
        return '`'.str_replace('`', '``', $value).'`';
    }

    private function literal(mixed $value, bool $binary): string
    {
        if ($value === null) {
            return 'NULL';
        }

        // Encoding values as hex makes the dump independent of SQL string-escaping modes.
        $hex = "X'".bin2hex((string) $value)."'";

        return $binary ? $hex : "CONVERT($hex USING utf8mb4)";
    }

    /** @param resource $file */
    private function append($file, string $sql): void
    {
        if (fwrite($file, $sql) !== strlen($sql)) {
            throw new RuntimeException('L’écriture du fichier SQL a échoué.');
        }
    }
}
