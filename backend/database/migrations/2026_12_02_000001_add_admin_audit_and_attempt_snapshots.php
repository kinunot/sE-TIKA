<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $auditColumns = [
            'entity_type' => fn (Blueprint $table) => $table->string('entity_type')->nullable()->after('action'),
            'entity_id' => fn (Blueprint $table) => $table->unsignedBigInteger('entity_id')->nullable()->after('entity_type'),
            'changes' => fn (Blueprint $table) => $table->json('changes')->nullable()->after('entity_id'),
        ];
        foreach ($auditColumns as $column => $definition) {
            if (! Schema::hasColumn('audit_logs', $column)) {
                Schema::table('audit_logs', $definition);
            }
        }
        if (! Schema::hasIndex('audit_logs', 'audit_logs_entity_index')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->index(['entity_type', 'entity_id'], 'audit_logs_entity_index');
            });
        }
        if (! Schema::hasIndex('audit_logs', ['created_at'])) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->index('created_at', 'audit_logs_created_at_index');
            });
        }

        $snapshotColumns = [
            'scenario_title_snapshot' => fn (Blueprint $table) => $table->text('scenario_title_snapshot')->nullable(),
            'option_label_snapshot' => fn (Blueprint $table) => $table->text('option_label_snapshot')->nullable(),
            'outcome_snapshot' => fn (Blueprint $table) => $table->text('outcome_snapshot')->nullable(),
            'principle_snapshot' => fn (Blueprint $table) => $table->string('principle_snapshot')->nullable(),
        ];
        foreach ($snapshotColumns as $column => $definition) {
            if (! Schema::hasColumn('attempts', $column)) {
                Schema::table('attempts', $definition);
            }
        }

        $backfilled = 0;
        DB::table('attempts')
            ->join('scenarios', 'scenarios.id', '=', 'attempts.scenario_id')
            ->join('scenario_options', 'scenario_options.id', '=', 'attempts.scenario_option_id')
            ->select([
                'attempts.id as attempt_id',
                'attempts.scenario_title_snapshot',
                'attempts.option_label_snapshot',
                'attempts.outcome_snapshot',
                'attempts.principle_snapshot',
                'scenarios.title as scenario_title',
                'scenario_options.label as option_label',
                'scenario_options.outcome_text as outcome',
                'scenario_options.principle as principle',
            ])
            ->orderBy('attempts.id')
            ->chunk(500, function ($attempts) use (&$backfilled): void {
                foreach ($attempts as $attempt) {
                    $snapshot = [
                        'scenario_title_snapshot' => $attempt->scenario_title,
                        'option_label_snapshot' => $attempt->option_label,
                        'outcome_snapshot' => $attempt->outcome,
                        'principle_snapshot' => $attempt->principle,
                    ];
                    $updates = [];
                    foreach ($snapshot as $column => $value) {
                        if ($attempt->{$column} === null) {
                            $updates[$column] = $value;
                        }
                    }
                    if ($updates !== []) {
                        DB::table('attempts')->where('id', $attempt->attempt_id)->update($updates);
                        $backfilled++;
                    }
                }
            });

        if (app()->runningInConsole() && ! app()->environment('testing')) {
            fwrite(STDOUT, "Attempt snapshots backfilled: {$backfilled}\n");
        }
    }

    public function down(): void
    {
        Schema::table('attempts', function (Blueprint $table) {
            $table->dropColumn([
                'scenario_title_snapshot',
                'option_label_snapshot',
                'outcome_snapshot',
                'principle_snapshot',
            ]);
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_entity_index');
            $table->dropIndex('audit_logs_created_at_index');
            $table->dropColumn(['entity_type', 'entity_id', 'changes']);
        });
    }
};
