<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

/**
 * Ядро приложения: подключает бандлы и конфигурацию через MicroKernelTrait.
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;
}
