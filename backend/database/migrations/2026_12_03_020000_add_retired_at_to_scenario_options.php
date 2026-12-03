<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('scenario_options', 'retired_at')) {
            Schema::table('scenario_options', function (Blueprint $table) {
                $table->timestamp('retired_at')->nullable();
            });
        }

        if (! Schema::hasIndex('scenario_options', ['retired_at'])) {
            Schema::table('scenario_options', function (Blueprint $table) {
                $table->index('retired_at', 'scenario_options_retired_at_index');
            });
        }
    }

    public function down(): void
    {
        throw new LogicException('Scenario option retirement is permanent; use a forward migration.');
    }
};
