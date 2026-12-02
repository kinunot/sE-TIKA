<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicateNumber = DB::table('scenarios')
            ->select('module_id', 'number')
            ->groupBy('module_id', 'number')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateNumber) {
            throw new RuntimeException(
                'Cannot enforce unique scenario numbers: a module already has duplicate numbers. Resolve the duplicates and rerun migrations.'
            );
        }

        Schema::table('modules', function (Blueprint $table) {
            $table->string('seed_key')->nullable()->unique();
        });
        Schema::table('scenarios', function (Blueprint $table) {
            $table->string('seed_key')->nullable()->unique();
            $table->unique(['module_id', 'number'], 'scenarios_module_number_unique');
        });
        Schema::table('knowledge_questions', function (Blueprint $table) {
            $table->string('seed_key')->nullable()->unique();
        });

        foreach (DB::table('modules')->whereNull('seed_key')->get(['id', 'slug']) as $module) {
            DB::table('modules')->where('id', $module->id)->update([
                'seed_key' => 'module:'.$module->slug,
            ]);
        }

        foreach (DB::table('scenarios')->whereNull('seed_key')->get(['id', 'slug']) as $scenario) {
            DB::table('scenarios')->where('id', $scenario->id)->update([
                'seed_key' => 'scenario:'.$scenario->slug,
            ]);
        }

        $seedQuestions = [
            'Which statement best describes accountability in policing?' => 'knowledge:accountability',
            'A submitted report contains an error you have found. What is the right way to fix it?' => 'knowledge:correcting-reports',
            'A contractor with a pending renewal offers your unit a free trip. What should you do?' => 'knowledge:conflicts-of-interest',
            'When is it appropriate to use your access to the records system?' => 'knowledge:records-access',
            'You see a well-liked senior colleague cutting corners in a way that could cause harm later. What is the best response?' => 'knowledge:speaking-up',
            'How should you treat what you post on personal social media while in the service?' => 'knowledge:social-media',
            'A supervisor gives you an important instruction verbally. What is a sensible step?' => 'knowledge:written-instructions',
            'You realise you have made a mistake that affects a case. What should you do first?' => 'knowledge:owning-mistakes',
        ];

        foreach ($seedQuestions as $question => $seedKey) {
            $questionId = DB::table('knowledge_questions')
                ->where('question', $question)
                ->whereNull('seed_key')
                ->value('id');
            if ($questionId !== null) {
                DB::table('knowledge_questions')->where('id', $questionId)->update(['seed_key' => $seedKey]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('knowledge_questions', function (Blueprint $table) {
            $table->dropUnique(['seed_key']);
            $table->dropColumn('seed_key');
        });
        Schema::table('scenarios', function (Blueprint $table) {
            $table->dropUnique('scenarios_module_number_unique');
            $table->dropUnique(['seed_key']);
            $table->dropColumn('seed_key');
        });
        Schema::table('modules', function (Blueprint $table) {
            $table->dropUnique(['seed_key']);
            $table->dropColumn('seed_key');
        });
    }
};
