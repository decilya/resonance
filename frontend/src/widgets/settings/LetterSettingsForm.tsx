import { useState, type FormEvent } from 'react';
import { useLetterSettings } from '../../api/queries';
import type { LetterSettings } from '../../api/schemas/settings';
import { MutationError, QueryState } from '../QueryState';

const TONE_LABELS: Record<LetterSettings['tone'], string> = { business_natural: 'Деловой, живой', friendly: 'Дружелюбный', formal: 'Официальный' };

function Form({ initial }: { initial: LetterSettings }) {
    const { save } = useLetterSettings();
    const [systemPrompt, setSystemPrompt] = useState(initial.systemPrompt);
    const [aiInstructions, setAiInstructions] = useState(initial.aiInstructions);
    const [tone, setTone] = useState(initial.tone);
    const [contacts, setContacts] = useState(initial.contacts);
    const [llmModel, setLlmModel] = useState(initial.llmModel);

    function submit(event: FormEvent) {
        event.preventDefault();
        save.mutate({ systemPrompt, aiInstructions, tone, contacts, llmModel });
    }

    return (
        <form className="card" onSubmit={submit}>
            <h2>Письма</h2>
            <label>Тон<select value={tone} onChange={(event) => setTone(event.target.value as LetterSettings['tone'])}>
                {(Object.keys(TONE_LABELS) as LetterSettings['tone'][]).map((option) => <option key={option} value={option}>{TONE_LABELS[option]}</option>)}
            </select></label>
            <label>Модель<input value={llmModel} onChange={(event) => setLlmModel(event.target.value)} /></label>
            <label>Контакты для письма<textarea rows={2} value={contacts} onChange={(event) => setContacts(event.target.value)} /></label>
            <label>Дополнительные указания<textarea rows={3} value={aiInstructions} onChange={(event) => setAiInstructions(event.target.value)} /></label>
            <label>Системная инструкция<textarea rows={8} value={systemPrompt} onChange={(event) => setSystemPrompt(event.target.value)} /></label>
            <button type="button" onClick={() => setSystemPrompt(initial.defaultSystemPrompt)}>Вернуть стандартную инструкцию</button>
            <button type="submit" disabled={save.isPending}>Сохранить письма</button>
            {save.isSuccess && <p role="status">Сохранено</p>}
            <MutationError error={save.error} />
        </form>
    );
}

export function LetterSettingsForm() {
    const { query } = useLetterSettings();

    return <QueryState query={query}>{(settings) => <Form initial={settings} />}</QueryState>;
}
