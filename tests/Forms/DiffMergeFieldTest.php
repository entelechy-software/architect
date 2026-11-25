<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\DiffMergeField;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;

class DiffMergeFieldTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        view()->share('errors', new ViewErrorBag);
    }

    public function test_value_starts_with_nothing_resolved_and_keeps_supplied_choices(): void
    {
        $field = DiffMergeField::make('bio')->current(['title' => 'Old'])->incoming(['title' => 'New']);

        $this->assertSame([], $field->getDefault());
        $this->assertSame(['title' => 'incoming'], $field->default(['title' => 'incoming'])->getDefault());

        $html = (string) view($field->getViewName(), ['field' => $field]);
        $this->assertStringContainsString('wire:model="formData.bio.title"', $html);
        $this->assertSame(2, substr_count($html, 'type="radio"'));
    }
}
