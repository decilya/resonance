<?php

declare(strict_types=1);

namespace App\Module\Message\Domain;

/**
 * Тип входящего сообщения работодателя. Значения совпадают с CHECK колонки messages.message_type.
 */
enum MessageType: string
{
    case Invitation = 'invitation';
    case Question = 'question';
    case Survey = 'survey';
    case Rejection = 'rejection';
    case Test = 'test';
    case Other = 'other';

    /**
     * Название типа для уведомления владельцу.
     *
     * @return string Название по-русски
     */
    public function label(): string
    {
        return match ($this) {
            self::Invitation => 'приглашение',
            self::Question => 'вопрос',
            self::Survey => 'анкета',
            self::Rejection => 'отказ',
            self::Test => 'тест',
            self::Other => 'прочее (тип не определён)',
        };
    }
}
