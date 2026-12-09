<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp;

use Entelechy\Architect\Mcp\Prompts\ArchitectImplementationPrompt;
use Entelechy\Architect\Mcp\Resources\ArchitectOverviewResource;
use Entelechy\Architect\Mcp\Tools\ArchitectApiCompareTool;
use Entelechy\Architect\Mcp\Tools\ArchitectApiSnapshotTool;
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
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Transport\StdioTransport;
use Laravel\Mcp\Transport\JsonRpcResponse;

class ArchitectServer extends Server
{
    private const MAX_STDIO_MESSAGE_BYTES = 16_777_216;

    private string $stdioBuffer = '';

    private bool $discardingStdioMessage = false;

    protected string $name = 'Architect';

    protected string $version = '1.0.0';

    protected string $instructions = 'Discover feature areas with architect_features, then inspect current method signatures with architect_describe_class. The packaged docs may be older than the installed API. Inspect definitions without evaluation first; evaluation executes host code. Generated scaffolds require review, authorisation and application-specific validation.';

    protected array $tools = [
        ArchitectFeaturesTool::class,
        ArchitectDescribeClassTool::class,
        ArchitectDocsTool::class,
        ArchitectComponentsTool::class,
        ArchitectStylesTool::class,
        ArchitectExamplesTool::class,
        ArchitectApiSnapshotTool::class,
        ArchitectApiCompareTool::class,
        ArchitectMetadataTool::class,
        ArchitectListFieldsTool::class,
        ArchitectListModulesTool::class,
        ArchitectInspectDefinitionTool::class,
        ArchitectGenerateFormTool::class,
        ArchitectScaffoldTableTool::class,
        ArchitectDoctorTool::class,
    ];

    protected array $resources = [ArchitectOverviewResource::class];

    protected array $prompts = [ArchitectImplementationPrompt::class];

    public function handle(string $rawMessage): void
    {
        if (! $this->transport instanceof StdioTransport) {
            parent::handle($rawMessage);

            return;
        }

        // The upstream non-blocking stdio transport can deliver partial lines.
        $complete = str_ends_with($rawMessage, "\n");
        if ($this->discardingStdioMessage) {
            if ($complete) {
                $this->discardingStdioMessage = false;
            }

            return;
        }
        if (strlen($this->stdioBuffer) + strlen($rawMessage) > self::MAX_STDIO_MESSAGE_BYTES) {
            $this->stdioBuffer = '';
            $this->discardingStdioMessage = ! $complete;
            $this->transport->send(JsonRpcResponse::error(null, -32600, 'Stdio request exceeds 16 MiB.')->toJson());

            return;
        }
        $this->stdioBuffer .= $rawMessage;
        if ($complete) {
            $message = $this->stdioBuffer;
            $this->stdioBuffer = '';
            parent::handle($message);
        }
    }
}
