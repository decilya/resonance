<?php

declare(strict_types=1);

namespace App\Module\Dashboard\UI\Http;

use App\Module\Dashboard\Application\ChartQuery;
use App\Module\Dashboard\Application\ChartQueryHandler;
use App\Module\Dashboard\Application\FilterStatsQuery;
use App\Module\Dashboard\Application\FilterStatsQueryHandler;
use App\Module\Dashboard\Application\StatsQuery;
use App\Module\Dashboard\Application\StatsQueryHandler;
use App\Shared\Domain\OwnerProviderInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Сводка на главной странице (TZ 10, «Сводка»): показатели, график по дням, причины отсева.
 */
final class DashboardController
{
    /**
     * @param OwnerProviderInterface $owner Владелец системы
     * @param StatsQueryHandler $statsHandler Показатели за сегодня и общие
     * @param ChartQueryHandler $chartHandler График по дням
     * @param FilterStatsQueryHandler $filterStatsHandler Причины отсева
     */
    public function __construct(
        private readonly OwnerProviderInterface $owner,
        private readonly StatsQueryHandler $statsHandler,
        private readonly ChartQueryHandler $chartHandler,
        private readonly FilterStatsQueryHandler $filterStatsHandler,
    ) {
    }

    /**
     * GET /dashboard/stats — показатели за сегодня и общие.
     *
     * @return JsonResponse Показатели в camelCase
     */
    #[Route('/api/v1/dashboard/stats', name: 'api_dashboard_stats', methods: ['GET'])]
    public function stats(): JsonResponse
    {
        $stats = $this->statsHandler->getStats(new StatsQuery($this->owner->ownerId()));

        return new JsonResponse([
            'sentToday' => $stats->sentToday,
            'rejectedByRulesToday' => $stats->rejectedByRulesToday,
            'rejectedByModelToday' => $stats->rejectedByModelToday,
            'invitationsToday' => $stats->invitationsToday,
            'sentLast24Hours' => $stats->sentLast24Hours,
            'remainingToLimit' => $stats->remainingToLimit,
            'totalSent' => $stats->totalSent,
            'totalInvitations' => $stats->totalInvitations,
            'invitationRatePercent' => $stats->invitationRatePercent,
        ]);
    }

    /**
     * GET /dashboard/chart?days=30 — отправки и приглашения по дням.
     *
     * @param DaysQuery $period Период в днях
     * @return JsonResponse Точки графика от старого дня к новому
     */
    #[Route('/api/v1/dashboard/chart', name: 'api_dashboard_chart', methods: ['GET'])]
    public function chart(#[MapQueryString] DaysQuery $period = new DaysQuery()): JsonResponse
    {
        $chart = $this->chartHandler->getChart(new ChartQuery($this->owner->ownerId(), $period->days));

        return new JsonResponse(['points' => array_map(
            static fn ($point): array => ['date' => $point->date, 'sent' => $point->sent, 'invitations' => $point->invitations],
            $chart->points,
        )]);
    }

    /**
     * GET /dashboard/filter-stats?days=30 — причины отсева с количеством.
     *
     * @param DaysQuery $period Период в днях
     * @return JsonResponse Причины по убыванию количества и общий итог
     */
    #[Route('/api/v1/dashboard/filter-stats', name: 'api_dashboard_filter_stats', methods: ['GET'])]
    public function filterStats(#[MapQueryString] DaysQuery $period = new DaysQuery()): JsonResponse
    {
        $stats = $this->filterStatsHandler->getFilterStats(new FilterStatsQuery($this->owner->ownerId(), $period->days));

        return new JsonResponse([
            'entries' => array_map(static fn ($entry): array => ['reason' => $entry->reason, 'count' => $entry->count], $stats->entries),
            'totalRejected' => $stats->totalRejected,
        ]);
    }
}
