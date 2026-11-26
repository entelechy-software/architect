<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Access;

use Entelechy\Architect\Access\Consent\ConsentManager;
use Entelechy\Architect\Access\Consent\ConsentPolicy;
use Entelechy\Architect\Access\Consent\ConsentRecord;
use Entelechy\Architect\Access\Consent\ConsentStatus;
use Entelechy\Architect\Access\Consent\Events\ConsentGranted;
use Entelechy\Architect\Access\Consent\Events\ConsentWithdrawn;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Forms\Fields\CheckboxField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\Fields\Toggle;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Livewire\WizardEngine;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Tests\Fixtures\Access\AccUser;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use LogicException;

final class ConsentTest extends AccessTestCase
{
    private function manager(): ConsentManager
    {
        $manager = app(ConsentManager::class);
        $manager->define('marketing', ['label' => 'Marketing emails', 'version' => '2024-01', 'text' => 'We may email you offers.', 'url' => '/privacy']);

        return $manager;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        ConsentForm::$saved = [];
        ConsentForm::$subject = null;

        parent::tearDown();
    }

    // ---- definitions ----------------------------------------------------------------------------------------------

    public function test_policies_come_from_config_and_code_and_code_wins(): void
    {
        config(['architect.consent.policies' => ['a' => ['label' => 'A', 'version' => '1'], 'b' => ['version' => '5']]]);
        $manager = app(ConsentManager::class);
        $manager->refresh();

        $this->assertSame(['a', 'b'], array_keys($manager->policies()));
        $this->assertSame('b', $manager->policy('b')->label, 'the key is the label when none is given');

        $manager->defineUsing(fn () => ['a' => ['label' => 'From callback', 'version' => '2']]);
        $this->assertSame('From callback', $manager->policy('a')->label);

        $manager->define('a', ['label' => 'Direct', 'version' => '3']);
        $this->assertSame('Direct', $manager->policy('a')->label, 'define() wins over the callback and config');
    }

