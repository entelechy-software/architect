<?php

declare(strict_types=1);

namespace Entelechy\Architect\Webhooks;

use Entelechy\Architect\Access\Approvals\ApprovalRequest;
use Entelechy\Architect\Access\Approvals\ApprovalService;
use Entelechy\Architect\Access\Approvals\Events\ApprovalApproved;
use Entelechy\Architect\Access\Approvals\Events\ApprovalCancelled;
use Entelechy\Architect\Access\Approvals\Events\ApprovalRejected;
use Entelechy\Architect\Access\Approvals\Events\ApprovalRequested;
use Illuminate\Support\Facades\Event;

/** Sends a table's approval requests and decisions to its webhooks, as `approval_requested`, `approval_approved`, `approval_rejected` and `approval_cancelled`. */
final class ApprovalWebhooks
{
    public static function register(): void
    {
        foreach ([
            ApprovalRequested::class => 'approval_requested',
            ApprovalApproved::class => 'approval_approved',
            ApprovalRejected::class => 'approval_rejected',
            ApprovalCancelled::class => 'approval_cancelled',
        ] as $event => $type) {
            Event::listen($event, fn (ApprovalRequested|ApprovalApproved|ApprovalRejected|ApprovalCancelled $e) => self::send($type, $e->request));
        }
    }

    private static function send(string $type, ApprovalRequest $request): void
    {
        $definition = app(ApprovalService::class)->definitionFor($request);

        if ($definition === null) {
            return;
        }

        app(RecordWebhooks::class)->record($definition, $request->definition_class, null, $type, $request->record_id, $request->decided_by ?? $request->requested_by, $request->payload ?? [], null, [
            'request' => [
                'id' => $request->id,
                'action' => $request->action,
                'status' => $request->status,
                'label' => $request->record_label,
                'requested_by' => $request->requested_by_label,
                'decided_by' => $request->decided_by_label,
                'note' => $request->decision_note,
            ],
        ]);
    }
}
