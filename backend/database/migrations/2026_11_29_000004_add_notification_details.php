<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_notifications', function (Blueprint $table) {
            $table->string('type')->default('milestone_reached');
            $table->string('reference')->nullable();
            $table->string('link')->default('/achievements');
            $table->unique(['user_id', 'type', 'reference'], 'user_notifications_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('user_notifications', function (Blueprint $table) {
            $table->dropUnique('user_notifications_idempotency_unique');
            $table->dropColumn(['type', 'reference', 'link']);
        });
    }
};