    public function test_a_bad_key_or_entry_is_refused_or_skipped(): void
    {
        $manager = app(ConsentManager::class);

        try {
            $manager->define('bad key!', ['version' => '1']);
            $this->fail('refused');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        config(['architect.consent.policies' => ['ok' => ['version' => '1'], 'bad key!' => ['version' => '1'], 'str' => 'nope']]);
        $manager->refresh();
        $this->assertSame(['ok'], array_keys($manager->policies()));
    }

    public function test_a_policy_reads_its_wording_from_config(): void
    {
        $policy = ConsentPolicy::fromConfig('m', ['label' => 'Mail', 'version' => 2024, 'text' => 'Words', 'url' => '/p']);

        $this->assertSame('2024', $policy->version);
        $this->assertSame('/p', $policy->url);
        $this->assertSame('1', ConsentPolicy::fromConfig('m', [])->version, 'a policy with no version is version 1');
    }

    // ---- the ledger -----------------------------------------------------------------------------------------------

    public function test_granting_records_the_current_version_and_is_idempotent(): void
    {
        Event::fake([ConsentGranted::class]);
        $manager = $this->manager();
        $user = $this->user();

        $this->assertSame(ConsentStatus::None, $manager->status($user, 'marketing'));
        $this->assertFalse($manager->has($user, 'marketing'));

        $record = $manager->grant($user, 'marketing', context: ['source' => 'form', 'note' => 'ticked']);
        $this->assertSame('2024-01', $record->version);
        $this->assertSame('form', $record->source);
        $this->assertSame(ConsentStatus::Granted, $manager->status($user, 'marketing'));

        $again = $manager->grant($user, 'marketing');
        $this->assertTrue($record->is($again), 'agreeing to what you already hold adds nothing');
        $this->assertSame(1, ConsentRecord::count());
        Event::assertDispatchedTimes(ConsentGranted::class, 1);
    }

    public function test_a_new_version_makes_earlier_consent_outdated_until_given_again(): void
    {
        $manager = $this->manager();
        $user = $this->user();
        $manager->grant($user, 'marketing');

        $manager->define('marketing', ['label' => 'Marketing emails', 'version' => '2024-06']);
        $this->assertSame(ConsentStatus::Outdated, $manager->status($user, 'marketing'));
        $this->assertFalse($manager->has($user, 'marketing'));
        $this->assertSame(['marketing'], $manager->missing($user, ['marketing']));

        $manager->grant($user, 'marketing');
        $this->assertTrue($manager->has($user, 'marketing'));
        $this->assertSame(2, $manager->history($user, 'marketing')->count(), 'the first agreement is kept');
        $this->assertSame('2024-06', $manager->latest($user, 'marketing')->version);
    }

    public function test_withdrawing_stamps_the_record_and_agreeing_again_adds_one(): void
    {
        Event::fake([ConsentWithdrawn::class]);
        $manager = $this->manager();
        $user = $this->user();
        $manager->grant($user, 'marketing');

        $this->assertTrue($manager->withdraw($user, 'marketing', ['note' => 'unsubscribed']));
        $this->assertSame(ConsentStatus::Withdrawn, $manager->status($user, 'marketing'));
        $this->assertNotNull(ConsentRecord::first()->withdrawn_at);
        $this->assertSame('unsubscribed', ConsentRecord::first()->note);
        $this->assertFalse($manager->withdraw($user, 'marketing'), 'nothing left to withdraw');
        Event::assertDispatchedTimes(ConsentWithdrawn::class, 1);

        $manager->grant($user, 'marketing');
        $this->assertSame(ConsentStatus::Granted, $manager->status($user, 'marketing'));
        $this->assertSame(2, ConsentRecord::count());
    }

    public function test_status_is_per_subject_and_per_policy(): void
    {
        $manager = $this->manager();
        $manager->define('terms', ['version' => '1']);
        [$ann, $bob] = [$this->user(), $this->user()];

        $manager->grant($ann, 'marketing');

        $this->assertTrue($manager->has($ann, 'marketing'));
        $this->assertFalse($manager->has($bob, 'marketing'));
        $this->assertFalse($manager->has($ann, 'terms'));
        $this->assertFalse($manager->hasAll($ann, ['marketing', 'terms']));
        $manager->grant($ann, 'terms');
        $this->assertTrue($manager->hasAll($ann, ['marketing', 'terms']));
        $this->assertSame([], $manager->missing($ann, ['marketing', 'terms']));
    }

    public function test_a_subject_can_be_a_model_or_any_authenticatable_and_never_nothing(): void
    {
        $manager = $this->manager();
        $generic = new GenericUser(['id' => 77, 'name' => 'G']);

        $manager->grant($generic, 'marketing');
        $this->assertTrue($manager->has($generic, 'marketing'));
        $this->assertSame([GenericUser::class, '77'], $manager->subjectKey($generic));

        $user = $this->user();
        $this->assertSame([$user->getMorphClass(), (string) $user->getKey()], $manager->subjectKey($user));

        $this->assertNull($manager->subjectKey(null));
        $this->assertNull($manager->subjectKey(new AccUser), 'an unsaved model has no key yet');
        $this->assertFalse($manager->has(null, 'marketing'));
        $this->assertFalse($manager->withdraw(null, 'marketing'));
        $this->assertCount(0, $manager->history(null));

        $this->expectException(InvalidArgumentException::class);
        $manager->grant(null, 'marketing');
    }

    public function test_an_undefined_policy_needs_a_version(): void
    {
        $manager = app(ConsentManager::class);
        $user = $this->user();

        try {
            $manager->grant($user, 'nowhere');
            $this->fail('refused');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('not defined', $e->getMessage());
        }

        $manager->grant($user, 'nowhere', '7');
        $this->assertTrue($manager->has($user, 'nowhere'), 'with no known current version any version counts');
        $this->assertFalse($manager->has($user, 'nowhere', '8'), 'unless a version is asked for');
    }

    public function test_history_is_newest_first_and_can_be_filtered(): void
    {
        $manager = $this->manager();
        $manager->define('terms', ['version' => '1']);
        $user = $this->user();

        Carbon::setTestNow('2026-01-01 10:00:00');
        $manager->grant($user, 'marketing');
        Carbon::setTestNow('2026-01-02 10:00:00');
        $manager->grant($user, 'terms');

        $this->assertSame(['terms', 'marketing'], $manager->history($user)->pluck('policy')->all());
        $this->assertSame(['marketing'], $manager->history($user, 'marketing')->pluck('policy')->all());
    }

    public function test_request_details_are_recorded_only_when_switched_on(): void
    {
        $manager = $this->manager();
        $this->app->instance('request', Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'TestAgent/1']));

        $off = $manager->grant($this->user(), 'marketing');
        $this->assertNull($off->ip_address);
        $this->assertNull($off->user_agent);

