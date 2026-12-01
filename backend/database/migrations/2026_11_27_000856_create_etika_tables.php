<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modules', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('title');
            $t->text('description');
            $t->unsignedTinyInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('scenarios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('module_id')->constrained()->cascadeOnDelete();
            $t->string('slug')->unique();            // int-01, acc-01 ...
            $t->unsignedTinyInteger('number');
            $t->string('title');
            $t->text('summary');
            $t->text('situation');
            $t->enum('level', ['foundation', 'intermediate', 'advanced']);
            $t->text('recommended_summary');
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('scenario_options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('scenario_id')->constrained()->cascadeOnDelete();
            $t->text('label');
            $t->boolean('is_best_practice')->default(false);
            $t->text('outcome_text');
            $t->string('principle')->nullable();
            $t->unsignedTinyInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('scenario_id')->constrained()->cascadeOnDelete();
            $t->foreignId('scenario_option_id')->constrained('scenario_options')->cascadeOnDelete();
            $t->boolean('is_best_practice');
            $t->boolean('is_first_try');
            $t->timestamps();
            $t->index(['user_id', 'scenario_id']);
        });

        Schema::create('reflections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('attempt_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('body', 500);
            $t->timestamps();
        });

        Schema::create('knowledge_questions', function (Blueprint $t) {
            $t->id();
            $t->text('question');
            $t->text('explanation');
            $t->unsignedTinyInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('knowledge_options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('knowledge_question_id')->constrained()->cascadeOnDelete();
            $t->string('label');
            $t->boolean('is_correct')->default(false);
            $t->unsignedTinyInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('knowledge_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('score')->default(0);
            $t->unsignedTinyInteger('total')->default(8);
            $t->json('answers')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('user_achievements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('key');
            $t->timestamp('earned_at');
            $t->unique(['user_id', 'key']);
        });

        Schema::create('user_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('body')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });

        Schema::create('feedback', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('category', 40);
            $t->text('message');
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 60);
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach ([
            'audit_logs', 'feedback', 'user_notifications', 'user_achievements',
            'knowledge_results', 'knowledge_options', 'knowledge_questions',
            'reflections', 'attempts', 'scenario_options', 'scenarios', 'modules',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
