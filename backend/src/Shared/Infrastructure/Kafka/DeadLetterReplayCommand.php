<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Kafka;

use App\Shared\Application\Messaging\DeadLetterReplayer;
use App\Shared\Domain\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Ручное переигрывание очереди необработанных: app:dlq:replay dlq.letter.generate. Читает очередь группой dlq-replay
 * (позиция группы запоминается: каждое сообщение переигрывается один раз), возвращает сообщения в исходный топик
 * с первой попыткой и подтверждает. Запускать после устранения причины неудачи.
 */
#[AsCommand(name: 'app:dlq:replay', description: 'Возвращает сообщения очереди необработанных в исходный топик')]
final class DeadLetterReplayCommand extends Command
{
    /** Группа получателей, которая помнит, что из очереди уже переиграно. */
    private const REPLAY_GROUP = 'dlq-replay';

    /** Сколько пустых чтений подряд (по 3 секунды) считать концом очереди. */
    private const MAX_IDLE_POLLS = 3;

    /**
     * @param DeadLetterReplayer $replayer Переигрывание очереди
     * @param ClockInterface $clock Часы источника сообщений
     * @param string $brokers Адреса брокеров через запятую
     * @param list<string> $deadLetterTopics Очереди необработанных, которые можно переигрывать
     */
    public function __construct(
        private readonly DeadLetterReplayer $replayer,
        private readonly ClockInterface $clock,
        private readonly string $brokers,
        private readonly array $deadLetterTopics,
    ) {
        parent::__construct();
    }

    /**
     * Описывает аргумент «топик очереди».
     *
     * @return void
     */
    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('topic', InputArgument::REQUIRED, 'Очередь необработанных: ' . implode(', ', $this->deadLetterTopics));
    }

    /**
     * Переигрывает очередь и сообщает итог.
     *
     * @param InputInterface $input Ввод команды
     * @param OutputInterface $output Вывод в консоль
     * @return int Код завершения
     */
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $topicArgument = $input->getArgument('topic');
        $topic = is_string($topicArgument) ? $topicArgument : '';
        if (!in_array($topic, $this->deadLetterTopics, true)) {
            $output->writeln(sprintf('Неизвестная очередь «%s». Доступные: %s', $topic, implode(', ', $this->deadLetterTopics)));

            return Command::INVALID;
        }

        $report = $this->replayer->replay(new RdKafkaMessageSource($this->brokers, self::REPLAY_GROUP, [$topic], $this->clock), self::MAX_IDLE_POLLS);
        $output->writeln(sprintf('Возвращено в исходные топики: %d, пропущено (нет исходного топика): %d', $report->replayedCount, $report->skippedCount));

        return Command::SUCCESS;
    }
}
