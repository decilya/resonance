import { useState } from 'react';
import { useResumes } from '../../api/queries';
import type { Resume } from '../../api/schemas/settings';
import { MutationError, QueryState } from '../QueryState';

function ResumeEditor({ resume }: { resume: Resume }) {
    const { save } = useResumes();
    const [text, setText] = useState(resume.text);
    const [isActive, setIsActive] = useState(resume.isActive);

    return (
        <li className="card">
            <h3>{resume.title}</h3>
            <label><input type="checkbox" checked={isActive} onChange={(event) => setIsActive(event.target.checked)} />Использовать для откликов</label>
            <label>Текст резюме для модели<textarea rows={6} value={text} onChange={(event) => setText(event.target.value)} /></label>
            <button type="button" onClick={() => save.mutate({ id: resume.id, title: resume.title, text, isActive })}>Сохранить резюме</button>
            {save.isSuccess && <p role="status">Сохранено</p>}
            <MutationError error={save.error} />
        </li>
    );
}

export function ResumesBlock() {
    const { query, sync } = useResumes();

    return (
        <div>
            <h2>Резюме</h2>
            <button type="button" onClick={() => sync.mutate()} disabled={sync.isPending}>Загрузить список с hh.ru</button>
            <MutationError error={sync.error} />
            <QueryState query={query}>
                {(list) => (list.items.length === 0 ? <p>Резюме пока нет.</p> : <ul className="plain">{list.items.map((resume) => <ResumeEditor key={resume.id} resume={resume} />)}</ul>)}
            </QueryState>
        </div>
    );
}
