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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'name']);
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->date('started_at')->nullable();
            $table->date('due_at')->nullable();
            $table->text('specifications')->nullable();
            $table->decimal('agreed_price', 12, 2)->nullable();
            $table->string('status')->default('planned');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'due_at']);
        });
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('category')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->jsonb('colors')->nullable();
            $table->text('specifications')->nullable();
            $table->date('started_at')->nullable();
            $table->date('due_at')->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->default('planned');
            $table->timestamps();
            $table->index(['user_id', 'status', 'due_at']);
        });
        Schema::create('project_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('position')->default(0);
            $table->unsignedInteger('completed')->default(0);
            $table->timestamps();
            $table->index(['project_id', 'position']);
        });
        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('color')->nullable();
            $table->string('unit', 16);
            $table->decimal('purchased_quantity', 12, 3);
            $table->decimal('paid_amount', 12, 2);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'name']);
        });
        Schema::create('project_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->decimal('planned_quantity', 12, 3)->default(0);
            $table->decimal('used_quantity', 12, 3)->default(0);
            $table->boolean('available')->default(false);
            $table->decimal('unit_cost_snapshot', 12, 6);
            $table->decimal('cost_snapshot', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'material_id']);
        });
        Schema::create('counting_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('counting_project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->bigInteger('value')->default(0);
            $table->timestamps();
        });
        Schema::create('work_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('running');
            $table->timestampTz('started_at');
            $table->timestampTz('paused_at')->nullable();
            $table->unsignedBigInteger('duration_seconds')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
        Schema::create('pricing_calculations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->decimal('materials_cost', 12, 2)->default(0);
            $table->unsignedBigInteger('work_seconds')->default(0);
            $table->decimal('hourly_rate', 12, 2)->default(0);
            $table->decimal('extra_costs', 12, 2)->default(0);
            $table->string('method');
            $table->decimal('percentage', 7, 3)->default(0);
            $table->decimal('total_cost', 12, 2);
            $table->decimal('suggested_price', 12, 2);
            $table->decimal('final_price', 12, 2);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pricing_calculations');
        Schema::dropIfExists('work_sessions');
        Schema::dropIfExists('counters');
        Schema::dropIfExists('counting_projects');
        Schema::dropIfExists('project_materials');
        Schema::dropIfExists('materials');
        Schema::dropIfExists('project_steps');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('customers');
    }
};
