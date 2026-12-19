import { useAgentStatus, useAgentSwitch } from '../api/queries';
import { formatDateTime } from '../lib/format';
import { MutationError, QueryState } from '../widgets/QueryState';

export function AgentPage() {
    const status = useAgentStatus();
    const agentSwitch = useAgentSwitch();

    return (
        <section>
            <h1>Помощник</h1>
            <QueryState query={status}>
                {(agent) => (
                    <>
                        <div className="card">
                            <p>
                                Состояние: <strong>{agent.running ? 'работает' : 'остановлен'}</strong>
                            </p>
                            <p>Последний цикл: {agent.lastCycleAt === null ? 'ещё не было' : formatDateTime(agent.lastCycleAt)}</p>
                            <p>Отправлено сегодня: {agent.sentToday}</p>
                            {agent.sendingPaused && <p className="error">Отправка приостановлена: {agent.sendingPauseReason}</p>}
                            <button type="button" onClick={() => agentSwitch.mutate(agent.running ? 'stop' : 'start')} disabled={agentSwitch.isPending}>
                                {agent.running ? 'Остановить помощника' : 'Запустить помощника'}
                            </button>
                            <MutationError error={agentSwitch.error} />
                        </div>
                        {agent.alerts.length > 0 && (
                            <div className="card error" role="alert">
                                <h2>Требует внимания</h2>
                                <ul>{agent.alerts.map((alert) => <li key={alert}>{alert}</li>)}</ul>
                            </div>
                        )}
                        <div className="card">
                            <h2>Процессы</h2>
                            <ul>
                                {agent.heartbeats.map((beat) => (
                                    <li key={beat.processName}>
                                        {beat.processName}: {beat.stale ? 'не отвечает' : 'работает'} ({formatDateTime(beat.lastBeatAt)})
                                    </li>
                                ))}
                            </ul>
                            <h2>Отставание обработки</h2>
                            <ul>{agent.consumerLags.map((lag) => <li key={lag.group}>{lag.group}: {lag.lag}</li>)}</ul>
                            <h2>Очереди необработанных</h2>
                            <ul>{agent.deadLetters.map((queue) => <li key={queue.topic}>{queue.topic}: {queue.count}</li>)}</ul>
                            <p>Исходящих событий в очереди: {agent.outboxBacklog}, припаркованных: {agent.parkedOutboxEvents}</p>
                        </div>
                    </>
                )}
            </QueryState>
        </section>
    );
}
