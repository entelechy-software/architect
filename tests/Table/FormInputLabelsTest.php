<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Table;

use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;

class FormInputLabelsTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function types(): array
    {
        return [
            'text' => ['text'], 'textarea' => ['textarea'], 'select' => ['select'], 'multiselect' => ['multiselect'],
            'date' => ['date'], 'datetime' => ['datetime'], 'time' => ['time'], 'number' => ['number'],
            'color' => ['color'], 'wysiwyg' => ['wysiwyg'], 'upload' => ['upload'], 'lookup' => ['lookup'],
        ];
    }

    #[DataProvider('types')]
    public function test_the_label_points_at_the_control(string $type): void
    {
        $html = $this->render($type);

        $this->assertStringContainsString('for="form-field-title"', $this->labelTag($html));
        $this->assertSame(1, substr_count($html, 'id="form-field-title"'));
    }

    public function test_a_read_only_label_points_at_nothing(): void
    {
        $html = $this->render('text', canEdit: false);

        $this->assertStringNotContainsString('for=', $this->labelTag($html));
        $this->assertStringNotContainsString('id="form-field-title"', $html);
    }

    public function test_the_dual_list_box_is_named_by_its_label_and_can_remove_all(): void
    {
        $html = $this->render('duallistbox');

        $this->assertStringNotContainsString('for=', $this->labelTag($html));
        $this->assertStringContainsString('aria-labelledby="form-field-title-label"', $html);
        $this->assertStringContainsString('@click="removeAll()"', $html);
    }

    private function render(string $type, bool $canEdit = true): string
    {
        return view('architect::table.partials.form-input', [
            'column' => Column::make('title')->label('Title')->type($type)->options(['a' => 'A']),
            'editKey' => 'title',
            'value' => null,
            'type' => $type,
            'hasError' => false,
            'canEdit' => $canEdit,
            'definitionClass' => self::class,
            'errors' => new ViewErrorBag,
            // The dual list box calls @this, which reads the surrounding Livewire component's id.
            '_instance' => new class
            {
                public function getId(): string
                {
                    return 'form-panel';
                }
            },
        ])->render();
    }

    private function labelTag(string $html): string
    {
        $this->assertSame(1, preg_match('/<label\b[^>]*\bid="form-field-title-label"[^>]*>/', $html, $match));

        return $match[0];
    }
}
