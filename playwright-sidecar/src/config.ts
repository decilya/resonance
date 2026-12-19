// Настройки вспомогательного браузерного процесса (TZ 13). Значения, которые нельзя менять без решения владельца,
// заданы константами; остальное берётся из окружения контейнера.

/** Порт, на котором процесс принимает обращения серверной части. */
export const PORT = 3001;

/** Одновременно открытых браузерных окружений не больше двух (TZ 13). */
export const MAX_CONCURRENT_CONTEXTS = 2;

/** Пауза между действиями на странице: от 300 до 900 миллисекунд (TZ 13). */
export const HUMAN_PAUSE_MIN_MS = 300;
export const HUMAN_PAUSE_MAX_MS = 900;

/** Таймаут обычного запроса и запроса входа, миллисекунд (TZ 13). */
export const REQUEST_TIMEOUT_MS = 30_000;
export const AUTH_TIMEOUT_MS = 60_000;

/** Наибольший размер тела запроса: данные браузера могут быть крупными, но не бесконечными. */
export const MAX_BODY_BYTES = 5 * 1024 * 1024;

/** Московский часовой пояс и русская локаль окружения браузера. */
export const BROWSER_TIMEZONE = 'Europe/Moscow';
export const BROWSER_LOCALE = 'ru-RU';

/** Обычный размер окна и агент браузера (без признаков автоматизации). */
export const VIEWPORT = {width: 1366, height: 768};
export const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

/** Адрес сайта: настоящий hh.ru либо заглушка в окружении проверок. */
export function hhBaseUrl(): string {
    return process.env['HH_BASE_URL'] ?? 'https://hh.ru';
}

/** Адрес JSON-методов чата hh.ru: настоящий chatik.hh.ru либо заглушка в окружении проверок. */
export function chatikBaseUrl(): string {
    return process.env['HH_CHATIK_URL'] ?? 'https://chatik.hh.ru';
}

/** Какой набор адресов элементов использовать: «hh» (настоящий сайт) или «stub» (заглушка hh-stub). */
export function selectorsProfile(): 'hh' | 'stub' {
    return process.env['HH_SELECTORS'] === 'stub' ? 'stub' : 'hh';
}

/** Какой драйвер поднять: «playwright» (браузер) или «stub» (детерминированные ответы без браузера, для контрактных тестов). */
export function driverKind(): 'playwright' | 'stub' {
    return process.env['SIDECAR_DRIVER'] === 'stub' ? 'stub' : 'playwright';
}
