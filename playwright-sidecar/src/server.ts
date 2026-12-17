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
const browserDriver = driverKind() === 'playwright' ? new PlaywrightDriver(loadSelectors(selectorsProfile())) : null;
const driver: HhDriver = browserDriver ?? new StubDriver();
const notifier = new TelegramStepFailureNotifier(process.env['TELEGRAM_BOT_TOKEN'] ?? '', process.env['TELEGRAM_CHAT_ID'] ?? '');

const server = http.createServer(createApp(driver, new ContextLimiter(MAX_CONCURRENT_CONTEXTS), notifier));
server.listen(PORT, () => console.log(`playwright sidecar слушает порт ${PORT} (драйвер: ${driverKind()}, адреса: ${selectorsProfile()})`));

// Остановка по сигналу: перестаём принимать обращения, дорабатываем начатые, закрываем браузер.
async function shutDown(): Promise<void> {
    await new Promise<void>((resolve) => server.close(() => resolve()));
    await browserDriver?.close();
    process.exit(0);
}
process.on('SIGTERM', () => void shutDown());
process.on('SIGINT', () => void shutDown());
