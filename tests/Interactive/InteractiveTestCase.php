<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Interactive;

use Entelechy\Architect\Tests\Fixtures\Interactive\InteractiveItem;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Schema;

abstract class InteractiveTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('interactive_items', function ($table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('stage')->nullable();
            $table->integer('sort_order')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    /** @param  array<string, mixed>  $attributes */
    protected function item(string $name, array $attributes = []): InteractiveItem
    {
        return InteractiveItem::create(['name' => $name] + $attributes);
    }

    /** @return list<string> */
    protected function namesInOrder(string $column = 'sort_order', ?callable $scope = null): array
    {
        $query = InteractiveItem::query()->orderBy($column)->orderBy('id');

        if ($scope !== null) {
            $scope($query);
        }

        return $query->pluck('name')->all();
    }
}
