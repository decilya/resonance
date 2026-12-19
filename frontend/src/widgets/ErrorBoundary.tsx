import { Component, type ErrorInfo, type ReactNode } from 'react';

interface Props {
    children: ReactNode;
    /** Название участка: показывается в сообщении, чтобы было понятно, что именно сломалось. */
    area: string;
}

/** Граница ошибок отрисовки: один сломанный блок не роняет всю страницу. */
export class ErrorBoundary extends Component<Props, { failed: boolean }> {
    state = { failed: false };

    static getDerivedStateFromError(): { failed: boolean } {
        return { failed: true };
    }

    componentDidCatch(error: Error, info: ErrorInfo): void {
        console.error(`Сбой отрисовки: ${this.props.area}`, error, info.componentStack);
    }

    render(): ReactNode {
        if (this.state.failed) {
            return (
                <div role="alert" className="card error">
                    Не удалось показать «{this.props.area}». Обновите страницу.
                </div>
            );
        }

        return this.props.children;
    }
}
