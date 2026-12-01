<?php

namespace Database\Seeders;

use App\Models\Module;
use Illuminate\Database\Seeder;

class ModuleSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['integrity', 'Integrity', 'Doing what is right when no one is watching: property, records, gifts and conflicts of interest.'],
            ['accountability', 'Accountability', 'Owning decisions, protecting information, and keeping a trail that holds up under review.'],
            ['service', 'Service', 'How you treat the public, especially people least able to insist on being treated well.'],
            ['professionalism', 'Professionalism', 'Conduct, language and cooperation that survive scrutiny - on duty, off duty, and online.'],
            ['courage', 'Courage', 'Speaking up, refusing what is wrong, and protecting colleagues and the public when it costs you.'],
        ];

        foreach ($rows as $i => [$slug, $title, $description]) {
            Module::updateOrCreate(
                ['slug' => $slug],
                ['title' => $title, 'description' => $description, 'sort' => $i + 1]
            );
        }
    }
}
