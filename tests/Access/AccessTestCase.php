<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Access;

use Entelechy\Architect\Access\Roles\RoleRegistry;
use Entelechy\Architect\Tests\Fixtures\Access\AccUser;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Schema;

abstract class AccessTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('acc_users', function ($table): void {
            $table->id();
            $table->string('name')->default('x');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('role')->nullable();
            $table->text('roles')->nullable();
            $table->string('remember_token')->nullable();
        });
    }

    /** @param  array<string, mixed>  $definitions */
    protected function roles(array $definitions): RoleRegistry
    {
        config(['architect.roles.definitions' => $definitions]);
        $registry = app(RoleRegistry::class);
        $registry->refresh();

        return $registry;
    }

    /** @param  array<string, mixed>  $attributes */
    protected function user(array $attributes = []): AccUser
    {
        return AccUser::create($attributes + ['name' => 'u'.AccUser::count()]);
    }
}
