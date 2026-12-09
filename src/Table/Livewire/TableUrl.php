<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Livewire;

use Attribute;
use Livewire\Attributes\Url;
use Livewire\Mechanisms\HandleComponents\ComponentContext;

#[Attribute(Attribute::TARGET_PROPERTY)]
final class TableUrl extends Url
{
    /** @param ComponentContext $context */
    public function dehydrate($context): void
    {
        if ($this->getComponent()->embedded) {
            return;
        }

        parent::dehydrate($context);
    }
}
