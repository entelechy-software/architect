<?php

declare(strict_types=1);

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Workbench\App\Models\Owner;
use Workbench\App\Models\Project;
use Workbench\App\Models\User;

/** Fixed rows, so screenshots and assertions see the same data on every run. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->create(['name' => 'Test Person', 'email' => 'test@example.test', 'password' => bcrypt('password')]);

        $owners = collect(['Ada Lovelace', 'Alan Turing', 'Grace Hopper', 'Katherine Johnson', 'Margaret Hamilton'])
            ->map(fn (string $name) => Owner::query()->create(['name' => $name]));

        $projects = [
            ['Apollo guidance', 120000, 'active', true],
            ['Bletchley index', 45000, 'done', false],
            ['COBOL compiler', 80000, 'active', true],
            ['Difference engine', 15000, 'planned', false],
            ['Enigma archive', 30000, 'done', false],
            ['Flight dynamics', 64000, 'active', true],
            ['Harvard Mark I', 52000, 'planned', false],
        ];

        foreach ($projects as $i => [$name, $budget, $status, $active]) {
            Project::query()->create([
                'name' => $name,
                'budget' => $budget,
                'status' => $status,
                'active' => $active,
                'owner_id' => $owners[$i % $owners->count()]->id,
                'due_on' => sprintf('2027-0%d-15', $i + 1),
            ]);
        }
    }
}