        config(['architect.consent.record_request_details' => true]);
        $on = $manager->grant($this->user(), 'marketing');
        $this->assertSame('203.0.113.9', $on->ip_address);
        $this->assertSame('TestAgent/1', $on->user_agent);
    }

    public function test_the_signed_in_user_shortcut(): void
    {
        $manager = $this->manager();
        $user = $this->user();

        $this->assertFalse($manager->currentUserHas('marketing'));
        $this->actingAs($user);
        $manager->grant($user, 'marketing');
        $this->assertTrue($manager->currentUserHas('marketing'));
    }

    // ---- the field ------------------------------------------------------------------------------------------------

    public function test_only_a_checkbox_or_a_toggle_can_record_consent(): void
    {
        $this->assertNotNull(CheckboxField::make('a')->requiresConsent('marketing')->getConsent());
        $this->assertNotNull(Toggle::make('a')->requiresConsent('marketing')->getConsent());

        $this->expectException(InvalidArgumentException::class);
        TextField::make('a')->requiresConsent('marketing');
    }

    public function test_a_bad_policy_key_or_subject_is_refused(): void
    {
        foreach ([
            fn () => CheckboxField::make('a')->requiresConsent('bad key!'),
            fn () => CheckboxField::make('a')->requiresConsent('marketing', subject: 'record'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('refused');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_required_consent_makes_the_box_a_must_tick_and_the_field_is_immutable(): void
    {
        $plain = CheckboxField::make('terms');
        $required = $plain->requiresConsent('marketing', '2024-01', required: true);

        $this->assertNull($plain->getConsent());
        $this->assertFalse($plain->isRequired());
        $this->assertTrue($required->isRequired());
        $this->assertSame(['accepted'], $required->getRules());
        $this->assertSame('2024-01', $required->getConsent()->version);
    }

    // ---- forms ----------------------------------------------------------------------------------------------------

    private function form(): Testable
    {
        return Livewire::test(FormEngine::class, ['definitionClass' => ConsentForm::class]);
    }

    public function test_the_box_starts_unticked_and_ticking_it_records_consent(): void
    {
        $manager = $this->manager();
        $user = $this->user();
        $this->actingAs($user);

        $this->form()
            ->assertSet('formData.marketing', false)
            ->assertSeeHtml('data-consent-status="none"')
            ->assertSee('We may email you offers.')
            ->assertSeeHtml('href="/privacy"')
            ->set('formData.marketing', true)
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertTrue($manager->has($user, 'marketing'));
        $this->assertSame('form', $manager->latest($user, 'marketing')->source);
        $this->assertCount(1, ConsentForm::$saved, 'the form was saved too');
    }

    public function test_the_box_starts_ticked_for_someone_who_has_agreed_and_unticking_withdraws(): void
    {
        $manager = $this->manager();
        $user = $this->user();
        $this->actingAs($user);
        $manager->grant($user, 'marketing');

        $this->form()
            ->assertSet('formData.marketing', true)
            ->assertSeeHtml('data-consent-status="granted"')
            ->assertSee('You agreed on')
            ->set('formData.marketing', false)
            ->call('submit');

        $this->assertSame(ConsentStatus::Withdrawn, $manager->status($user, 'marketing'));
        $this->assertSame(1, ConsentRecord::count(), 'withdrawing stamps; it does not add');

        $this->form()->assertSet('formData.marketing', false)->assertSee('You withdrew your consent');
    }

    public function test_submitting_a_ticked_box_again_adds_nothing(): void
    {
        $manager = $this->manager();
        $this->actingAs($user = $this->user());
        $manager->grant($user, 'marketing');

        $this->form()->call('submit');

        $this->assertSame(1, ConsentRecord::count());
    }

    public function test_a_new_policy_version_asks_again(): void
    {
        $manager = $this->manager();
        $this->actingAs($user = $this->user());
        $manager->grant($user, 'marketing');
        $manager->define('marketing', ['label' => 'Marketing emails', 'version' => '2024-06', 'text' => 'New wording.']);

        $this->form()
            ->assertSet('formData.marketing', false)
            ->assertSeeHtml('data-consent-status="outdated"')
            ->assertSee('Please read it and agree again')
            ->assertSee('(version 2024-01)', false)
            ->set('formData.marketing', true)
            ->call('submit');

        $this->assertSame('2024-06', $manager->latest($user, 'marketing')->version);
        $this->assertSame(2, ConsentRecord::count());
    }

    public function test_the_version_a_field_names_is_the_one_it_records(): void
    {
        $manager = $this->manager();
        $this->actingAs($user = $this->user());
        ConsentForm::$version = '2023-12';

        $this->form()->set('formData.marketing', true)->call('submit');
        ConsentForm::$version = null;

        $this->assertSame('2023-12', $manager->latest($user, 'marketing')->version);
        $this->assertFalse($manager->has($user, 'marketing'), 'the policy is at 2024-01 now');
    }

    public function test_a_signed_out_visitor_cannot_record_consent_for_the_user(): void
    {
        $this->manager();

        $this->form()->set('formData.marketing', true)->call('submit')->assertHasErrors(['formData.marketing']);

        $this->assertSame(0, ConsentRecord::count());
        $this->assertSame([], ConsentForm::$saved, 'nothing was saved either');
    }

    public function test_a_signed_out_visitor_can_leave_the_box_unticked(): void
    {
        $this->manager();

        $this->form()->call('submit')->assertHasNoErrors();

        $this->assertCount(1, ConsentForm::$saved);
    }

    public function test_required_consent_must_be_ticked(): void
    {
        $this->manager();
        $this->actingAs($this->user());
        ConsentForm::$required = true;

        $this->form()->call('submit')->assertHasErrors(['formData.marketing']);
        $this->assertSame([], ConsentForm::$saved);

        ConsentForm::$required = false;
    }

    public function test_consent_can_be_recorded_for_someone_else_after_the_save(): void
    {
        $manager = $this->manager();
        $staff = $this->user(['name' => 'staff']);
        $member = $this->user(['name' => 'member']);
        $this->actingAs($staff);
        ConsentForm::$subject = fn (array $data) => AccUser::where('name', 'member')->first();

        $this->form()->set('formData.marketing', true)->call('submit');

        $this->assertTrue($manager->has($member, 'marketing'));
        $this->assertFalse($manager->has($staff, 'marketing'));
        $this->assertSame(implode(':', $manager->subjectKey($staff)), $manager->latest($member, 'marketing')->recorded_by, 'who ticked it for them is kept');
    }

    public function test_a_closure_that_finds_nobody_is_an_error_after_a_ticked_box(): void
    {
        $this->manager();
        ConsentForm::$subject = fn () => null;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('subject is empty');

        $this->form()->set('formData.marketing', true)->call('submit');
    }

    public function test_autosave_never_records_consent(): void
    {
        $this->manager();
        $this->actingAs($user = $this->user());
        ConsentForm::$autosave = true;

        $this->form()->set('formData.marketing', true)->call('autosave');
        ConsentForm::$autosave = false;

        $this->assertSame(0, ConsentRecord::count());
    }

    public function test_a_toggle_records_consent_too(): void
    {
        $manager = $this->manager();
        $this->actingAs($user = $this->user());
        ConsentForm::$toggle = true;

        $this->form()->assertSeeHtml('data-consent-policy="marketing"')->set('formData.marketing', true)->call('submit');
        ConsentForm::$toggle = false;

        $this->assertTrue($manager->has($user, 'marketing'));
    }

    public function test_a_wizard_records_consent_when_it_completes(): void
    {
        $manager = $this->manager();
        $this->actingAs($user = $this->user());

        Livewire::test(WizardEngine::class, ['definitionClass' => ConsentWizard::class])
            ->assertSet('formData.marketing', false)
            ->set('formData.marketing', true)
            ->call('nextStep')
            ->call('submit');

        $this->assertTrue($manager->has($user, 'marketing'));
    }

    public function test_a_form_without_consent_is_untouched(): void
    {
        $this->actingAs($this->user());

        Livewire::test(FormEngine::class, ['definitionClass' => PlainConsentlessForm::class])->set('formData.agree', true)->call('submit')->assertHasNoErrors();

        $this->assertSame(0, ConsentRecord::count());
    }
}

final class ConsentForm implements ProvidesFormDefinition
{
    /** @var list<array<string, mixed>> */
    public static array $saved = [];

    public static mixed $subject = null;

    public static ?string $version = null;

    public static bool $required = false;

    public static bool $autosave = false;

    public static bool $toggle = false;

    public static function definition(): ArchitectFormDefinition
    {
        $field = (self::$toggle ? Toggle::make('marketing') : CheckboxField::make('marketing'))
            ->label('Email me offers')
            ->requiresConsent('marketing', self::$version, self::$subject ?? 'user', self::$required);

        $builder = FormBuilder::make('consent')->structure([$field])->saveUsing(function (array $data): void {
            self::$saved[] = $data;
        });

        return (self::$autosave ? $builder->autosave(5) : $builder)->build();
    }
}

final class PlainConsentlessForm implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('plain')->structure([CheckboxField::make('agree')])->build();
    }
}

final class ConsentWizard implements ProvidesWizardDefinition
{
    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('w')
            ->step(id: 'one', label: 'One', structure: [CheckboxField::make('marketing')->requiresConsent('marketing')])
            ->step(id: 'two', label: 'Two', structure: [TextField::make('note')])
            ->saveUsing(fn (array $data) => null)
            ->build();
    }
}
