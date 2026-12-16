<?php

declare(strict_types=1);

namespace App\Module\Agent\UI\Http;

use App\Module\Agent\Application\AgentStatusQuery;
use App\Module\Agent\Application\AgentStatusQueryHandler;
use App\Module\Agent\Application\StartAgentHandler;
use App\Module\Agent\Application\StopAgentHandler;
use App\Shared\Domain\OwnerProviderInterface;
use DateTimeInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Управление помощником (TZ 10, «Помощник»): включить, выключить, посмотреть состояние.
 */
final class AgentController
{
    /**
     * @param OwnerProviderInterface $owner Владелец системы
     * @param StartAgentHandler $startHandler Включение
     * @param StopAgentHandler $stopHandler Выключение
     * @param AgentStatusQueryHandler $statusHandler Состояние
     */
    public function __construct(
        private readonly OwnerProviderInterface $owner,
        private readonly StartAgentHandler $startHandler,
        private readonly StopAgentHandler $stopHandler,
        private readonly AgentStatusQueryHandler $statusHandler,
    ) {
    }

    /**
     * POST /agent/start — включает помощника.
     *
     * @return JsonResponse (running, wasAlreadyRunning)
     */
    #[Route('/api/v1/agent/start', name: 'api_agent_start', methods: ['POST'])]
    public function start(): JsonResponse
    {
        $startOutcome = $this->startHandler->startAgent();

        return new JsonResponse(['running' => $startOutcome->running, 'wasAlreadyRunning' => $startOutcome->wasAlreadyRunning]);
    }

    /**
     * POST /agent/stop — выключает помощника.
     *
     * @return JsonResponse (running, wasRunning)
     */
    #[Route('/api/v1/agent/stop', name: 'api_agent_stop', methods: ['POST'])]
    public function stop(): JsonResponse
    {
        $stopOutcome = $this->stopHandler->stopAgent();

        return new JsonResponse(['running' => $stopOutcome->running, 'wasRunning' => $stopOutcome->wasRunning]);
    }

    /**
     * GET /agent/status — состояние помощника.
     *
     * @return JsonResponse Работа, последний цикл, отклики сегодня, отставания, очереди, сердцебиения, тревоги
     */
    #[Route('/api/v1/agent/status', name: 'api_agent_status', methods: ['GET'])]
    public function status(): JsonResponse
    {
        $status = $this->statusHandler->getStatus(new AgentStatusQuery($this->owner->ownerId()));

        return new JsonResponse([
            'running' => $status->running,
            'lastCycleAt' => $status->lastCycleAt?->format(DateTimeInterface::ATOM),
            'sentToday' => $status->sentToday,
            'consumerLags' => array_map(static fn ($lag): array => ['group' => $lag->group, 'lag' => $lag->lag], $status->consumerLags),
            'deadLetters' => array_map(static fn ($size): array => ['topic' => $size->topic, 'count' => $size->count], $status->deadLetters),
            'heartbeats' => array_map(static fn ($heartbeat): array => [
                'processName' => $heartbeat->processName,
                'lastBeatAt' => $heartbeat->lastBeatAt->format(DateTimeInterface::ATOM),
                'stale' => $heartbeat->stale,
            ], $status->heartbeats),
            'outboxBacklog' => $status->outboxBacklog,
            'parkedOutboxEvents' => $status->parkedOutboxEvents,
            'sendingPaused' => $status->sendingPaused,
            'sendingPauseReason' => $status->sendingPauseReason,
            'alerts' => $status->alerts,
        ]);
    }
}
