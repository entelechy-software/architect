<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues\Exports;

use Entelechy\Architect\Queues\QueuedWorkException;

/** An export could not be queued or downloaded; the message is safe to show the person. */
class QueuedExportException extends QueuedWorkException {}
