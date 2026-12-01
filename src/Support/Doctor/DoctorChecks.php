<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Doctor;

use Entelechy\Architect\Forms\ControlRegistry;

/**
 * The full list of `architect:doctor` audits, shared by the command and the MCP
 * `architect_run_doctor` tool so both always run exactly the same checks.
 */
final class DoctorChecks
{
    public function __construct(private readonly ControlRegistry $controls) {}

    /**
     * @return list<array{key: string, label: string, findings: list<string>}>
     */
    public function run(): array
    {
        $checks = [
            ['controls', 'Forms control maturity (Stable controls must have working JS)', fn (): array => (new ControlMaturityAuditor($this->controls))->findings()],
            ['actions', 'Table action wiring (client-dispatch-only actions must have a JS listener)', fn (): array => (new ActionWiringAuditor)->findings()],
            ['definition-interfaces', 'Definition class interfaces (must implement a Provides*Definition marker interface)', fn (): array => (new DefinitionInterfaceAuditor)->findings()],
            ['tenant-scope', 'Tenant scoping (baseQuery() overrides must call parent::baseQuery() first)', fn (): array => (new TenantScopeAuditor)->findings()],
            ['stubbed-features', 'Stubbed features (tracked known-gap disclosures must stay in place)', fn (): array => (new StubbedFeatureAuditor)->findings()],
            ['doc-maturity', 'Doc maturity badges (non-Stable controls must have an up-to-date doc badge)', fn (): array => (new DocMaturityAuditor($this->controls))->findings()],
            ['focus-ring', 'Focus ring config (architect.focus_ring values must be valid)', fn (): array => (new FocusRingAuditor)->findings()],
            ['themes', 'Themes (architect.themes must define valid names and plain --arch-* values)', fn (): array => (new ThemeAuditor)->findings()],
            ['roles', 'Roles (architect.roles must be valid and, if defined, in force)', fn (): array => (new RoleAuditor)->findings()],
            ['governance', 'Governance and consent (architect.governance and architect.consent must be valid, with their tables present)', fn (): array => (new GovernanceAuditor)->findings()],
            ['integrations', 'Queues and webhooks (architect.queues and architect.webhooks must be valid, with their tables present)', fn (): array => (new IntegrationsAuditor)->findings()],
        ];

        return array_map(
            static fn (array $check): array => ['key' => $check[0], 'label' => $check[1], 'findings' => $check[2]()],
            $checks,
        );
    }
}
