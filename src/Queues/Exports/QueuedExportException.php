<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues\Exports;

use RuntimeException;

/** An export could not be queued or downloaded; the message is safe to show the person. */
final class QueuedExportException extends RuntimeException {}
