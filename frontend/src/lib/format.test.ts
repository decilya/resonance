import { describe, expect, it } from 'vitest';
import { barHeightPercent, formatSalary, isRetryable, joinLines, parseLines, replyStatusLabel } from './format';

describe('formatSalary', () => {
    it.each([
        [100000, 200000, 'RUR', '100 000 – 200 000 ₽'],
        [100000, null, 'RUR', 'от 100 000 ₽'],
        [null, 150000, 'USD', 'до 150 000 USD'],
        [null, null, 'RUR', 'не указана'],
    ])('%s–%s %s → %s', (from, to, currency, expected) => {
        expect(formatSalary(from, to, currency)).toBe(expected);
    });
});

describe('parseLines', () => {
    it('убирает пустые строки, пробелы по краям и дубликаты', () => {
        expect(parseLines(' Москва \n\nМосква\nКазань ')).toEqual(['Москва', 'Казань']);
    });

    it('обратное преобразование', () => {
        expect(joinLines(['a', 'b'])).toBe('a\nb');
    });
});

describe('isRetryable', () => {
    it('повторять можно только ошибку и предел', () => {
        expect(['error', 'limit'].every((status) => isRetryable(status as 'error' | 'limit'))).toBe(true);
        expect(isRetryable('sent')).toBe(false);
        expect(isRetryable('invitation')).toBe(false);
    });
});

describe('replyStatusLabel', () => {
    it('даёт русскую подпись', () => {
        expect(replyStatusLabel('invitation')).toBe('Приглашение');
    });
});

describe('barHeightPercent', () => {
    it('считает долю от наибольшего значения', () => {
        expect(barHeightPercent(5, 10)).toBe(50);
    });

    it('при нулевом максимуме — ноль', () => {
        expect(barHeightPercent(0, 0)).toBe(0);
    });
});
