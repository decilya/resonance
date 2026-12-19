import { useDashboard } from '../api/queries';
import type { Chart } from '../api/schemas/dashboard';
import { barHeightPercent } from '../lib/format';
import { QueryState } from '../widgets/QueryState';

const CHART_DAYS = 14;

function SentChart({ chart }: { chart: Chart }) {
    const maxSent = Math.max(0, ...chart.points.map((point) => point.sent));

    return (
        <ol className="chart" aria-label="Отклики по дням">
            {chart.points.map((point) => (
                <li key={point.date} title={`${point.date}: отправлено ${point.sent}, приглашений ${point.invitations}`}>
                    <span className="bar" style={{ height: `${barHeightPercent(point.sent, maxSent)}%` }} />
                    <small>{point.date.slice(5)}</small>
                </li>
            ))}
        </ol>
    );
}

export function DashboardPage() {
    const { stats, chart, filterStats } = useDashboard(CHART_DAYS);

    return (
        <section>
            <h1>Сводка</h1>
            <QueryState query={stats}>
                {(today) => (
                    <dl className="card stats">
                        <dt>Отправлено сегодня</dt><dd>{today.sentToday}</dd>
                        <dt>Осталось до предела</dt><dd>{today.remainingToLimit}</dd>
                        <dt>Отсеяно правилами сегодня</dt><dd>{today.rejectedByRulesToday}</dd>
                        <dt>Отсеяно моделью сегодня</dt><dd>{today.rejectedByModelToday}</dd>
                        <dt>Приглашений сегодня</dt><dd>{today.invitationsToday}</dd>
                        <dt>Всего откликов</dt><dd>{today.totalSent}</dd>
                        <dt>Доля приглашений</dt><dd>{today.invitationRatePercent.toFixed(1)}%</dd>
                    </dl>
                )}
            </QueryState>
            <div className="card">
                <h2>Отклики за {CHART_DAYS} дней</h2>
                <QueryState query={chart}>{(points) => <SentChart chart={points} />}</QueryState>
            </div>
            <div className="card">
                <h2>Почему отсеяны вакансии</h2>
                <QueryState query={filterStats}>
                    {(reasons) =>
                        reasons.entries.length === 0 ? (
                            <p>Отсева пока нет.</p>
                        ) : (
                            <ul>{reasons.entries.map((entry) => <li key={entry.reason}>{entry.reason}: {entry.count}</li>)}</ul>
                        )
                    }
                </QueryState>
            </div>
        </section>
    );
}
