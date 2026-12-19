import { useState } from 'react';
import { useTestLetter, useUpdateCodeWord, useVacancies } from '../api/queries';
import type { VacancyFilter, VacancySummary } from '../api/schemas/vacancies';
import { formatDateTime, formatSalary } from '../lib/format';
import { MutationError, QueryState } from '../widgets/QueryState';
import { Pager } from '../widgets/Pager';

const FILTER_LABELS: Record<VacancyFilter, string> = { all: 'Все', passed: 'Прошли отбор', rejected: 'Отсеяны' };

const EVALUATION_LABELS = { passed: 'прошла', rejected: 'отсеяна', pending: 'ждёт оценки' } as const;

function VacancyRow({ vacancy }: { vacancy: VacancySummary }) {
    const updateCodeWord = useUpdateCodeWord();
    const testLetter = useTestLetter();
    const [codeWord, setCodeWord] = useState(vacancy.codeWord ?? '');

    return (
        <li className="card">
            <h3><a href={vacancy.url} target="_blank" rel="noreferrer">{vacancy.title}</a></h3>
            <p>{vacancy.companyName} · {formatSalary(vacancy.salaryFrom, vacancy.salaryTo, vacancy.currency)} · {formatDateTime(vacancy.publishedAt)}</p>
            <p>
                Оценка: {EVALUATION_LABELS[vacancy.evaluation.state]}
                {vacancy.evaluation.reason !== null && <> — {vacancy.evaluation.reason}</>}
            </p>
            <label>
                Кодовое слово
                <input value={codeWord} maxLength={100} onChange={(event) => setCodeWord(event.target.value)} />
            </label>
            <button type="button" onClick={() => updateCodeWord.mutate({ vacancyId: vacancy.id, codeWord: codeWord.trim() === '' ? null : codeWord.trim() })}>
                Сохранить слово
            </button>
            <button type="button" onClick={() => testLetter.mutate(vacancy.id)} disabled={testLetter.isPending}>
                Проверить письмо
            </button>
            <MutationError error={updateCodeWord.error ?? testLetter.error} />
            {testLetter.data !== undefined && (
                <blockquote aria-label="Пробное письмо">
                    <p>{testLetter.data.letterText}</p>
                    <small>Модель: {testLetter.data.provider}</small>
                    {!testLetter.data.valid && <ul className="error">{testLetter.data.violations.map((violation) => <li key={violation}>{violation}</li>)}</ul>}
                </blockquote>
            )}
        </li>
    );
}

export function VacanciesPage() {
    const [filter, setFilter] = useState<VacancyFilter>('all');
    const [page, setPage] = useState(1);
    const vacancies = useVacancies(filter, page);

    return (
        <section>
            <h1>Вакансии</h1>
            <div role="group" aria-label="Фильтр вакансий">
                {(Object.keys(FILTER_LABELS) as VacancyFilter[]).map((option) => (
                    <button key={option} type="button" aria-pressed={filter === option} onClick={() => { setFilter(option); setPage(1); }}>
                        {FILTER_LABELS[option]}
                    </button>
                ))}
            </div>
            <QueryState query={vacancies}>
                {(list) => (
                    <>
                        {list.items.length === 0 ? <p>Вакансий нет.</p> : <ul className="plain">{list.items.map((vacancy) => <VacancyRow key={vacancy.id} vacancy={vacancy} />)}</ul>}
                        <Pager page={list.page} totalPages={list.totalPages} onChange={setPage} />
                    </>
                )}
            </QueryState>
        </section>
    );
}
