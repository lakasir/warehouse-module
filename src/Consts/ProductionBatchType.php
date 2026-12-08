<?php

namespace Modules\Warehouse\Consts;

use Sheenazien8\Konstantiq\ConstanstAbstraction;

class ProductionBatchType extends ConstanstAbstraction
{
    const prepared = 'prepared';

    const started = 'started';

    const finished = 'finished';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::prepared => __('Warehouse::app.production_batches.status_prepared'),
            self::started => __('Warehouse::app.production_batches.status_started'),
            self::finished => __('Warehouse::app.production_batches.status_finished'),
        ];
    }

    public static function label(string $value): string
    {
        return self::labels()[$value] ?? $value;
    }
}
