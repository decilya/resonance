import type { ReplyStatus } from '../api/schemas/replies';

const REPLY_STATUS_LABELS: Record<ReplyStatus, string> = {
    queued: 'В очереди',
    sent: 'Отправлен',
    invitation: 'Приглашение',
    writing: 'Переписка',
    rejected: 'Отказ',
    error: 'Ошибка',
    limit: 'Предел',
    duplicate: 'Уже откликались',
};

export function replyStatusLabel(status: ReplyStatus): string {
    return REPLY_STATUS_LABELS[status];
}

/** Статусы, которые владелец может повторить вручную (ТЗ 8.5): «ошибка» и «предел». */
export function isRetryable(status: ReplyStatus): boolean {
    return status === 'error' || status === 'limit';
}

/** Зарплата «от — до» с валютой; обе границы пустые — «не указана». */
export function formatSalary(salaryFrom: number | null, salaryTo: number | null, currency: string | null = 'RUR'): string {
    const unit = currency === 'RUR' || currency === null ? '₽' : currency;
    const number = (value: number) => value.toLocaleString('ru-RU');
    if (salaryFrom !== null && salaryTo !== null) {
        return `${number(salaryFrom)} – ${number(salaryTo)} ${unit}`;
    }
    if (salaryFrom !== null) {
        return `от ${number(salaryFrom)} ${unit}`;
    }
    if (salaryTo !== null) {
        return `до ${number(salaryTo)} ${unit}`;
    }

    return 'не указана';
}

export function formatDateTime(iso: string): string {
    return new Date(iso).toLocaleString('ru-RU', { dateStyle: 'short', timeStyle: 'short' });
}

/** Строки из многострочного поля: без пустых и дубликатов, пробелы по краям убраны. */
export function parseLines(text: string): string[] {
    const lines = text.split('\n').map((line) => line.trim()).filter((line) => line !== '');

    return [...new Set(lines)];
}

export function joinLines(lines: readonly string[]): string {
    return lines.join('\n');
}

/** Высота столбика графика в процентах от наибольшего значения; при нуле везде — 0. */
export function barHeightPercent(value: number, maxValue: number): number {
    return maxValue === 0 ? 0 : Math.round((value / maxValue) * 100);
}
