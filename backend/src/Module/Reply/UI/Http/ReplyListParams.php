<?php

declare(strict_types=1);

namespace App\Module\Reply\UI\Http;

use App\Module\Reply\Application\ReplyListTab;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Параметры списка откликов: GET /replies?tab=all|invitation|writing|rejected&page=1&perPage=20.
 */
final readonly class ReplyListParams
{
    /** Наибольший размер страницы. */
    private const int MAX_PER_PAGE = 100;

    /**
     * @param ReplyListTab $tab Вкладка
     * @param int $page Номер страницы с 1
     * @param int $perPage Размер страницы (1–100)
     */
    public function __construct(
        public ReplyListTab $tab = ReplyListTab::All,
        #[Assert\Positive]
        public int $page = 1,
        #[Assert\Range(min: 1, max: self::MAX_PER_PAGE)]
        public int $perPage = 20,
    ) {
    }
}
