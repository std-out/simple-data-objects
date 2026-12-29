<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Laravel\Console;

use Illuminate\Console\View\Components\Factory;

/** @internal */
final class DecimalColumnsNotice
{
    /** @param  list<array{name: string, type_name: string, nullable: bool}>  $columns */
    public static function show(Factory $components, array $columns): void
    {
        $decimals = array_filter(
            $columns,
            static fn (array $column): bool => in_array($column['type_name'], ['decimal', 'numeric'], true),
        );

        if ($decimals !== []) {
            $components->info(sprintf(
                'Decimal columns [%s] are generated as string to keep every digit. Consider MoneyCast with a Money property for amounts of money, or FloatCast with a float property where rounding is acceptable.',
                implode(', ', array_column($decimals, 'name')),
            ));
        }
    }
}
