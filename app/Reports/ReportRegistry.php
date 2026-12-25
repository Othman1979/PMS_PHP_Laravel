<?php

namespace App\Reports;

use Illuminate\Support\Arr;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ReportRegistry
{
    /** @var list<class-string<Report>> in tab order */
    private const REPORTS = [
        RequestsReport::class,
        SummaryReport::class,
        TechniciansReport::class,
        CostsReport::class,
        EquipmentCostReport::class,
        FaultsReport::class,
        TopFailingReport::class,
        StockReport::class,
        FoodSafetyReport::class,
        CalibrationReport::class,
    ];

    public const DEFAULT = 'requests';

    /** @return list<Report> */
    public static function all(): array
    {
        return array_map(fn (string $class) => new $class, self::REPORTS);
    }

    public static function resolve(string $key): Report
    {
        return Arr::first(self::all(), fn (Report $report) => $report->key() === $key) ?? throw new NotFoundHttpException;
    }
}
