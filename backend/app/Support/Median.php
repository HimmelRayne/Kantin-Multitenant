<?php

namespace App\Support;

final class Median
{
    /**
     * Median dari sekumpulan angka; null bila kosong.
     *
     * @param  array<int|float>  $values
     */
    public static function of(array $values): ?float
    {
        $count = count($values);
        if ($count === 0) {
            return null;
        }

        $sorted = array_values($values);
        sort($sorted, SORT_NUMERIC);
        $middle = intdiv($count, 2);

        if ($count % 2 === 1) {
            return (float) $sorted[$middle];
        }

        return ($sorted[$middle - 1] + $sorted[$middle]) / 2;
    }
}
