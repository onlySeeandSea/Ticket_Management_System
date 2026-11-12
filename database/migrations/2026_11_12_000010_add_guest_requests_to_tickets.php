<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Guest (not logged-in) requests, mainly "I can't access my account" /
 * portal password resets. The guest receives a one-time tracking code;
 * only its SHA-256 hash is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('client_email', 255)->nullable()->after('client_contact_number');
            $table->char('tracking_token_hash', 64)->nullable()->after('client_email');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn(['client_email', 'tracking_token_hash']);
        });
    }
};
