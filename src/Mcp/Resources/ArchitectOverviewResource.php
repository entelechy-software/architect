<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Resources;

use Entelechy\Architect\Mcp\Support\DocsLibrary;
use Entelechy\Architect\Mcp\Support\FeatureCatalogue;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Resource;

class ArchitectOverviewResource extends Resource
{
    protected string $name = 'architect_overview';

    protected string $description = 'Feature areas and packaged documentation index.';

    protected string $uri = 'architect://overview';

    protected string $mimeType = 'application/json';

    public function handle(DocsLibrary $docs): Response
    {
        return Response::json([
            'areas' => FeatureCatalogue::areas(),
            'documentation_available' => $docs->available(),
            'documentation' => $docs->index(),
            'notice' => 'The packaged static documentation may lag the installed source; check class signatures.',
        ]);
    }
}
