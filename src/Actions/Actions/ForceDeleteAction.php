<?php

declare(strict_types=1);

namespace Entelechy\Architect\Actions\Actions;

/**
 * Permanently deletes a soft-deleted Eloquent model record.
 *
 * Requires the model to use the SoftDeletes trait.
 */
class ForceDeleteAction extends Action
{
    protected string $label = 'Permanently Delete';

    protected string $color = 'danger';

    protected bool $destructive = true;

    protected bool $confirmationRequired = true;

    protected string $confirmationTitle = 'Permanently delete?';

    protected string $confirmationMessage = 'This will permanently remove the record and cannot be undone.';

    public function getLabel(): string
    {
        return $this->label === 'Permanently Delete' ? __('architect::architect.action_force_delete') : parent::getLabel();
    }

    public function getConfirmationTitle(): string
    {
        return $this->confirmationTitle === 'Permanently delete?'
            ? __('architect::architect.action_force_delete_confirmation_title')
            : parent::getConfirmationTitle();
    }

    public function getConfirmationMessage(): string
    {
        return $this->confirmationMessage === 'This will permanently remove the record and cannot be undone.'
            ? __('architect::architect.action_force_delete_confirmation_message')
            : parent::getConfirmationMessage();
    }

    /** @param array<string, mixed> $data */
    public function run(mixed $record, array $data = []): void
    {
        if ($this->actionCallback !== null) {
            parent::run($record, $data);

            return;
        }

        $model = $this->getModelOrFail($record);
        $model->forceDelete();
    }
}
