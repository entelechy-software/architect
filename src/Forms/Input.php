<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms;

use Entelechy\Architect\Forms\Fields\CheckboxField;
use Entelechy\Architect\Forms\Fields\DateField;
use Entelechy\Architect\Forms\Fields\DateTimeField;
use Entelechy\Architect\Forms\Fields\DecimalField;
use Entelechy\Architect\Forms\Fields\DialKnobField;
use Entelechy\Architect\Forms\Fields\Field;
use Entelechy\Architect\Forms\Fields\FileUpload;
use Entelechy\Architect\Forms\Fields\IntegerField;
use Entelechy\Architect\Forms\Fields\Radio;
use Entelechy\Architect\Forms\Fields\RatingField;
use Entelechy\Architect\Forms\Fields\RichEditor;
use Entelechy\Architect\Forms\Fields\SelectField;
use Entelechy\Architect\Forms\Fields\SignaturePadField;
use Entelechy\Architect\Forms\Fields\Slider;
use Entelechy\Architect\Forms\Fields\TextareaField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\Fields\TimeOfDayField;
use Entelechy\Architect\Forms\Fields\TimeSpanField;
use Entelechy\Architect\Forms\Fields\Toggle;

final class Input
{
    /** @var array<string, class-string<Field>> */
    private const TYPES = [
        'text' => TextField::class,
        'textarea' => TextareaField::class,
        'richtext' => RichEditor::class,
        'select' => SelectField::class,
        'checkbox' => CheckboxField::class,
        'radio' => Radio::class,
        'switch' => Toggle::class,
        'date' => DateField::class,
        'datetime' => DateTimeField::class,
        'time-of-day' => TimeOfDayField::class,
        'time-span' => TimeSpanField::class,
        'number' => IntegerField::class,
        'decimal' => DecimalField::class,
        'slider' => Slider::class,
        'rating' => RatingField::class,
        'dial' => DialKnobField::class,
        'file' => FileUpload::class,
        'signature' => SignaturePadField::class,
    ];

    public static function type(string $type): Field
    {
        $fieldClass = self::TYPES[$type] ?? null;

        if ($fieldClass === null) {
            throw new \InvalidArgumentException(
                "Unknown input type '{$type}'. Valid types: ".implode(', ', array_keys(self::TYPES)).'.'
            );
        }

        return new $fieldClass;
    }

    /** @return list<string> */
    public static function types(): array
    {
        return array_keys(self::TYPES);
    }
}
