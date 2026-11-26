<?php

declare(strict_types=1);

namespace Entelechy\Architect\Webhooks;

use Entelechy\Architect\Access\Governance\GovernanceRegistry;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ArchitectDataModel;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Turns a change to a table's records into webhooks.
 *
 * The engine, the form panel, imports and approvals call it after a record has been created, changed, archived, restored or
 * deleted. It does nothing, and costs nothing, when no endpoint wants the event. What it sends is a trimmed record: only the
 * columns the table declares, and never one that is redacted or restricted by a permission, because a receiver is not a
 * person who has been checked against those rules. An endpoint can trim further with `only` / `except`.
 *
 * It never lets a webhook problem undo or hold up a save: failures are reported and the change stands.
 */
final class RecordWebhooks
{
    private const BULK_EVENTS = ['archive' => 'archived', 'delete' => 'deleted', 'restore' => 'restored'];

    public function __construct(private readonly WebhookManager $webhooks) {}

    /** The webhook event a bulk action's key stands for, if any. */
    public static function eventForBulk(string $key): ?string
    {
        return self::BULK_EVENTS[$key] ?? null;
    }

    /** Whether any endpoint wants this kind of event on this table. */
    public function wants(ArchitectTableDefinition $definition, string $definitionClass, string $type): bool
    {
        try {
            return $this->webhooks->forTable($definition, $definitionClass, GovernanceRegistry::resourceFor($definition), $type) !== [];
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * The record as a webhook would carry it, for events where the record will not be there to read afterwards (a delete).
     *
     * @return array<string, mixed>|null
     */
    public function snapshot(ArchitectTableDefinition $definition, string $definitionClass, ArchitectDataModel $dataModel, string $type, int $id): ?array
    {
        if (! $this->wants($definition, $definitionClass, $type)) {
            return null;
        }

        try {
            $form = $dataModel->forForm($id);

            return $form === null ? null : $this->safe($definition, $form);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $changes  the values that were submitted
     * @param  array<string, mixed>|null  $snapshot  the record, taken before it was removed
     * @param  array<string, mixed>  $extra  more for the payload's data (an import's batch, an approval's request)
     */
    public function record(
        ArchitectTableDefinition $definition,
        string $definitionClass,
        ?ArchitectDataModel $dataModel,
        string $type,
        ?int $id,
        Authenticatable|string|int|null $actor = null,
        array $changes = [],
        ?array $snapshot = null,
        array $extra = [],
    ): void {
        try {
            $resource = GovernanceRegistry::resourceFor($definition);
            $endpoints = $this->webhooks->forTable($definition, $definitionClass, $resource, $type);

            if ($endpoints === []) {
                return;
            }

            $record = $snapshot;

            if ($record === null && $id !== null && $dataModel !== null && in_array($type, ['created', 'updated', 'restored'], true)) {
                $form = $dataModel->forForm($id);
                $record = $form === null ? null : $this->safe($definition, $form);
            }

            $actorId = $actor instanceof Authenticatable ? (string) $actor->getAuthIdentifier() : ($actor !== null ? (string) $actor : null);

            $this->webhooks->send($resource.'.'.$type, [
                'resource' => $resource,
                'type' => $type,
                'id' => $id,
                'record' => $record,
                'changes' => $this->safe($definition, $changes),
                'actor' => $actorId !== null ? ['id' => $actorId] : null,
                ...$extra,
            ], $endpoints);
        } catch (\Throwable $e) {
            // A webhook that cannot be queued must not undo, or hold up, the change it is about.
            report($e);
        }
    }

    /**
     * The values of the columns a webhook may carry: those the table declares that are neither redacted nor restricted to a
     * permission.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function safe(ArchitectTableDefinition $definition, array $values): array
    {
        $allowed = ['id' => true];

        foreach ($definition->columns as $column) {
            /** @var Column $column */
            if ($column->isRedacted() || $column->getVisibleTo() !== null) {
                continue;
            }

            $allowed[$column->getEditKey()] = true;
            $allowed[$column->getKey()] = true;
        }

        return array_intersect_key($values, $allowed);
    }
}
