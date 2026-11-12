<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Configurable feedback forms. The institution's actual form will be supplied
 * later; questions are rows, not columns, so the form can change without a
 * migration. Two answers are also promoted onto `feedback` for fast reporting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_forms', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedSmallInteger('version')->default(1);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('feedback_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feedback_form_id')->constrained()->cascadeOnDelete();
            $table->string('key', 50);
            $table->string('label', 500);
            $table->string('type', 20); // rating, single_choice, multi_choice, text, textarea
            $table->json('options')->nullable();
            $table->string('help_text')->nullable();
            $table->boolean('is_required')->default(true);
            // Marks the question whose answer feeds feedback.resolution_outcome / overall_rating.
            $table->string('maps_to', 30)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['feedback_form_id', 'key']);
        });

        Schema::create('feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('feedback_form_id')->constrained()->restrictOnDelete();
            $table->foreignId('submitted_by_id')->nullable()->constrained('users')->nullOnDelete();
            // Staff who resolved the ticket at the time of feedback (assignment can change later).
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('attempt')->default(1);
            $table->string('resolution_outcome', 20)->nullable(); // resolved, partial, unresolved
            $table->unsignedTinyInteger('overall_rating')->nullable(); // 1-5
            $table->text('comments')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();

            // One submission per ticket per attempt (blocks double-submits at the DB level).
            $table->unique(['ticket_id', 'attempt']);
            $table->index(['staff_id', 'submitted_at']);
            $table->index('submitted_at');
        });

        Schema::create('feedback_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feedback_id')->constrained('feedback')->cascadeOnDelete();
            $table->foreignId('feedback_question_id')->constrained()->restrictOnDelete();
            $table->text('value')->nullable();
            $table->decimal('numeric_value', 8, 2)->nullable();
            $table->timestamps();

            $table->unique(['feedback_id', 'feedback_question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_answers');
        Schema::dropIfExists('feedback');
        Schema::dropIfExists('feedback_questions');
        Schema::dropIfExists('feedback_forms');
    }
};
