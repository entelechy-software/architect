<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Mcp;

use App\Components\Forms\McpFixtureForm;
use App\Modules\McpFixture\Components\Tables\SampleTableDefinition;
use App\Modules\McpFixture\Models\SampleDataModel;
use Entelechy\Architect\ArchitectServiceProvider;
use Entelechy\Architect\Forms\ControlRegistry;
use Entelechy\Architect\Mcp\ArchitectServer;
use Entelechy\Architect\Mcp\Prompts\ArchitectImplementationPrompt;
use Entelechy\Architect\Mcp\Resources\ArchitectOverviewResource;
use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Mcp\Support\DefinitionFinder;
use Entelechy\Architect\Mcp\Support\DocsLibrary;
use Entelechy\Architect\Mcp\Support\ExampleCatalogue;
use Entelechy\Architect\Mcp\Support\FeatureCatalogue;
use Entelechy\Architect\Mcp\Support\Introspector;
use Entelechy\Architect\Mcp\Support\StyleCatalogue;
use Entelechy\Architect\Mcp\Tools\ArchitectComponentsTool;
use Entelechy\Architect\Mcp\Tools\ArchitectDescribeClassTool;
use Entelechy\Architect\Mcp\Tools\ArchitectDocsTool;
use Entelechy\Architect\Mcp\Tools\ArchitectDoctorTool;
use Entelechy\Architect\Mcp\Tools\ArchitectExamplesTool;
use Entelechy\Architect\Mcp\Tools\ArchitectFeaturesTool;
use Entelechy\Architect\Mcp\Tools\ArchitectGenerateFormTool;
use Entelechy\Architect\Mcp\Tools\ArchitectInspectDefinitionTool;
use Entelechy\Architect\Mcp\Tools\ArchitectListFieldsTool;
use Entelechy\Architect\Mcp\Tools\ArchitectListModulesTool;
use Entelechy\Architect\Mcp\Tools\ArchitectMetadataTool;
use Entelechy\Architect\Mcp\Tools\ArchitectScaffoldTableTool;
use Entelechy\Architect\Mcp\Tools\ArchitectStylesTool;
use Entelechy\Architect\Table\Livewire\FormPanel;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Mcp\Server\Registrar;
use Livewire\Livewire;

