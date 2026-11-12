<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Production-safe reference data only. No user accounts are seeded here:
 * create the first administrator with `php artisan helpdesk:create-admin`.
 *
 * For local sample data run: php artisan db:seed --class=DemoSeeder
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            TicketCatalogSeeder::class,
        ]);
    }
}
