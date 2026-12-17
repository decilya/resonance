/** Уведомление владельцу о сбое шага (TZ 13: «при падении шага приходит уведомление»). */
export interface StepFailureNotifier {
    notify(text: string): Promise<void>;
}

/** Отправляет уведомление в Telegram; без настроек только пишет в журнал. Сбой уведомления работу не ломает. */
export class TelegramStepFailureNotifier implements StepFailureNotifier {
    constructor(private readonly botToken: string, private readonly chatId: string) {}

    async notify(text: string): Promise<void> {
        if (this.botToken === '' || this.chatId === '') {
            console.warn(`Telegram не настроен, уведомление не отправлено: ${text}`);
            return;
        }
        try {
            await fetch(`https://api.telegram.org/bot${this.botToken}/sendMessage`, {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({chat_id: this.chatId, text}),
                signal: AbortSignal.timeout(10_000),
            });
        } catch {
            console.warn('Не удалось отправить уведомление в Telegram');
        }
    }
}

/** Ничего не отправляет: для тестов. */
export class SilentNotifier implements StepFailureNotifier {
    readonly sent: string[] = [];

    async notify(text: string): Promise<void> {
        this.sent.push(text);
    }
}
