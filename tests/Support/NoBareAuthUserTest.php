<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support;

use Entelechy\Architect\Tests\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class NoBareAuthUserTest extends TestCase
{
    public function test_permissions_are_never_resolved_from_the_default_guard_directly(): void
    {
        $offenders = [];
        $root = dirname(__DIR__, 2).'/src';

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if ($file->getExtension() !== 'php' || $file->getFilename() === 'ArchitectUser.php') {
                continue;
            }

            if (preg_match('/\bauth\(\)\s*->\s*user\(\)|\bAuth::user\(\)/', (string) file_get_contents($file->getPathname())) === 1) {
                $offenders[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }

        $this->assertSame([], $offenders, 'Use ArchitectUser::current() so the architect.auth_guard setting is honoured.');
    }
}
