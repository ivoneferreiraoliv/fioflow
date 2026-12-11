<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->string('presentation_name')->nullable();
            $table->unsignedInteger('package_count')->nullable();
            $table->decimal('quantity_per_package', 12, 3)->nullable();
            $table->decimal('price_per_package', 12, 2)->nullable();
        });

        Schema::table('project_materials', function (Blueprint $table) {
            $table->decimal('planned_cost_snapshot', 12, 2)->default(0);
            $table->decimal('used_quantity', 12, 3)->nullable()->default(null)->change();
            $table->decimal('cost_snapshot', 12, 2)->nullable()->default(null)->change();
        });
        DB::statement('UPDATE project_materials SET planned_cost_snapshot = ROUND(unit_cost_snapshot * planned_quantity, 2)');

        Schema::table('pricing_calculations', function (Blueprint $table) {
            $table->string('mode')->default('independent');
            $table->unsignedInteger('quantity')->default(1);
            $table->jsonb('items')->default('[]');
            $table->jsonb('metadata')->default('[]');
        });
        DB::statement("UPDATE pricing_calculations SET mode = CASE WHEN order_id IS NOT NULL THEN 'order' WHEN project_id IS NOT NULL THEN 'project' ELSE 'independent' END");
    }

    public function down(): void
    {
        // NULL consumption and itemized snapshots are meaningful; refuse to destroy them.
        $hasUnknownUsage = DB::table('project_materials')->whereNull('used_quantity')->exists();
        $hasItemizedCalculation = DB::table('pricing_calculations')->where('items', '!=', '[]')->exists();
        $hasCalculationMetadata = DB::table('pricing_calculations')->where('metadata', '!=', '[]')->exists();
        if ($hasUnknownUsage || $hasItemizedCalculation || $hasCalculationMetadata) {
            throw new RuntimeException('This migration cannot be rolled back without losing user-entered information.');
        }

        Schema::table('pricing_calculations', function (Blueprint $table) {
            $table->dropColumn(['mode', 'quantity', 'items', 'metadata']);
        });

        Schema::table('project_materials', function (Blueprint $table) {
            $table->dropColumn('planned_cost_snapshot');
            $table->decimal('used_quantity', 12, 3)->default(0)->nullable(false)->change();
            $table->decimal('cost_snapshot', 12, 2)->default(0)->nullable(false)->change();
        });
        Schema::table('materials', function (Blueprint $table) {
            $table->dropColumn(['presentation_name', 'package_count', 'quantity_per_package', 'price_per_package']);
        });
    }
};
