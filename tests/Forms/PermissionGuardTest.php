<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Forms\FieldAccess;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Support\ArchitectUser;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Config;

class PermissionGuardTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);
        $app['config']->set('auth.providers.users', ['driver' => 'eloquent', 'model' => \stdClass::class]);
    }

    /** @var array<int, mixed> */
    private array $seen = [];

    private function resolverSeeing(): void
    {
        $test = $this;
        $this->app->bind(PermissionResolver::class, fn () => new class($test) implements PermissionResolver
        {
            public function __construct(private PermissionGuardTest $test) {}

            public function can(?Authenticatable $user, string $node): bool
            {
                $this->test->record($user?->getAuthIdentifier());

                return $user?->getAuthIdentifier() === 'admin-1';
            }

            public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
            {
                return false;
            }
        });
    }

    public function record(mixed $id): void
    {
        $this->seen[] = $id;
    }

    public function test_the_configured_architect_guard_decides_who_the_user_is(): void
    {
        Config::set('architect.auth_guard', 'admin');
        $this->actingAs(new GenericUser(['id' => 'web-1']), 'web');
        $this->actingAs(new GenericUser(['id' => 'admin-1']), 'admin');

        $this->assertSame('admin-1', ArchitectUser::current()?->getAuthIdentifier());
    }

    public function test_the_default_guard_is_used_when_no_guard_is_configured(): void
    {
        Config::set('architect.auth_guard', null);
        $this->actingAs(new GenericUser(['id' => 'web-1']), 'web');

        $this->assertSame('web-1', ArchitectUser::current()?->getAuthIdentifier());
    }

    public function test_a_user_on_another_guard_is_not_mistaken_for_the_architect_user(): void
    {
        Config::set('architect.auth_guard', 'admin');
        $this->actingAs(new GenericUser(['id' => 'web-1']), 'web');

        $this->assertNull(ArchitectUser::current());
    }

    public function test_field_permissions_are_checked_against_the_architect_guard_user(): void
    {
        $this->resolverSeeing();
        Config::set('architect.auth_guard', 'admin');
        $this->actingAs(new GenericUser(['id' => 'web-1']), 'web');
        $this->actingAs(new GenericUser(['id' => 'admin-1']), 'admin');

        $field = TextField::make('secret')->permission('forms.secret');

        $this->assertFalse(FieldAccess::isDenied($field), 'the admin-guard user may see the field');
        $this->assertSame(['admin-1'], $this->seen);
    }

    public function test_a_field_is_denied_when_only_a_default_guard_user_is_signed_in(): void
    {
        $this->resolverSeeing();
        Config::set('architect.auth_guard', 'admin');
        $this->actingAs(new GenericUser(['id' => 'admin-1']), 'web');

        $this->assertTrue(FieldAccess::isDenied(TextField::make('secret')->permission('forms.secret')));
        $this->assertSame([null], $this->seen);
    }
}
