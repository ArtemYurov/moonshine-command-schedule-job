<?php

declare(strict_types=1);

namespace ArtemYurov\CommandScheduleJob\MoonShine\Pages;

use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Contracts\UI\ComponentContract;
use MoonShine\Contracts\UI\TableBuilderContract;
use MoonShine\Laravel\Pages\Crud\IndexPage;

class CommandScheduleJobIndexPage extends IndexPage
{
    /**
     * Highlights services whose stored schedule is invalid and therefore not registered.
     */
    protected function modifyListComponent(ComponentContract $component): ComponentContract
    {
        if (!$component instanceof TableBuilderContract) {
            return $component;
        }

        return $component->trAttributes(
            fn(?DataWrapperContract $data): array => $data?->getOriginal()?->getScheduleError()
                ? ['style' => 'background-color: rgba(220, 38, 38, 0.15);']
                : []
        );
    }
}
