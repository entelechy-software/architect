<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues;

use RuntimeException;

/** Work could not be queued; the message is safe to show the person. */
class QueuedWorkException extends RuntimeException {}
