<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

use Entelechy\Architect\Forms\ControlRegistry;

final class ControlCatalogue
{
    /**
     * @return list<array{key: string, class: string, category: string, value_type: string, description: string, maturity: string, production_ready: bool}>
     */
    public function fields(ControlRegistry $registry, string $filter = '', string $maturity = ''): array
    {
        $fields = [];
        foreach ($registry->all() as $control) {
            $item = [
                'key' => $control->key(),
                'class' => $control->fieldClass(),
                'category' => $control->category(),
                'value_type' => $control->valueType(),
                'description' => $control->description(),
                'maturity' => $control->maturity()->value,
                'production_ready' => $control->maturity()->isProductionReady(),
            ];
            if (($maturity === '' || $item['maturity'] === $maturity)
                && ($filter === '' || stripos(implode(' ', array_slice($item, 0, 5)), $filter) !== false)) {
                $fields[] = $item;
            }
        }

        return $fields;
    }
}
