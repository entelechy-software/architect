<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\RoleBuilderField;
use Entelechy\Architect\Forms\Fields\TagsInput;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;

class TagsInputTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        view()->share('errors', new ViewErrorBag);
    }

    public function test_tag_controls_render_shared_chips_and_accessible_remove_buttons(): void
    {
        foreach ([TagsInput::make('tags'), RoleBuilderField::make('role')] as $field) {
            $this->view($field->getViewName(), ['field' => $field])
                ->assertSee('class="arch-tags-input__tags" wire:ignore', false)
                ->assertSee('class="arch-tags-input__tag"', false)
                ->assertSee('class="arch-tags-input__tag-label"', false)
                ->assertSee('class="arch-tags-input__remove"', false)
                ->assertSee(':aria-label=', false)
                ->assertSee('Remove tag:')
                ->assertSee('@click="removeTag(index)"', false)
                ->assertSee('<span aria-hidden="true">&times;</span>', false)
                ->assertDontSee('class="arch-badge"', false);
        }
    }

    public function test_tags_input_preserves_entry_and_suggestion_bindings(): void
    {
        $field = TagsInput::make('tags')->suggestions(['Laravel', 'Livewire'])->allowCreate(false);

        $this->view($field->getViewName(), ['field' => $field])
            ->assertSee("wireField: 'formData.tags'", false)
            ->assertSee('allowCreate: false', false)
            ->assertSee('Laravel')
            ->assertSee('Livewire')
            ->assertSee('@keydown.enter.prevent="addFromQuery()"', false)
            ->assertSee('@keydown.backspace="query === \'\' && tags.length && removeTag(tags.length - 1)"', false);
    }
}
