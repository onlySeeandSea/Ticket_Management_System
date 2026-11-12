<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Aligns the schema with the office's paper forms:
 *  - Transactions Form (FM-TM-MIS-03): client profile, transaction type, RESULTS,
 *    "Assisted by" / "Accomplished by".
 *  - Clients' Login Sheet: continuous 5-digit transaction number, client name,
 *    sex, service availed, status, contact number, client acknowledgement.
 *
 * Client details are stored on the ticket because walk-in clients (e.g. visitors)
 * may not have an account, and the log must reflect who was served at the time.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('user_type', 'staff')->update(['user_type' => 'non_academic']);

        Schema::table('users', function (Blueprint $table) {
            $table->char('sex', 1)->nullable()->after('user_type'); // App\Enums\Sex
        });

        Schema::table('tickets', function (Blueprint $table) {
            // Walk-in clients may have no account.
            $table->foreignId('requester_id')->nullable()->change();
            $table->foreignId('logged_by_id')->nullable()->after('requester_id')->constrained('users')->nullOnDelete();

            $table->unsignedInteger('sequence_number')->after('ticket_number');

            $table->string('client_type', 20)->after('department_id'); // App\Enums\UserType
            $table->string('client_id_number', 50)->nullable()->after('client_type');
            $table->string('client_last_name', 100)->after('client_id_number');
            $table->string('client_first_name', 100)->after('client_last_name');
            $table->string('client_middle_initial', 5)->nullable()->after('client_first_name');
            $table->char('client_sex', 1)->nullable()->after('client_middle_initial');
            $table->string('client_contact_number', 30)->nullable()->after('client_sex');

            $table->text('description')->nullable()->change();

            // RESULTS section.
            $table->string('result', 30)->nullable()->after('status'); // App\Enums\TicketResult
            $table->string('endorsed_to', 150)->nullable()->after('result');
            $table->timestamp('result_recorded_at')->nullable()->after('endorsed_to');

            $table->timestamp('canceled_at')->nullable()->after('closed_at');
            $table->foreignId('canceled_by_id')->nullable()->after('closed_by_id')->constrained('users')->nullOnDelete();
            // "Client signature / date (upon completion of transaction)".
            $table->timestamp('client_acknowledged_at')->nullable()->after('canceled_at');

            $table->index(['client_last_name', 'client_first_name']);
            $table->index('client_id_number');
        });

        // One sequence row per year, or year 0 for a never-resetting sequence.
        // (ticket_sequences.year already allows 0.)
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['client_last_name', 'client_first_name']);
            $table->dropIndex(['client_id_number']);
            $table->dropForeign(['logged_by_id']);
            $table->dropForeign(['canceled_by_id']);
            $table->dropColumn([
                'logged_by_id', 'sequence_number', 'client_type', 'client_id_number', 'client_last_name',
                'client_first_name', 'client_middle_initial', 'client_sex', 'client_contact_number',
                'result', 'endorsed_to', 'result_recorded_at', 'canceled_at', 'canceled_by_id', 'client_acknowledged_at',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('sex');
        });

        DB::table('users')->where('user_type', 'non_academic')->update(['user_type' => 'staff']);
    }
};
