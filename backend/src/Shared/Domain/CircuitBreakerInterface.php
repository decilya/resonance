<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Предохранитель внешнего источника: после череды отказов обращения к нему прекращаются
 * на время, затем пропускается одна проба (TZ 6.3).
 */
interface CircuitBreakerInterface
{
    /**
     * Можно ли сейчас обращаться к источнику. Если пауза закончилась, разрешает ровно одну пробу.
     *
     * @param string $service Имя источника
     * @return bool true, если обращение разрешено
     */
    public function allows(string $service): bool;

    /**
     * Фиксирует успешное обращение: источник снова считается исправным.
     *
     * @param string $service Имя источника
     * @return void
     */
    public function recordSuccess(string $service): void;

    /**
     * Фиксирует отказ: при достижении порога источник закрывается.
     *
     * @param string $service Имя источника
     * @return void
     */
    public function recordFailure(string $service): void;

    /**
     * Закрыт ли источник для обращений прямо сейчас — только чтение, без права на пробу (для показа состояния).
     *
     * @param string $service Имя источника
     * @return bool true, если предохранитель открыт и обращения не пускаются
     */
    public function isOpen(string $service): bool;
}
