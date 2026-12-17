import type {StepFailureNotifier} from '../notifier.js';

/** Ничего не отправляет, а только запоминает уведомления: для тестов. */
export class SilentNotifier implements StepFailureNotifier {
    readonly sent: string[] = [];

    async notify(text: string): Promise<void> {
        this.sent.push(text);
    }
}
