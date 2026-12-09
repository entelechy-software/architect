<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

class ArchitectImplementationPrompt extends Prompt
{
    protected string $name = 'architect_implement';

    protected string $description = 'Plan an implementation using the installed Architect API and host application conventions.';

    public function arguments(): array
    {
        return [new Argument('goal', 'The feature to implement.', true)];
    }

    public function handle(Request $request): Response
    {
        $goal = $request->get('goal');
        if (! is_string($goal) || trim($goal) === '') {
            return Response::error('A non-empty goal is required.');
        }

        return Response::text("Implement this Architect feature: {$goal}\n\n".
            'First inspect the host application conventions and existing definitions. Use architect_features to find relevant subsystems, architect_metadata for versioned control/component options and tokens, architect_docs and architect_examples for guidance, and architect_describe_class to verify current signatures. Check maturity, permissions, tenancy, persistence and validation. For visual work, inspect architect_styles and verify effective host styles and published assets. Treat generated code as a starting point, not a finished implementation. Test the actual user flow and avoid inventing APIs. Do not send host code or secrets to untrusted clients. API comparisons do not scan host usage or guarantee compatibility.');
    }
}
