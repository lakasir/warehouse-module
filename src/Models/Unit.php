<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Throwable;

class Unit extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'factor' => 'float',
    ];

    /**
     * The whole table, keyed by unit name. A recipe line reads a factor and a
     * family for every field render, so the (tiny, static) table is read once
     * per request rather than once per lookup.
     *
     * @var array<string, array{family: string, factor: float}>|null
     */
    private static ?array $map = null;

    /**
     * @return array<string, array{family: string, factor: float}>
     */
    public static function map(): array
    {
        if (self::$map !== null) {
            return self::$map;
        }

        try {
            return self::$map = self::query()
                ->get()
                ->mapWithKeys(fn (Unit $unit) => [(string) $unit->name => [
                    'family' => (string) $unit->family,
                    'factor' => (float) $unit->factor,
                ]])
                ->all();
        } catch (Throwable) {
            return self::$map = [];
        }
    }

    public static function factor(string $unit): ?float
    {
        return self::map()[$unit]['factor'] ?? null;
    }

    public static function family(string $unit): ?string
    {
        return self::map()[$unit]['family'] ?? null;
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::$map = null);
        static::deleted(fn () => self::$map = null);
    }
}
