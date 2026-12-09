<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Actions;

use Entelechy\Architect\Table\Contracts\ArchitectBulkAction;
use Entelechy\Architect\Table\Contracts\ArchitectDataModel;

/**
 * Permanently (force) deletes every selected row via the data model's
 * delete() method.
 *
 * The confirm message is intentionally stark because this is irreversible.
 * Permission defaults to null — the engine resolves this to the table's
 * `remove` node at invocation time.
 */
final class BulkDeleteAction implements ArchitectBulkAction
{
    private bool $reasonRequired = false;

    private bool $phraseRequired = false;

    private ?string $phrase = null;

    public static function make(): self
    {
        return new self;
    }

    /**
     * Mark this action as requiring a typed reason before executing.
     * Called internally by the TableBuilder parser — not used in definition files.
     */
    public function withReasonRequired(): self
    {
        $clone = clone $this;
        $clone->reasonRequired = true;

        return $clone;
    }

    /**
     * Mark this action as requiring a typed phrase before executing.
     *
     * @param  string|null  $phrase  Fixed phrase to type; null = use a generic prompt
     */
    public function withPhraseRequired(?string $phrase = null): self
    {
        $clone = clone $this;
        $clone->phraseRequired = true;
        $clone->phrase = $phrase;

        return $clone;
    }

    public function getKey(): string
    {
        return 'delete';
    }

    public function getLabel(): string
    {
        return __('architect::architect.bulk_delete_label');
    }

    /** @phpstan-ignore-next-line return.unusedType -- nullable per interface contract */
    public function icon(): ?string
    {
        return 'trash';
    }

    public function color(): string
    {
        return 'danger';
    }

    /** @phpstan-ignore-next-line return.unusedType -- nullable per interface contract */
    public function confirm(): ?string
    {
        return __('architect::architect.bulk_delete_confirm');
    }

    public function requiresReason(): bool
    {
        return $this->reasonRequired;
    }

    public function requiresPhrase(): bool
    {
        return $this->phraseRequired;
    }

    public function getPhrase(): ?string
    {
        return $this->phrase;
    }

    public function permissionNode(): ?string
    {
        return null;
    }

    /**
     * @param  array<int, int>  $selectedIds
     * @return array{success: bool, message: string, count: int}
     */
    public function handle(array $selectedIds, ArchitectDataModel $dataModel, ?string $reason = null): array
    {
        $count = 0;

        foreach ($selectedIds as $id) {
            $dataModel->delete($id, $reason);
            $count++;
        }

        return [
            'success' => true,
            'message' => __('architect::architect.bulk_delete_success', ['count' => $count]),
            'count' => $count,
        ];
    }
}
