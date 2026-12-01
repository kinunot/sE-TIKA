<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('module_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->string('title');
            $table->text('description');
            $table->char('source_hash', 64);
            $table->boolean('reviewed')->default(false);
            $table->timestamps();
            $table->unique(['module_id', 'locale'], 'module_translation_locale_unique');
        });

        Schema::create('scenario_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scenario_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->string('title');
            $table->text('summary');
            $table->text('situation');
            $table->text('recommended_summary');
            $table->char('source_hash', 64);
            $table->boolean('reviewed')->default(false);
            $table->timestamps();
            $table->unique(['scenario_id', 'locale'], 'scenario_translation_locale_unique');
        });

        Schema::create('scenario_option_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scenario_option_id')->constrained('scenario_options')->cascadeOnDelete();
            $table->string('locale', 5);
            $table->text('label');
            $table->text('outcome');
            $table->string('principle');
            $table->char('source_hash', 64);
            $table->boolean('reviewed')->default(false);
            $table->timestamps();
            $table->unique(['scenario_option_id', 'locale'], 'scenario_option_translation_locale_unique');
        });

        Schema::create('knowledge_question_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('knowledge_question_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->text('question');
            $table->text('explanation');
            $table->char('source_hash', 64);
            $table->boolean('reviewed')->default(false);
            $table->timestamps();
            $table->unique(['knowledge_question_id', 'locale'], 'knowledge_q_translation_locale_unique');
        });

        Schema::create('knowledge_option_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('knowledge_option_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->text('label');
            $table->char('source_hash', 64);
            $table->boolean('reviewed')->default(false);
            $table->timestamps();
            $table->unique(['knowledge_option_id', 'locale'], 'knowledge_o_translation_locale_unique');
        });

        Schema::create('achievement_translations', function (Blueprint $table) {
            $table->id();
            $table->string('achievement_key');
            $table->string('locale', 5);
            $table->string('name');
            $table->text('description');
            $table->text('unlock_message');
            $table->char('source_hash', 64);
            $table->boolean('reviewed')->default(false);
            $table->timestamps();
            $table->unique(['achievement_key', 'locale'], 'achievement_translation_locale_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('achievement_translations');
        Schema::dropIfExists('knowledge_option_translations');
        Schema::dropIfExists('knowledge_question_translations');
        Schema::dropIfExists('scenario_option_translations');
        Schema::dropIfExists('scenario_translations');
        Schema::dropIfExists('module_translations');
    }
};
