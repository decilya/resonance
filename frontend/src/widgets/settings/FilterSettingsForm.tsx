import { useState, type FormEvent } from 'react';
import { useFilterSettings } from '../../api/queries';
import type { FilterSettings } from '../../api/schemas/settings';
import { joinLines, parseLines } from '../../lib/format';
import { MutationError, QueryState } from '../QueryState';

function Form({ initial }: { initial: FilterSettings }) {
    const { save } = useFilterSettings();
    const [minSalary, setMinSalary] = useState(initial.minSalary === null ? '' : String(initial.minSalary));
    const [allowUnspecifiedSalary, setAllowUnspecifiedSalary] = useState(initial.allowUnspecifiedSalary);
    const [cities, setCities] = useState(joinLines(initial.cities));
    const [stopWords, setStopWords] = useState(joinLines(initial.stopWords));
    const [excludedCompanies, setExcludedCompanies] = useState(joinLines(initial.excludedCompanies));
    const [aiFilterEnabled, setAiFilterEnabled] = useState(initial.aiFilterEnabled);
    const [aiFilterPrompt, setAiFilterPrompt] = useState(initial.aiFilterPrompt);

    function submit(event: FormEvent) {
        event.preventDefault();
        save.mutate({
            minSalary: minSalary.trim() === '' ? null : Number(minSalary),
            allowUnspecifiedSalary,
            cities: parseLines(cities),
            workFormats: initial.workFormats,
            employmentTypes: initial.employmentTypes,
            stopWords: parseLines(stopWords),
            excludedCompanies: parseLines(excludedCompanies),
            aiFilterEnabled,
            aiFilterPrompt,
        });
    }

    return (
        <form className="card" onSubmit={submit}>
            <h2>Отбор вакансий</h2>
            <label>Минимальная зарплата ({initial.minSalaryCurrency})<input type="number" min={0} value={minSalary} onChange={(event) => setMinSalary(event.target.value)} /></label>
            <label><input type="checkbox" checked={allowUnspecifiedSalary} onChange={(event) => setAllowUnspecifiedSalary(event.target.checked)} />Пропускать вакансии без зарплаты</label>
            <label>Города (по одному в строке)<textarea rows={3} value={cities} onChange={(event) => setCities(event.target.value)} /></label>
            <label>Стоп-слова (по одному в строке)<textarea rows={3} value={stopWords} onChange={(event) => setStopWords(event.target.value)} /></label>
            <label>Исключённые компании (по одной в строке)<textarea rows={3} value={excludedCompanies} onChange={(event) => setExcludedCompanies(event.target.value)} /></label>
            <label><input type="checkbox" checked={aiFilterEnabled} onChange={(event) => setAiFilterEnabled(event.target.checked)} />Оценивать вакансии моделью</label>
            <label>Правило для модели<textarea rows={4} value={aiFilterPrompt} onChange={(event) => setAiFilterPrompt(event.target.value)} /></label>
            <button type="submit" disabled={save.isPending}>Сохранить отбор</button>
            {save.isSuccess && <p role="status">Сохранено</p>}
            <MutationError error={save.error} />
        </form>
    );
}

export function FilterSettingsForm() {
    const { query } = useFilterSettings();

    return <QueryState query={query}>{(settings) => <Form initial={settings} />}</QueryState>;
}
