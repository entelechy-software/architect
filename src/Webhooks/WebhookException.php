<?php

declare(strict_types=1);

namespace Entelechy\Architect\Webhooks;

use RuntimeException;

/** A webhook cannot be defined or sent as asked; the message says why. */
final class WebhookException extends RuntimeException {}
