<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Memoisasi per-request (in-memory) untuk pemeriksaan skema (`Schema::hasTable` /
 * `Schema::hasColumn`) dan lookup cache skalar panas (feature flags, platform settings,
 * app settings) agar tidak memicu puluhan/ratusan query berulang dalam satu HTTP request.
 */
final class SchemaTableCache
{
    /** @var array<string, bool> */
    private static array $tables = [];

    /** @var array<string, bool> */
    private static array $columns = [];

    /** @var array<string, array<string, mixed>> */
    private static array $memo = [];

    public static function has(string $table, ?string $connection = null): bool
    {
        try {
            return self::hasOrFail($table, $connection);
        } catch (Throwable) {
            return false;
        }
    }

    /** Teruskan kegagalan koneksi ke pemanggil yang menangani pelaporan sendiri. */
    public static function hasOrFail(string $table, ?string $connection = null): bool
    {
        $conn = $connection ?? DB::getDefaultConnection();
        $key = $conn.':'.strtolower($table);

        if (array_key_exists($key, self::$tables)) {
            return self::$tables[$key];
        }

        return self::$tables[$key] = $connection !== null
            ? Schema::connection($connection)->hasTable($table)
            : Schema::hasTable($table);
    }

    public static function hasColumn(string $table, string $column, ?string $connection = null): bool
    {
        $conn = $connection ?? DB::getDefaultConnection();
        $key = $conn.':'.strtolower($table).':'.strtolower($column);

        if (array_key_exists($key, self::$columns)) {
            return self::$columns[$key];
        }

        try {
            $exists = $connection !== null
                ? Schema::connection($connection)->hasColumn($table, $column)
                : Schema::hasColumn($table, $column);
        } catch (Throwable) {
            return false;
        }

        return self::$columns[$key] = $exists;
    }

    /**
     * Memoisasi nilai skalar/array dalam satu siklus HTTP request.
     *
     * @template T
     *
     * @param  callable(): T  $resolver
     * @return T
     */
    public static function remember(string $bucket, string $key, callable $resolver): mixed
    {
        if (isset(self::$memo[$bucket]) && array_key_exists($key, self::$memo[$bucket])) {
            return self::$memo[$bucket][$key];
        }

        return self::$memo[$bucket][$key] = $resolver();
    }

    public static function forget(string $bucket, ?string $key = null): void
    {
        if ($key === null) {
            unset(self::$memo[$bucket]);

            return;
        }

        unset(self::$memo[$bucket][$key]);
    }

    public static function flush(): void
    {
        self::$tables = [];
        self::$columns = [];
        self::$memo = [];
    }
}
