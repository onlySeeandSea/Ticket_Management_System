<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_number', 30)->unique(); // MIS-2026-0001

            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            // Department at time of submission (users can move departments; reports must not shift).
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->constrained('ticket_categories')->restrictOnDelete();
            $table->foreignId('priority_id')->constrained('ticket_priorities')->restrictOnDelete();
            $table->foreignId('assigned_to_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('subject', 200);
            $table->text('description');
            $table->string('location', 200)->nullable();
            $table->json('category_details')->nullable(); // dynamic-form answers snapshot
            $table->string('status', 30)->default('new'); // App\Enums\TicketStatus
            $table->string('source', 20)->default('web'); // App\Enums\TicketSource

            $table->text('resolution_summary')->nullable();
            $table->foreignId('resolved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by_id')->nullable()->constrained('users')->nullOnDelete();

            // Lifecycle timestamps used for SLA and reporting.
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('first_responded_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('response_due_at')->nullable();
            $table->timestamp('resolution_due_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->unsignedTinyInteger('escalation_level')->default(0);
            $table->unsignedSmallInteger('reopened_count')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'priority_id']);
            $table->index(['assigned_to_id', 'status']);
            $table->index(['requester_id', 'status']);
            $table->index(['category_id', 'created_at']);
            $table->index(['department_id', 'created_at']);
            $table->index('created_at');
            $table->index('resolution_due_at');
        });

        Schema::create('ticket_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20); // claim, assign, transfer, unassign
            $table->string('remarks', 500)->nullable();
            $table->timestamp('assigned_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['ticket_id', 'assigned_at']);
            $table->index(['assigned_to_id', 'ended_at']);
        });

        // Conversation visible to the requester.
        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->string('source', 20)->default('web');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['ticket_id', 'created_at']);
        });

        // MIS-only notes. A separate table (not a flag on messages) so they can
        // never leak through a query that forgets to filter.
        Schema::create('ticket_internal_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['ticket_id', 'created_at']);
        });

        Schema::create('ticket_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by_id')->nullable()->constrained('users')->nullOnDelete();
            // What the file is attached to: the ticket itself, a message, an internal note, or the resolution.
            $table->nullableMorphs('attachable');
            $table->boolean('is_internal')->default(false); // true for internal-note attachments
            $table->string('disk', 30);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size');
            $table->char('checksum', 64); // sha256
            $table->timestamps();
            $table->softDeletes();

            $table->index(['ticket_id', 'is_internal']);
        });

        Schema::create('ticket_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignId('changed_by_id')->nullable()->constrained('users')->nullOnDelete(); // null = system
            $table->string('remarks', 1000)->nullable();
            $table->string('source', 20)->default('web');
            $table->timestamp('created_at');

            $table->index(['ticket_id', 'created_at']);
            $table->index(['to_status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_status_histories');
        Schema::dropIfExists('ticket_attachments');
        Schema::dropIfExists('ticket_internal_notes');
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('ticket_assignments');
        Schema::dropIfExists('tickets');
    }
};
