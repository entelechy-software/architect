<?php

declare(strict_types=1);

namespace Entelechy\Architect\Webhooks\Events;

use Entelechy\Architect\Webhooks\WebhookDelivery;

/** Dispatched when a webhook has delivered. */
final class WebhookDelivered
{
    public function __construct(public readonly WebhookDelivery $delivery) {}
}
