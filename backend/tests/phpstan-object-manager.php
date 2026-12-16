<?php

declare(strict_types=1);

use App\Kernel;
use Doctrine\Persistence\ManagerRegistry;

require dirname(__DIR__).'/vendor/autoload.php';

/**
 * Загрузчик менеджера сущностей для PHPStan: поднимает ядро в окружении test
 * и отдаёт EntityManager, чтобы анализ знал отображение сущностей.
 */
$kernel = new Kernel('test', false);
$kernel->boot();

$doctrine = $kernel->getContainer()->get('doctrine');
assert($doctrine instanceof ManagerRegistry);

return $doctrine->getManager();
