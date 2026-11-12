<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Discord integration tables. Kept apart from the core ticket tables so the
 * integration can be removed or replaced without touching ticketing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discord_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('discord_user_id', 32)->unique(); // snowflake; never match on username
            $table->string('discord_username', 100)->nullable(); // display only
            $table->timestamp('linked_at');
            $table->timestamps();
        });

        Schema::create('discord_link_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('code_hash', 64)->unique(); // sha256 of the one-time code; plain code is never stored
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'expires_at']);
        });

        Schema::create('discord_ticket_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('channel_id', 32)->nullable()->unique();
            $table->string('notification_message_id', 32)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discord_ticket_channels');
        Schema::dropIfExists('discord_link_codes');
        Schema::dropIfExists('discord_accounts');
    }
};
