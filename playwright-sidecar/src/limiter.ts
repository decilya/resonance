/**
 * Ограничитель одновременных браузерных окружений: лишние обращения ждут очереди (TZ 13: не более двух контекстов).
 * Место освобождается, только когда работа действительно закончилась, даже если вызывающий уже перестал её ждать.
 */
export class ContextLimiter {
    private active = 0;
    private readonly waiting: Array<() => void> = [];

    constructor(private readonly maxConcurrent: number) {}

    /** Сколько окружений открыто прямо сейчас. */
    get activeCount(): number {
        return this.active;
    }

    /** Выполняет работу, когда есть свободное место. */
    async run<T>(work: () => Promise<T>): Promise<T> {
        if (this.active >= this.maxConcurrent) {
            await new Promise<void>((resolve) => this.waiting.push(resolve));
        } else {
            this.active += 1;
        }
        try {
            return await work();
        } finally {
            const next = this.waiting.shift();
            if (next === undefined) {
                this.active -= 1;
            } else {
                // Место передаётся следующему по очереди без освобождения: счётчик остаётся прежним.
                next();
            }
        }
    }
}
