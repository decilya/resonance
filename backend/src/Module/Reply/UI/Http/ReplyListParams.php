<?php

declare(strict_types=1);

namespace App\Module\Reply\UI\Http;

use App\Module\Reply\Application\ReplyListTab;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Параметры списка откликов: GET /replies?tab=all|invitation|writing|rejected&page=1&perPage=20.
 */
final class ReplyListParams
{
    /** Наибольший размер страницы. */
    private const MAX_PER_PAGE = 100;

    /**
     * @param ReplyListTab $tab Вкладка
     * @param int $page Номер страницы с 1
     * @param int $perPage Размер страницы (1–100)
     */
    public function __construct(
        public readonly ReplyListTab $tab = ReplyListTab::All,
        #[Assert\Positive]
        public readonly int $page = 1,
        #[Assert\Range(min: 1, max: self::MAX_PER_PAGE)]
        public readonly int $perPage = 20,
    ) {
    }
}
