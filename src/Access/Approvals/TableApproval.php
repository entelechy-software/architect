<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Approvals;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * What a table says about approval: which kinds of change are held, when, and who may approve them.
 *
 * Change kinds are `create`, `update` and `delete`. Archive is a delete, and restore is an update, for this purpose.
 */
final class TableApproval
{
    public const KINDS = ['create', 'update', 'delete'];

    /**
     * @param  Closure(Model, ApprovalContext): bool|bool  $when  true holds every covered change
     * @param  list<string>  $kinds
     */
    public function __construct(
        public readonly Closure|bool $when,
        public readonly string $approverPermission,
        public readonly array $kinds,
        public readonly bool $selfApproval,
        public readonly bool $rejectionNeedsReason,
    ) {}

    /** The change kind an engine action falls under: archive is a delete, restore an update. */
    public static function kindOf(string $action): string
    {
        return match ($action) {
            'create' => 'create',
            'delete', 'archive' => 'delete',
            default => 'update',
        };
    }

    public function covers(string $action): bool
    {
        return in_array(self::kindOf($action), $this->kinds, true);
    }
}
