<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access;

use Entelechy\Architect\Access\Approvals\ApprovalRequest;
use Entelechy\Architect\Access\Approvals\Events\ApprovalApproved;
use Entelechy\Architect\Access\Approvals\Events\ApprovalCancelled;
use Entelechy\Architect\Access\Approvals\Events\ApprovalRejected;
use Entelechy\Architect\Access\Approvals\Events\ApprovalRequested;
use Entelechy\Architect\Access\Consent\ConsentRecord;
use Entelechy\Architect\Access\Consent\Events\ConsentGranted;
use Entelechy\Architect\Access\Consent\Events\ConsentWithdrawn;
use Entelechy\Architect\Access\Governance\Events\GovernanceActionBlocked;
use Entelechy\Architect\Notifications\NotificationRuleEngine;
use Entelechy\Architect\Notifications\TriggerRegistry;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

/**
 * Makes approvals, governance and consent usable as notification triggers: registers them, so they appear where rules are
 * made, and fires them when they happen. A rule for `approval.requested` can alert the approvers; one for
 * `approval.approved` can tell the person who asked.
 *
 * Nothing fires, and nothing fails, unless the notification rules table exists and a rule is set for the trigger.
 */
final class AccessNotifications
{
    private static ?bool $available = null;

    public static function register(): void
    {
        $triggers = app(TriggerRegistry::class);
        $approval = ['action' => 'string', 'recordLabel' => 'string', 'requestedBy' => 'string', 'decidedBy' => 'string', 'note' => 'string'];

        $triggers->register('approval.requested', 'Approval requested', $approval);
        $triggers->register('approval.approved', 'Approval approved', $approval);
        $triggers->register('approval.rejected', 'Approval rejected', $approval);
        $triggers->register('approval.cancelled', 'Approval cancelled', $approval);
        $triggers->register('governance.blocked', 'Governance policy blocked an action', ['policy' => 'string', 'action' => 'string', 'message' => 'string']);
        $triggers->register('consent.granted', 'Consent given', ['policy' => 'string', 'version' => 'string']);
        $triggers->register('consent.withdrawn', 'Consent withdrawn', ['policy' => 'string', 'version' => 'string']);

        foreach ([
            ApprovalRequested::class => 'approval.requested',
            ApprovalApproved::class => 'approval.approved',
            ApprovalRejected::class => 'approval.rejected',
            ApprovalCancelled::class => 'approval.cancelled',
        ] as $event => $trigger) {
            Event::listen($event, fn (ApprovalRequested|ApprovalApproved|ApprovalRejected|ApprovalCancelled $e) => self::fire($trigger, self::approvalContext($e->request)));
        }

        Event::listen(GovernanceActionBlocked::class, fn (GovernanceActionBlocked $e) => self::fire('governance.blocked', [
            'policy' => $e->policy, 'action' => $e->context->action, 'message' => $e->message,
        ]));

        Event::listen(ConsentGranted::class, fn (ConsentGranted $e) => self::fire('consent.granted', self::consentContext($e->record)));
        Event::listen(ConsentWithdrawn::class, fn (ConsentWithdrawn $e) => self::fire('consent.withdrawn', self::consentContext($e->record)));
    }

    /** @return array<string, string> */
    private static function approvalContext(ApprovalRequest $request): array
    {
        return [
            'action' => $request->action,
            'recordLabel' => (string) $request->record_label,
            'requestedBy' => (string) ($request->requested_by_label ?? $request->requested_by),
            'decidedBy' => (string) ($request->decided_by_label ?? $request->decided_by),
            'note' => (string) $request->decision_note,
        ];
    }

    /** @return array<string, string> */
    private static function consentContext(ConsentRecord $record): array
    {
        return ['policy' => $record->policy, 'version' => $record->version];
    }

    /** @param  array<string, string>  $context */
    private static function fire(string $trigger, array $context): void
    {
        if (self::$available === null) {
            try {
                $connection = config('architect.notifications.connection');
                self::$available = Schema::connection(is_string($connection) && $connection !== '' ? $connection : null)->hasTable('architect_notification_rules');
            } catch (\Throwable) {
                self::$available = false;
            }
        }

        if (! self::$available) {
            return;
        }

        try {
            app(NotificationRuleEngine::class)->fire($trigger, $context);
        } catch (\Throwable $e) {
            // A notification that cannot be delivered must never undo the approval or consent it is about.
            report($e);
        }
    }

    /** For tests: forget whether the rules table was found. */
    public static function reset(): void
    {
        self::$available = null;
    }
}
