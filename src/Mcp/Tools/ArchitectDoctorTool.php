<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Support\Doctor\DoctorChecks;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class ArchitectDoctorTool extends Tool
{
    protected string $name = 'architect_doctor';

    protected string $description = 'Run the same diagnostics as artisan architect:doctor. This scans and autoloads application classes and checks configured database tables.';

    public function handle(DoctorChecks $checks): Response
    {
        $results = $checks->run();
        $count = array_sum(array_map(static fn (array $result): int => count($result['findings']), $results));

        return Response::json(['clean' => $count === 0, 'finding_count' => $count, 'checks' => $results]);
    }
}
