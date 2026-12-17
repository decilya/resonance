import http from 'node:http';
import {MAX_CONCURRENT_CONTEXTS, PORT, driverKind, selectorsProfile} from './config.js';
import {createApp} from './app.js';
import type {HhDriver} from './hh/driver.js';
import {PlaywrightDriver} from './hh/playwrightDriver.js';
import {loadSelectors} from './hh/selectors.js';
import {StubDriver} from './hh/stubDriver.js';
import {ContextLimiter} from './limiter.js';
import {TelegramStepFailureNotifier} from './notifier.js';

// Точка сборки процесса: драйвер, ограничитель окружений, уведомления и HTTP-сервер.
const playwrightDriver = driverKind() === 'playwright' ? new PlaywrightDriver(loadSelectors(selectorsProfile())) : null;
const driver: HhDriver = playwrightDriver ?? new StubDriver();
const notifier = new TelegramStepFailureNotifier(process.env['TELEGRAM_BOT_TOKEN'] ?? '', process.env['TELEGRAM_CHAT_ID'] ?? '');

const server = http.createServer(createApp(driver, new ContextLimiter(MAX_CONCURRENT_CONTEXTS), notifier));
server.listen(PORT, () => console.log(`playwright sidecar слушает порт ${PORT} (драйвер: ${driverKind()}, адреса: ${selectorsProfile()})`));

// Остановка по сигналу: закрываем сервер и браузер, текущие запросы дорабатывают.
for (const signal of ['SIGTERM', 'SIGINT'] as const) {
    process.on(signal, () => {
        server.close(() => {
            void (playwrightDriver?.close() ?? Promise.resolve()).finally(() => process.exit(0));
        });
    });
}
