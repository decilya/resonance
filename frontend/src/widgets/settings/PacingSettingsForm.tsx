import { useState, type FormEvent } from 'react';
import { usePacingSettings } from '../../api/queries';
import type { PacingSettings } from '../../api/schemas/settings';
import { MutationError, QueryState } from '../QueryState';

function Form({ initial }: { initial: PacingSettings }) {
    const { save } = usePacingSettings();
    const [minGapSeconds, setMinGapSeconds] = useState(String(initial.minGapSeconds));
    const [maxGapSeconds, setMaxGapSeconds] = useState(String(initial.maxGapSeconds));
    const [nightPauseEnabled, setNightPauseEnabled] = useState(initial.nightPauseEnabled);

    function submit(event: FormEvent) {
        event.preventDefault();
        save.mutate({ minGapSeconds: Number(minGapSeconds), maxGapSeconds: Number(maxGapSeconds), nightPauseEnabled });
    }

    return (
        <form className="card" onSubmit={submit}>
            <h2>Темп откликов</h2>
            <label>Пауза между откликами от, секунд<input type="number" min={0} value={minGapSeconds} onChange={(event) => setMinGapSeconds(event.target.value)} /></label>
            <label>Пауза между откликами до, секунд<input type="number" min={0} value={maxGapSeconds} onChange={(event) => setMaxGapSeconds(event.target.value)} /></label>
            <label><input type="checkbox" checked={nightPauseEnabled} onChange={(event) => setNightPauseEnabled(event.target.checked)} />Не отправлять ночью</label>
            <button type="submit" disabled={save.isPending}>Сохранить темп</button>
            {save.isSuccess && <p role="status">Сохранено</p>}
            <MutationError error={save.error} />
        </form>
    );
}

export function PacingSettingsForm() {
    const { query } = usePacingSettings();

    return <QueryState query={query}>{(settings) => <Form initial={settings} />}</QueryState>;
}
