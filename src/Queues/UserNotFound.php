<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues;

use RuntimeException;

/** Queued work was started by someone who can no longer be loaded. */
final class UserNotFound extends RuntimeException {}
