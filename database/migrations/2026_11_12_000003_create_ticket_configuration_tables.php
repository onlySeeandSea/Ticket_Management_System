<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_priorities', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 30)->unique();
            $table->string('name', 50);
            $table->unsignedTinyInteger('level')->unique(); // higher = more urgent
            $table->string('color', 20)->default('zinc');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ticket_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('ticket_categories')->nullOnDelete();
            $table->string('slug', 80)->unique();
            $table->string('name', 100);
            $table->string('description')->nullable();
            $table->string('icon', 50)->nullable();
            $table->foreignId('default_priority_id')->nullable()->constrained('ticket_priorities')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'sort_order']);
        });

        // Category-specific fields for the dynamic ticket form.
        // Answers are stored as a JSON snapshot on tickets.category_details.
        Schema::create('ticket_category_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('ticket_categories')->cascadeOnDelete();
            $table->string('key', 50);
            $table->string('label', 150);
            $table->string('type', 20); // text, textarea, number, select
            $table->json('options')->nullable(); // choices for select fields
            $table->string('help_text')->nullable();
            $table->boolean('is_required')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['category_id', 'key']);
        });

        // SLA targets per priority, optionally overridden per category.
        Schema::create('sla_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('priority_id')->constrained('ticket_priorities')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('ticket_categories')->cascadeOnDelete();
            $table->unsignedInteger('response_minutes');
            $table->unsignedInteger('resolution_minutes');
            $table->unsignedInteger('escalate_after_minutes')->nullable();
            $table->unsignedInteger('reminder_interval_minutes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['priority_id', 'category_id']);
        });

        // Per-year counter for MIS-YYYY-NNNN ticket numbers (row-locked on use).
        Schema::create('ticket_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_sequences');
        Schema::dropIfExists('sla_policies');
        Schema::dropIfExists('ticket_category_fields');
        Schema::dropIfExists('ticket_categories');
        Schema::dropIfExists('ticket_priorities');
    }
};
