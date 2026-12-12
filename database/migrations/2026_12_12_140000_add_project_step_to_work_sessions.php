<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_sessions', function (Blueprint $table) {
            $table->foreignId('project_step_id')->nullable()->constrained('project_steps')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('work_sessions')->whereNotNull('project_step_id')->exists()) {
            throw new RuntimeException('O vínculo de sessões com etapas precisa ser preservado.');
        }

        Schema::table('work_sessions', fn (Blueprint $table) => $table->dropConstrainedForeignId('project_step_id'));
    }
};
