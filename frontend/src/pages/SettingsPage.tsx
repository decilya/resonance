import { useLlmProviders } from '../api/queries';
import { ErrorBoundary } from '../widgets/ErrorBoundary';
import { QueryState } from '../widgets/QueryState';
import { FilterSettingsForm } from '../widgets/settings/FilterSettingsForm';
import { LetterSettingsForm } from '../widgets/settings/LetterSettingsForm';
import { PacingSettingsForm } from '../widgets/settings/PacingSettingsForm';
import { ResumesBlock } from '../widgets/settings/ResumesBlock';
import { SearchQueriesBlock } from '../widgets/settings/SearchQueriesBlock';

function ProvidersBlock() {
    const providers = useLlmProviders();

    return (
        <div className="card">
            <h2>Модели</h2>
            <QueryState query={providers}>
                {(list) => (
                    <ul>
                        {list.items.map((provider) => (
                            <li key={provider.name}>
                                {provider.name} — {provider.isPaid ? 'платная' : 'локальная'}
                                {provider.circuitOpen && <strong className="error"> (временно отключена)</strong>}
                            </li>
                        ))}
                    </ul>
                )}
            </QueryState>
        </div>
    );
}

export function SettingsPage() {
    return (
        <section>
            <h1>Настройки</h1>
            <ErrorBoundary area="Поисковые фразы"><SearchQueriesBlock /></ErrorBoundary>
            <ErrorBoundary area="Резюме"><ResumesBlock /></ErrorBoundary>
            <ErrorBoundary area="Отбор вакансий"><FilterSettingsForm /></ErrorBoundary>
            <ErrorBoundary area="Письма"><LetterSettingsForm /></ErrorBoundary>
            <ErrorBoundary area="Темп откликов"><PacingSettingsForm /></ErrorBoundary>
            <ErrorBoundary area="Модели"><ProvidersBlock /></ErrorBoundary>
        </section>
    );
}
