<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_materials', function (Blueprint $table) {
            $table->decimal('unit_cost_snapshot', 20, 6)->change();
        });
    }

    public function down(): void
    {
        $cannotNarrow = DB::table('project_materials')->whereRaw('unit_cost_snapshot > 999999.999999')->exists();
        if ($cannotNarrow) {
            return;
        }

        Schema::table('project_materials', function (Blueprint $table) {
            $table->decimal('unit_cost_snapshot', 12, 6)->change();
        });
    }
};
