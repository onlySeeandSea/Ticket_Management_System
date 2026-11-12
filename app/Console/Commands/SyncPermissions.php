<?php

namespace App\Console\Commands;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;

/**
 * Run after deploying code that adds/removes App\Enums\Permission cases.
 * Does not overwrite role permission sets customised by administrators.
 */
class SyncPermissions extends Command
{
    protected $signature = 'helpdesk:sync-permissions';

    protected $description = 'Sync the permissions table with App\Enums\Permission and ensure built-in roles exist';

    public function handle(): int
    {
        $this->callSilently('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);
        $this->info('Permissions and roles synchronised.');

        return self::SUCCESS;
    }
}
