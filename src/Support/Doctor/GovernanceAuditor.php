<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Doctor;

use Entelechy\Architect\Access\Consent\ConsentManager;
use Entelechy\Architect\Access\Consent\ConsentPolicy;
use Entelechy\Architect\Access\Governance\GovernanceRegistry;
use Illuminate\Support\Facades\Schema;

/**
 * Reports governance policies and consent policies Architect would silently ignore, and the tables they need when those
 * are missing.
 */
final class GovernanceAuditor
{
    /** @return list<string> */
    public function findings(): array
    {
        $governance = app(GovernanceRegistry::class);
        $consent = app(ConsentManager::class);
        $governance->refresh();
        $consent->refresh();

        $problems = $governance->problems();
        $config = config('architect.consent.policies', []);

        if (! is_array($config)) {
            $problems[] = 'architect.consent.policies must be an array of named policies.';
            $config = [];
        }

        foreach ($config as $key => $entry) {
            if (! is_string($key) || ! ConsentPolicy::validKey($key)) {
                $problems[] = 'architect.consent.policies has an entry whose key is not valid (letters, digits and - _ . :) and is ignored.';
            } elseif (! is_array($entry)) {
                $problems[] = "architect.consent.policies.{$key} must be an array and is ignored.";
            } elseif (! isset($entry['version'])) {
                $problems[] = "Consent policy '{$key}' has no version, so version 1 is used and it cannot ask people to agree again when the wording changes.";
            }
        }

        $connection = config('architect.governance.connection');
        $schema = Schema::connection(is_string($connection) && $connection !== '' ? $connection : null);

        try {
            if ($consent->policies() !== [] && ! $schema->hasTable('architect_consents')) {
                $problems[] = 'Consent policies are defined but the architect_consents table does not exist: run the package migrations.';
            }
        } catch (\Throwable $e) {
            $problems[] = 'The governance connection could not be checked: '.$e->getMessage();
        }

        return $problems;
    }
}
