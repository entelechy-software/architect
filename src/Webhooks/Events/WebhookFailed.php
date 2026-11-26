<?php

declare(strict_types=1);

namespace Entelechy\Architect\Webhooks\Events;

use Entelechy\Architect\Webhooks\WebhookDelivery;

/** Dispatched when a webhook has failed for good: it will not be tried again unless someone redelivers it. */
final class WebhookFailed
{
    public function __construct(public readonly WebhookDelivery $delivery) {}
}
