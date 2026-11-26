<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Approvals;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Given to the `when` closure of `requiresApproval()` beside the model it is deciding about. For a create the model is a
 * new, unsaved one holding the submitted values; for an update it is the current record with the submitted values laid
 * over it, so `$model->amount` is the amount being asked for; for a delete or archive it is the record as it stands.
 */
final class ApprovalContext
{
    /**
     * @param  string  $action  create, update, delete, archive or restore
     * @param  array<string, mixed>  $changes  the submitted values (empty for a delete, archive or restore)
     */
    public function __construct(
        public readonly ?Authenticatable $user,
        public readonly string $action,
        public readonly ?Model $current,
        public readonly array $changes,
        public readonly string $definitionClass,
    ) {}

    /** Whether a submitted value differs from what the record holds now. */
    public function changed(string $field): bool
    {
        return array_key_exists($field, $this->changes) && (string) ($this->current?->getAttribute($field)) !== (string) $this->changes[$field];
    }
}
