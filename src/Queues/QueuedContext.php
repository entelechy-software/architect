<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues;

/** Who a piece of queued work is for, and whatever else was captured with it. Plain values only: it is stored with the job. */
final class QueuedContext
{
    /** @param  array<string, mixed>  $extra */
    public function __construct(
        public readonly ?string $userType,
        public readonly ?string $userId,
        public readonly array $extra = [],
    ) {}

    /** @return array{user_type: ?string, user_id: ?string, extra: array<string, mixed>} */
    public function toArray(): array
    {
        return ['user_type' => $this->userType, 'user_id' => $this->userId, 'extra' => $this->extra];
    }

    /** @param  array<string, mixed>|null  $data */
    public static function fromArray(?array $data): self
    {
        return new self(
            isset($data['user_type']) ? (string) $data['user_type'] : null,
            isset($data['user_id']) ? (string) $data['user_id'] : null,
            is_array($data['extra'] ?? null) ? $data['extra'] : [],
        );
    }
}
