<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Access;

use Illuminate\Notifications\Notifiable;

/** A user Laravel's notifications can reach. */
class AccNotifiableUser extends AccUser
{
    use Notifiable;

    public function routeNotificationForMail(): string
    {
        return 'person@example.com';
    }
}
