<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

/**
 * @phpstan-import-type ApiSnapshot from ApiSnapshots
 */
final class ApiMigrationReview
{
    public function __construct(
        private readonly ApiSnapshots $snapshots = new ApiSnapshots,
        private readonly ApiUsage $usage = new ApiUsage,
    ) {}

    /**
     * @param  ApiSnapshot  $before
     * @param  ApiSnapshot  $after
     * @param  list<string>  $files
     * @return array<string, mixed>
     */
    public function review(array $before, array $after, array $files, string $applicationRoot): array
    {
        $comparison = $this->snapshots->compare($before, $after);
        $usage = $this->usage->scan($after, $files, $applicationRoot);
        $reviews = [];
        foreach ($comparison['changes'] as $change) {
            $references = [];
            foreach ($usage['references'] as $reference) {
                if (strcasecmp($reference['class'], $change['class']) !== 0) {
                    continue;
                }
                if ($change['method'] === '__construct') {
                    if ($reference['kind'] !== 'construction') {
                        continue;
                    }
                } elseif (! is_string($reference['method'] ?? null)
                    || strcasecmp($reference['method'], $change['method']) !== 0) {
                    continue;
                }
                $references[] = $reference;
            }
            $reviews[] = [
                'class' => $change['class'],
                'method' => $change['method'],
                'change' => $change['change'],
                'guidance' => $change['guidance'],
                'selected_references' => $references,
                'selected_references_found' => $references !== [],
            ];
        }

        return [
            'schema_version' => 1,
            'guidance_version' => $comparison['guidance_version'],
            'before' => $comparison['before'],
            'after' => $comparison['after'],
            'reviews' => $reviews,
            'current_deprecations' => $comparison['current_deprecations'],
            'files' => $usage['files'],
            'scope' => 'Review-only correlation of API changes with literal construction, ::class references and static calls in the explicitly selected PHP files. No selected reference is not proof of no usage; instance and dynamic calls, Blade and unselected files are not analyzed. The command never rewrites application code.',
            'notice' => 'Review every change manually. A selected reference is a prompt for investigation, not proof of incompatibility or a recommended replacement.',
        ];
    }
}
