<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Doctor;

use Entelechy\Architect\Forms\ControlRegistry;
use Entelechy\Architect\Support\Doctor\DocMaturityAuditor;
use Entelechy\Architect\Tests\TestCase;

/**
 * Phase 5 audit test (see ARCHITECT_IMPROVEMENT_PLAN.md): every Forms
 * control registered as anything other than Maturity::Stable must have a
 * matching, up-to-date `<span class="maturity-badge maturity-{level}"
 * data-maturity-key="{key}">` badge somewhere under the tracked
 * resources/mcp/docs directory. Mirrors ControlMaturityAuditTest's shape.
 */
class DocMaturityAuditorTest extends TestCase
{
    public function test_every_non_stable_control_has_a_matching_up_to_date_doc_badge(): void
    {
        $app = $this->app ?? throw new \LogicException('Laravel application is not initialized.');
        $registry = $app->make(ControlRegistry::class);
        $findings = (new DocMaturityAuditor($registry))->findings();

        $this->assertSame([], $findings, implode("\n", $findings));
    }
}
