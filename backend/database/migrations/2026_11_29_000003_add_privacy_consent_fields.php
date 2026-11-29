<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'privacy_consented_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('privacy_consented_at')->nullable();
            });
        }

        if (! Schema::hasColumn('users', 'privacy_notice_version')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('privacy_notice_version', 20)->nullable();
            });
        }

        if (! Schema::hasColumn('email_verifications', 'privacy_consented_at')) {
            Schema::table('email_verifications', function (Blueprint $table) {
                $table->timestamp('privacy_consented_at')->nullable();
            });
        }

        if (! Schema::hasColumn('email_verifications', 'privacy_notice_version')) {
            Schema::table('email_verifications', function (Blueprint $table) {
                $table->string('privacy_notice_version', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['users', 'email_verifications'] as $tableName) {
            $columns = array_values(array_filter(
                ['privacy_consented_at', 'privacy_notice_version'],
                fn (string $column) => Schema::hasColumn($tableName, $column),
            ));

            if ($columns !== []) {
                Schema::table($tableName, function (Blueprint $table) use ($columns): void {
                    $table->dropColumn($columns);
                });
            }
        }
    }
};