class ArchitectMcpTest extends TestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), McpServiceProvider::class];
    }

    public function test_local_server_is_opt_in(): void
    {
        $this->assertNull(app(Registrar::class)->getLocalServer('architect'));
        config()->set('architect.mcp.enabled', true);
        $this->app->getProvider(ArchitectServiceProvider::class)->boot();
        $this->assertNotNull(app(Registrar::class)->getLocalServer('architect'));
    }

    public function test_feature_catalogue_points_to_real_classes_methods_docs_and_config(): void
    {
        $docs = new DocsLibrary;
        $api = new Introspector;
        $factories = array_column($api->entryPoints(), 'method');
        foreach (FeatureCatalogue::areas() as $key => $area) {
            foreach ([...$area['builders'], ...$area['key_classes']] as $class) {
                $this->assertTrue(class_exists($class), "{$key}: {$class}");
            }
            if ($area['definition_contract'] !== null) {
                $this->assertTrue(interface_exists($area['definition_contract']), $key);
            }
            foreach ($area['entry_points'] as $entry) {
                $this->assertContains($entry, $factories, $key);
            }
            foreach ($area['docs'] as $slug) {
                $this->assertNotNull($docs->page($slug), $key);
            }
            foreach ($area['config'] as $configKey) {
                $this->assertArrayHasKey($configKey, config('architect'), $key);
            }
            $response = (new ArchitectFeaturesTool)->handle(new Request(['area' => $key, 'include_classes' => true]), $api);
            $data = json_decode((string) $response->content(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertNotEmpty($data['classes'], $key);
            foreach ($area['builders'] as $builder) {
                ArchitectServer::tool(ArchitectDescribeClassTool::class, ['class' => $builder])->assertOk()->assertSee('methods');
            }
        }
    }

    public function test_protocol_tools_resources_and_prompt(): void
    {
        ArchitectServer::tool(ArchitectFeaturesTool::class)->assertOk()->assertSee(['interactive', 'tenancy', 'integrations']);
        ArchitectServer::tool(ArchitectFeaturesTool::class, ['area' => 'tables', 'include_classes' => true])->assertOk()->assertSee(['TableBuilder', 'Column']);
        ArchitectServer::tool(ArchitectFeaturesTool::class, ['area' => 'nope'])->assertHasErrors();
        ArchitectServer::tool(ArchitectDescribeClassTool::class, ['class' => TableBuilder::class])->assertOk()->assertSee(['column(', 'permissions(']);
        ArchitectServer::tool(ArchitectDescribeClassTool::class, ['class' => \DateTime::class])->assertHasErrors();
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-mcp', 'section' => 'discovery'])->assertOk()->assertSee(['public static', 'ordinary instance methods', 'RoleAwarePermissionResolver']);
        ArchitectServer::tool(ArchitectListFieldsTool::class, ['filter' => 'currency'])->assertOk()->assertSee('currency');
        ArchitectServer::tool(ArchitectListFieldsTool::class, ['maturity' => 'unknown'])->assertHasErrors();
        ArchitectServer::tool(ArchitectDocsTool::class, ['query' => 'TableBuilder'])->assertOk()->assertSee('architect-tables');
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => '../.env'])->assertHasErrors();
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-actions', 'section' => 'table-actions'])->assertOk()->assertSee('RowAction');
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-rendering', 'section' => 'standalone-modal'])->assertOk()->assertSee(['focus containment', 'background isolation', 'slide-over', 'position="start"', 'inherited text direction', 'callout accents', 'incremental coverage', 'logical inline-end', 'entrance/exit direction', 'toolbar toggle-switch movement']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-styling', 'section' => 'animations'])->assertOk()->assertSee(['reduced motion', 'audit is incomplete', 'Animation effects', 'third-party and remaining JavaScript effects', 'decorative spin/pulse animations on table header and row actions', 'request loading indicators remain active', 'drag-reorder', 'breadcrumb menu transitions', 'enclosing theme overrides', 'table form-panel transitions']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-styling', 'section' => 'design-tokens'])->assertOk()->assertSee(['--arch-color-primary', '--arch-gap-md', 'getComputedStyle(element).getPropertyValue']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-styling', 'section' => 'dark-mode'])->assertOk()->assertSee(['Dark Mode', 'nearest explicit marker', 'enclosing named theme']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-styling', 'section' => 'customisation'])->assertOk()->assertSee(['data-arch-density', 'spacing-only']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-styling', 'section' => 'direction-aware-layout'])->assertOk()->assertSee(['CSS logical directions', 'physical meaning', 'Republish the package CSS']);
        ArchitectServer::tool(ArchitectFeaturesTool::class, ['area' => 'interactive'])->assertOk()->assertSee(['directionAwareKeyboard', 'architect-treeview']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-calendar', 'section' => 'interaction'])->assertOk()->assertSee(['architect:calendar:refresh', 'architect:calendar:date-double', 'onDateDoubleClick']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-calendar', 'section' => 'layers'])->assertOk()->assertSee(['rememberLayers', 'eventLayer', 'visible']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-treeview', 'section' => 'accessibility'])->assertOk()->assertSee(['Right opens', 'polite live region', 'architect::architect.treeview_visible_count', 'architect::architect.treeview_empty']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee('Keyboard instructions and move announcements use Laravel translations');
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee(['aria-describedby', 'role="alert"', 'assistive-technology verification']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee(['architect.date_picker_locale', 'DatePickerLocale::SUPPORTED']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee(['Text autocomplete exposes a combobox', 'Enter without an active suggestion']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee('datetime picker');
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee(['— Select —', 'Host-provided placeholders']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee(['both endpoints', 'cascading select']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee(['named groups', 'Search :label']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee(['Segmented and yes/no/unknown', 'default yes/no/unknown labels', 'Toggle button groups']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee('Button-group choices also expose a named radio group');
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee('Start/end date range inputs with Flatpickr enhancement and server-side validation.');
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee('attributes update on validation');
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee(['Decrease :label', 'slider']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee(['required switch must be on', 'custom validation rules']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee(['Password-strength inputs associate hints', 'five strength labels']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee(['Duration and natural-language date', 'Rating exposes a named radio group']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-form-controls', 'section' => 'controls-by-category'])->assertOk()->assertSee(['Color picker text inputs now have a matching field label', 'unsaved example color']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-supersearch', 'section' => 'overview'])->assertOk()->assertSee(['Laravel translations', 'Livewire requests']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-toolbar', 'section' => 'overview'])->assertOk()->assertSee(['keyboard reachable', 'Laravel translations']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-stats', 'section' => 'overview'])->assertOk()->assertSee(['architect::architect.stats_date_range', 'architect::architect.stats_no_data_period', 'architect.date_picker_locale']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-stats', 'section' => 'overview'])->assertOk()->assertSee('selected local calendar dates');
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-rendering', 'section' => 'loading-labels'])->assertOk()->assertSee(['aria-label', 'architect::architect.loading']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-navigation', 'section' => 'breadcrumb-keyboard'])->assertOk()->assertSee(['Escape', 'Open :title menu']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-rendering', 'section' => 'pagination-labels'])->assertOk()->assertSee(['Rows per page:', 'Pagination']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-rendering', 'section' => 'pagination-labels'])->assertOk()->assertSee('Showing :from–:to of :total');
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-rendering', 'section' => 'package-localization'])->assertOk()->assertSee(['lang/{locale}.json', 'lang/vendor/architect/{locale}/architect.php', 'ships English source copy only']);
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-rendering', 'section' => 'split-button-accessibility'])->assertOk()->assertSee(['architect::architect.split_button_more_actions', 'expanded state']);
        ArchitectServer::tool(ArchitectFeaturesTool::class, ['area' => 'styling'])->assertOk()->assertSee('focus entry');
        ArchitectServer::tool(ArchitectComponentsTool::class, ['filter' => 'architect-engine'])->assertOk()->assertSee('definitionClass');
        ArchitectServer::tool(ArchitectComponentsTool::class, ['filter' => 'navigator-layout'])->assertOk()->assertSee('navigator-layout');
        ArchitectServer::tool(ArchitectDocsTool::class, ['page' => 'architect-navigation', 'section' => 'link-navigator'])->assertOk()->assertSee(['navigator-layout', 'physical sides']);
        ArchitectServer::resource(ArchitectOverviewResource::class)->assertOk()->assertSee('tenancy');
        ArchitectServer::prompt(ArchitectImplementationPrompt::class, ['goal' => 'Build a form'])->assertOk()->assertSee(['Build a form', 'architect_examples', 'do not scan host usage']);
        ArchitectServer::tool(ArchitectDoctorTool::class)->assertOk()->assertSee('checks');
    }

    public function test_control_catalogue_matches_registered_controls(): void
    {
        $response = (new ArchitectListFieldsTool)->handle(new Request, app(ControlRegistry::class));
        $result = json_decode((string) $response->content(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(count(app(ControlRegistry::class)->all()), $result['total']);
        $this->assertGreaterThan(50, $result['total']);
        foreach (app(ControlRegistry::class)->all() as $key => $control) {
            $item = collect($result['fields'])->firstWhere('key', $key);
            $this->assertSame($control->fieldClass(), $item['class']);
            $this->assertSame($control->maturity()->value, $item['maturity']);
        }
    }

    public function test_style_discovery_protocol_and_documented_hook_sources(): void
    {
        ArchitectServer::tool(ArchitectStylesTool::class, ['kind' => 'tokens', 'filter' => 'font-family-mono'])
            ->assertOk()->assertSee(['Cascadia Code', 'source_sha256']);
        ArchitectServer::tool(ArchitectStylesTool::class, ['kind' => 'hooks', 'filter' => 'density'])
            ->assertOk()->assertSee(['compact', 'standard']);
        ArchitectServer::tool(ArchitectStylesTool::class, ['kind' => 'unknown'])->assertHasErrors();
        ArchitectServer::tool(ArchitectMetadataTool::class, ['filter' => 'date'])->assertOk()->assertSee(['schema_version', 'default_expression', 'mount_options', 'source_sha256']);

        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/architect.css');
        $docs = new DocsLibrary;
        foreach ((new StyleCatalogue)->discover('hooks')['hooks'] as $hook) {
            self::assertStringContainsString($hook['selector'], $css);
            [$page, $section] = explode('#', $hook['docs']);
            $text = $docs->markdown($page, $section);
            self::assertNotNull($text, $hook['docs']);
            self::assertStringContainsString(trim($hook['selector'], '.[]'), $text);
        }

        $this->app->instance(StyleCatalogue::class, new StyleCatalogue('/missing-architect-stylesheet'));
        ArchitectServer::tool(ArchitectStylesTool::class, ['kind' => 'tokens'])->assertHasErrors(['unavailable']);
    }

    public function test_example_discovery_returns_runnable_packaged_blade(): void
    {
        ArchitectServer::tool(ArchitectExamplesTool::class, ['filter' => 'radio'])
            ->assertOk()->assertSee('single-choice')->assertDontSee('workspace-layout');
        ArchitectServer::tool(ArchitectExamplesTool::class, ['id' => 'single-choice'])
            ->assertOk()->assertSee(['choice-rail', 'source_sha256']);
        ArchitectServer::tool(ArchitectExamplesTool::class, ['id' => '../.env'])->assertHasErrors();
        ArchitectServer::tool(ArchitectExamplesTool::class, ['id' => 'single-choice', 'filter' => 'radio'])->assertHasErrors();

        $catalogue = new ExampleCatalogue;
        $expected = [
            'workspace-layout' => ['arch-cell-matrix', 'Open tasks: 4'],
            'single-choice' => ['name="architect-example-view"', 'value="overview"', 'checked'],
            'disclosure-group' => ['name="architect-example-disclosure"', 'Workspace summary content.'],
            'feedback-callout' => ['data-type="warning"', 'Review required', 'Confirm these changes before continuing.'],
        ];
        foreach ($catalogue->index() as $item) {
            $example = $catalogue->find($item['id']);
            self::assertNotNull($example);
            self::assertArrayHasKey($item['id'], $expected);
            $rendered = Blade::render($example['blade']);
            $included = view('architect::examples.'.$item['id'])->render();
            foreach ($expected[$item['id']] as $text) {
                self::assertStringContainsString($text, $rendered);
                self::assertStringContainsString($text, $included);
            }
        }
        self::assertCount(count($expected), $catalogue->index());

        $this->app->instance(ExampleCatalogue::class, new ExampleCatalogue('/missing-architect-examples'));
        ArchitectServer::tool(ArchitectExamplesTool::class, ['id' => 'single-choice'])->assertHasErrors(['unavailable']);
    }

    public function test_components_match_provider_registration_and_mount_signatures(): void
    {
        $catalogue = new ComponentCatalogue;
        $components = $catalogue->livewire();
        $this->assertGreaterThan(20, count($components));
        foreach ($components as $component) {
            $this->assertTrue(class_exists($component['class']), $component['alias']);
            $this->assertStringStartsWith('mount(', $component['mount']);
        }
        $this->assertContains('<x-architect::badge>', array_column($catalogue->blade(), 'tag'));
        $this->assertStringContainsString('example', Blade::render('<x-architect::badge>example</x-architect::badge>'));
    }

    public function test_inspection_requires_contract_and_evaluation_is_explicit(): void
    {
        InspectionFixture::$calls = 0;
        ArchitectServer::tool(ArchitectInspectDefinitionTool::class, ['fqcn' => InspectionFixture::class])->assertOk()->assertSee('evaluated');
        $this->assertSame(0, InspectionFixture::$calls);
        ArchitectServer::tool(ArchitectInspectDefinitionTool::class, ['fqcn' => InspectionFixture::class, 'evaluate' => true])
            ->assertOk()->assertSee(['fixture-key', 'display_name', '[redacted]'])->assertDontSee('sensitive-fixture-value');
        $this->assertSame(1, InspectionFixture::$calls);
        ArchitectServer::tool(ArchitectInspectDefinitionTool::class, ['fqcn' => \DateTime::class, 'evaluate' => true])->assertHasErrors();
    }

    public function test_discovery_uses_configured_paths_and_contracts(): void
    {
        config()->set('architect.mcp.definition_paths', [__DIR__]);
        ArchitectServer::tool(ArchitectListModulesTool::class, ['type' => 'form'])
            ->assertOk()->assertSee('InspectionFixture');
        $response = (new ArchitectListModulesTool)->handle(new Request(['type' => 'form']), app(DefinitionFinder::class));
        $data = json_decode((string) $response->content(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(InspectionFixture::class, $data['definitions'][0]['class']);
        ArchitectServer::tool(ArchitectListModulesTool::class, ['type' => 'unknown'])->assertHasErrors();
        config()->set('architect.mcp.definition_paths', ['/path-that-does-not-exist']);
        ArchitectServer::tool(ArchitectListModulesTool::class)->assertHasErrors(['existing directories']);
    }

    public function test_generators_are_callable_over_mcp(): void
    {
        $fields = [['name' => 'name', 'type' => 'text']];
        ArchitectServer::tool(ArchitectGenerateFormTool::class, ['form_key' => 'sample', 'class_name' => 'SampleForm', 'fields' => $fields])
            ->assertOk()->assertSee(['ProvidesFormDefinition', 'Configure form persistence']);
        ArchitectServer::tool(ArchitectScaffoldTableTool::class, ['module' => 'People', 'entity' => 'Person', 'fields' => $fields])
            ->assertOk()->assertSee(['PersonTableDefinition', 'PersonDataModel', 'migration']);
    }

    public function test_generated_scaffolds_execute_and_use_matching_columns(): void
    {
        $fields = [
            ['name' => 'name', 'type' => 'text', 'label' => "Member's name", 'required' => true, 'sortable' => true],
            ['name' => 'status', 'type' => 'select', 'label' => 'Status', 'options' => ['new' => 'New', 'done' => 'Done']],
            ['name' => 'amount', 'type' => 'decimal', 'required' => false],
            ['name' => 'notes', 'type' => 'textarea', 'required' => false],
            ['name' => 'visits', 'type' => 'integer', 'required' => false],
            ['name' => 'starts_on', 'type' => 'date', 'required' => false],
            ['name' => 'last_seen', 'type' => 'datetime', 'required' => false],
            ['name' => 'is_active', 'type' => 'checkbox', 'required' => false],
        ];
        $table = (new ArchitectScaffoldTableTool)->handle(new Request(['module' => 'McpFixture', 'entity' => 'Sample', 'table_name' => 'mcp_samples', 'fields' => $fields]));
        $this->assertFalse($table->isError());
        $sources = json_decode((string) $table->content(), true, flags: JSON_THROW_ON_ERROR);
        foreach (['model', 'data_model', 'table_definition'] as $key) {
            $this->loadSource($sources[$key]);
        }
        $migration = $this->loadSource($sources['migration']);
        $migration->up();
        $definition = SampleTableDefinition::definition();
        $this->assertSame("Member's name", $definition->column('name')->getLabel());
        $this->assertSame('number', $definition->column('amount')->getType());
        $adapter = new SampleDataModel;
        $id = $adapter->create(['name' => 'Example', 'status' => 'new', 'amount' => 3.5]);
        $this->assertSame('Example', $adapter->forForm($id)['name']);
        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        Livewire::test(FormPanel::class, ['definitionClass' => SampleTableDefinition::class])
            ->call('openCreate', SampleTableDefinition::class)
            ->set('form.name', 'Created in Livewire')
            ->set('form.status', 'new')
            ->call('submit')
            ->assertDispatched('architect:created');
        $this->assertDatabaseHas('mcp_samples', ['name' => 'Created in Livewire', 'status' => 'new']);
        $migration->down();

        $form = (new ArchitectGenerateFormTool)->handle(new Request(['form_key' => 'mcp-form', 'class_name' => 'McpFixtureForm', 'fields' => $fields]));
        $this->assertFalse($form->isError(), (string) $form->content());
        $formSource = json_decode((string) $form->content(), true, flags: JSON_THROW_ON_ERROR);
        $this->loadSource($formSource['class']);
        $built = McpFixtureForm::definition();
        $this->assertCount(8, $built->structure);
        $this->expectException(\LogicException::class);
        ($built->saveUsing)([]);
    }

    public function test_generators_reject_invalid_fields_and_injection(): void
    {
        $tool = new ArchitectScaffoldTableTool;
        $base = ['module' => 'People', 'entity' => 'Person'];
        foreach ([
            [['name' => 'id', 'type' => 'text']],
            [['name' => "foo'); evil(); //", 'type' => 'text']],
            [['name' => 'name', 'type' => 'unknown']],
            [['name' => 'status', 'type' => 'select']],
            [['name' => 'name', 'type' => 'text'], ['name' => 'name', 'type' => 'text']],
        ] as $fields) {
            $this->assertTrue($tool->handle(new Request($base + ['fields' => $fields]))->isError());
        }
        ArchitectServer::tool(ArchitectGenerateFormTool::class, [
            'form_key' => 'example', 'class_name' => 'Example', 'namespace' => 'App\\Bad;evil',
            'fields' => [['name' => 'name', 'type' => 'text']],
        ])->assertHasErrors();
        foreach (['Class', 'TextField', 'Architect'] as $name) {
            ArchitectServer::tool(ArchitectGenerateFormTool::class, [
                'form_key' => 'example', 'class_name' => $name, 'fields' => [['name' => 'name', 'type' => 'text']],
            ])->assertHasErrors();
        }
        $this->assertTrue($tool->handle(new Request(['module' => 'People', 'entity' => 'Model', 'fields' => [['name' => 'name', 'type' => 'text']]]))->isError());
    }

    private function loadSource(string $source): mixed
    {
        $file = tempnam(sys_get_temp_dir(), 'architect-mcp-');
        $this->assertNotFalse($file);
        file_put_contents($file, $source);
        try {
            return require $file;
        } finally {
            unlink($file);
        }
    }
}
