import { useState, type FormEvent } from 'react';
import { useSearchQueries } from '../../api/queries';
import { MutationError, QueryState } from '../QueryState';

export function SearchQueriesBlock() {
    const { query, add, remove } = useSearchQueries();
    const [queryText, setQueryText] = useState('');

    function submit(event: FormEvent) {
        event.preventDefault();
        add.mutate(queryText, { onSuccess: () => setQueryText('') });
    }

    return (
        <div className="card">
            <h2>Поисковые фразы</h2>
            <QueryState query={query}>
                {(list) => (
                    <ul>
                        {list.items.map((searchQuery) => (
                            <li key={searchQuery.id}>
                                {searchQuery.queryText}{' '}
                                <button type="button" aria-label={`Удалить фразу ${searchQuery.queryText}`} onClick={() => remove.mutate(searchQuery.id)}>×</button>
                            </li>
                        ))}
                    </ul>
                )}
            </QueryState>
            <form onSubmit={submit}>
                <label>Новая фраза<input value={queryText} maxLength={255} onChange={(event) => setQueryText(event.target.value)} required /></label>
                <button type="submit" disabled={add.isPending}>Добавить</button>
            </form>
            <MutationError error={add.error ?? remove.error} />
        </div>
    );
}
