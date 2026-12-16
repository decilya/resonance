<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

/**
 * Распределение по дням: точка на каждый день периода, от старого к новому.
 */
final class ChartResult
{
    /**
     * @param list<ChartPoint> $points Точки графика без пропусков
     */
    public function __construct(public readonly array $points)
    {
    }
}
