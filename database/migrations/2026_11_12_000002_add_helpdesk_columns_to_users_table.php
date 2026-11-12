<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Nullable so SSO-only accounts (no local password) can be supported later.
            $table->string('password')->nullable()->change();

            // Added nullable first so existing rows can be backfilled (see below).
            $table->unsignedBigInteger('role_id')->nullable()->after('id');
            $table->foreignId('department_id')->nullable()->after('role_id')->constrained()->nullOnDelete();
            $table->string('user_type', 20)->nullable()->after('email'); // App\Enums\UserType
            $table->string('id_number', 50)->nullable()->unique()->after('user_type'); // student / employee number
            $table->string('phone', 30)->nullable()->after('id_number');
            $table->boolean('is_active')->default(true)->after('phone');
            $table->timestamp('last_login_at')->nullable()->after('is_active');
            $table->softDeletes();
        });

        // Existing accounts (if any) become requesters; admins can promote them afterwards.
        if (DB::table('users')->exists()) {
            $requesterId = DB::table('roles')->where('slug', 'requester')->value('id')
                ?? DB::table('roles')->insertGetId([
                    'slug' => 'requester',
                    'name' => 'Requester',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('users')->whereNull('role_id')->update(['role_id' => $requesterId]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id')->nullable(false)->change();
            $table->foreign('role_id')->references('id')->on('roles')->restrictOnDelete();
            $table->index(['role_id', 'is_active']);
        });

        // External identity providers (Google Workspace / Microsoft 365 SSO), added later
        // without changing the users table. Discord has its own table (discord_accounts).
        Schema::create('user_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('provider_user_id');
            $table->timestamps();

            $table->unique(['provider', 'provider_user_id']);
            $table->unique(['user_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_identities');

        // Foreign keys first: MySQL won't drop an index a foreign key relies on.
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropForeign(['department_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role_id', 'is_active']);
            $table->dropUnique(['id_number']);
            $table->dropColumn(['role_id', 'department_id', 'user_type', 'id_number', 'phone', 'is_active', 'last_login_at', 'deleted_at']);
            $table->string('password')->nullable(false)->change();
        });
    }
};
