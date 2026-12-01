<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp;

use Entelechy\Architect\Mcp\Prompts\ArchitectImplementationPrompt;
use Entelechy\Architect\Mcp\Resources\ArchitectOverviewResource;
use Entelechy\Architect\Mcp\Tools\ArchitectComponentsTool;
use Entelechy\Architect\Mcp\Tools\ArchitectDescribeClassTool;
use Entelechy\Architect\Mcp\Tools\ArchitectDocsTool;
use Entelechy\Architect\Mcp\Tools\ArchitectDoctorTool;
use Entelechy\Architect\Mcp\Tools\ArchitectFeaturesTool;
use Entelechy\Architect\Mcp\Tools\ArchitectGenerateFormTool;
use Entelechy\Architect\Mcp\Tools\ArchitectInspectDefinitionTool;
use Entelechy\Architect\Mcp\Tools\ArchitectListFieldsTool;
use Entelechy\Architect\Mcp\Tools\ArchitectListModulesTool;
use Entelechy\Architect\Mcp\Tools\ArchitectScaffoldTableTool;
use Laravel\Mcp\Server;

class ArchitectServer extends Server
{
    protected string $name = 'Architect';

    protected string $version = '1.0.0';

    protected string $instructions = 'Discover feature areas with architect_features, then inspect current method signatures with architect_describe_class. The packaged docs may be older than the installed API. Inspect definitions without evaluation first; evaluation executes host code. Generated scaffolds require review, authorisation and application-specific validation.';

    protected array $tools = [
        ArchitectFeaturesTool::class,
        ArchitectDescribeClassTool::class,
        ArchitectDocsTool::class,
        ArchitectComponentsTool::class,
        ArchitectListFieldsTool::class,
        ArchitectListModulesTool::class,
        ArchitectInspectDefinitionTool::class,
        ArchitectGenerateFormTool::class,
        ArchitectScaffoldTableTool::class,
        ArchitectDoctorTool::class,
    ];

    protected array $resources = [ArchitectOverviewResource::class];

    protected array $prompts = [ArchitectImplementationPrompt::class];
}
