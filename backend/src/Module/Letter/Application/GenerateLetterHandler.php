<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

use App\Module\Letter\Domain\LetterValidator;
use App\Module\Letter\Domain\PromptBuilder;
use App\Shared\Domain\OutboxEvent;
use App\Shared\Domain\OutboxRecorderInterface;
use App\Shared\Domain\TransactionRunnerInterface;
use Psr\Log\LoggerInterface;

/**
 * Пишет письмо к вакансии: собирает задание, просит модель, проверяет результат
 * и при замечаниях просит исправить (не больше двух повторов), затем в одной транзакции
 * ставит отклик в очередь и записывает событие «письмо готово» (TZ 4.3, п. 4; 8.6).
 */
final class GenerateLetterHandler
{
    /** Основная попытка и не больше двух повторных (TZ 8.6.5). */
    private const MAX_ATTEMPTS = 3;

    /** Таймаут письма, секунд (TZ 12). */
    private const LETTER_TIMEOUT_SECONDS = 120;

    /**
     * @param LlmProviderInterface $llm Источник модели (в рабочей сборке — цепочка с запасными путями)
     * @param PromptBuilder $promptBuilder Сборщик задания
     * @param LetterValidator $validator Проверка письма
     * @param ReplyQueueInterface $replyQueue Постановка отклика в очередь (модуль Reply)
     * @param OutboxRecorderInterface $outbox Запись исходящих событий
     * @param TransactionRunnerInterface $transactions Граница транзакции
     * @param LoggerInterface $logger Журнал (расход токенов)
     */
    public function __construct(
        private readonly LlmProviderInterface $llm,
        private readonly PromptBuilder $promptBuilder,
        private readonly LetterValidator $validator,
        private readonly ReplyQueueInterface $replyQueue,
        private readonly OutboxRecorderInterface $outbox,
        private readonly TransactionRunnerInterface $transactions,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Генерирует и сохраняет письмо.
     *
     * @param GenerateLetterCommand $command Вакансия, резюме и настройки владельца
     * @return GenerateLetterResult Отклик в очереди и принятое письмо
     * @throws LetterRejectedException Если письмо не прошло проверку за все попытки
     * @throws LlmUnavailableException Если модель недоступна (временная неудача)
     */
    public function generateLetter(GenerateLetterCommand $command): GenerateLetterResult
    {
        $settings = $command->settings;
        $remarks = [];

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; ++$attempt) {
            $prompt = $this->promptBuilder->build(
                $settings->systemPrompt,
                $settings->aiInstructions,
                $settings->tone,
                $command->resumeText,
                $command->vacancy,
                $remarks,
            );
            $response = $this->llm->complete(new LlmRequest($settings->model, $prompt->systemMessage, $prompt->userMessage, self::LETTER_TIMEOUT_SECONDS));
            $this->logger->info('Письмо сгенерировано моделью', [
                'provider' => $response->providerName,
                'tokensUsed' => $response->tokensUsed,
                'attempt' => $attempt,
            ]);

            $validation = $this->validator->validate($response->text, $command->vacancy->codeWord);
            if ($validation->isValid()) {
                // Контакты дописываем после проверки и дословно отдельной строкой: модель их не видела.
                $finalLetter = trim($settings->contacts) === ''
                    ? $validation->text
                    : $validation->text . "\n\n" . trim($settings->contacts);

                $queuedReply = $this->saveReplyWithEvent($command, $finalLetter);

                return new GenerateLetterResult(
                    $queuedReply->replyId,
                    $finalLetter,
                    $attempt,
                    $response->providerName,
                    !$queuedReply->wasCreated,
                );
            }
            $remarks = $validation->violations;
        }

        throw new LetterRejectedException($remarks);
    }

    /**
     * Ставит отклик в очередь и пишет событие одной транзакцией. Если отклик для пары «владелец и вакансия»
     * уже был (повторная доставка), событие не пишется: оно уже записано вместе с первым откликом.
     *
     * @param GenerateLetterCommand $command Исходное задание
     * @param string $finalLetter Итоговый текст письма
     * @return QueuedReply Отклик и признак «создан сейчас»
     */
    private function saveReplyWithEvent(GenerateLetterCommand $command, string $finalLetter): QueuedReply
    {
        return $this->transactions->run(function () use ($command, $finalLetter): QueuedReply {
            $queuedReply = $this->replyQueue->enqueue($command->userId, $command->resumeId, $command->vacancy->id, $finalLetter);
            if ($queuedReply->wasCreated) {
                $this->outbox->record(new OutboxEvent(
                    'reply',
                    $queuedReply->replyId,
                    'letter.generated',
                    'letter.generated',
                    $queuedReply->replyId,
                    ['replyId' => $queuedReply->replyId, 'vacancyId' => $command->vacancy->id, 'userId' => $command->userId],
                ));
            }

            return $queuedReply;
        });
    }
}
