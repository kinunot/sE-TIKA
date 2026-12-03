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
        if (! Schema::hasColumn('users', 'auth_version')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedInteger('auth_version')->default(0);
            });
        }

        if (! Schema::hasColumn('users', 'must_change_password')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('must_change_password')->default(false);
            });
        }

        if (! Schema::hasColumn('feedback', 'status')) {
            Schema::table('feedback', function (Blueprint $table) {
                $table->string('status', 20)->default('new')->index();
            });
        }

        if (! Schema::hasColumn('feedback', 'admin_note')) {
            Schema::table('feedback', function (Blueprint $table) {
                $table->text('admin_note')->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('feedback', 'admin_note')) {
            Schema::table('feedback', function (Blueprint $table) {
                $table->dropColumn('admin_note');
            });
        }

        if (Schema::hasColumn('feedback', 'status')) {
            Schema::table('feedback', function (Blueprint $table) {
                $table->dropIndex(['status']);
                $table->dropColumn('status');
            });
        }

        if (Schema::hasColumn('users', 'must_change_password')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('must_change_password');
            });
        }

        if (Schema::hasColumn('users', 'auth_version')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('auth_version');
            });
        }
    }
};
