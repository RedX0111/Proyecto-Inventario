<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class SqlCompat
{
    /**
     * Operador de comparación insensible a mayúsculas/minúsculas nativo según el motor.
     */
    public static function ilikeOp(): string
    {
        return DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
    }

    /**
     * Registra funciones compatibles con PostgreSQL cuando se ejecuta sobre SQLite (PHPUnit).
     */
    public static function registerSqlitePolyfills(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $pdo = DB::connection()->getPdo();
        if (method_exists($pdo, 'sqliteCreateFunction')) {
            $pdo->sqliteCreateFunction(
                'REGEXP_REPLACE',
                static function (?string $subject, string $pattern, string $replacement, string $flags = ''): string {
                    $mods = str_contains($flags, 'i') ? 'iu' : 'u';
                    return (string) preg_replace('/' . $pattern . '/' . $mods, $replacement, (string) $subject);
                }
            );
        }
    }
}
