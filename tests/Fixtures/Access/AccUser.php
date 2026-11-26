<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Access;

use Illuminate\Foundation\Auth\User;

/** A user with a `roles` list and a `role` string, the two attributes Architect reads by default. */
class AccUser extends User
{
    protected $table = 'acc_users';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['roles' => 'array'];
}
