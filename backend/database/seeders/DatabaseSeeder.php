<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ModuleSeeder::class,
            ScenarioSeeder::class,
            KnowledgeSeeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call(DemoUserSeeder::class);
        }
    }
}
