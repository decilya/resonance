/** Шаг сценария не удался: страница не такая, как ждали (изменилась разметка, не появился элемент). */
export class StepFailedError extends Error {
    constructor(public readonly step: string, public readonly causeMessage: string) {
        super(`Шаг «${step}» не удался: ${causeMessage}`);
    }
}

/** hh.ru показал проверку на робота. */
export class CaptchaDetectedError extends Error {
    constructor() {
        super('hh.ru показал проверку на робота');
    }
}

/** Данные входа устарели: hh.ru отправил на страницу входа. */
export class AuthExpiredError extends Error {
    constructor() {
        super('Данные входа устарели');
    }
}

/** Запрос не прошёл проверку формы (ответ 400). */
export class InvalidRequestError extends Error {}
