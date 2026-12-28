<?php

namespace App\Console\Commands;

use Database\Seeders\SlotLockFixtures;
use Illuminate\Console\Command;

class ResetFixtures extends Command
{
    protected $signature = 'slotlock:reset-fixtures';

    protected $description = 'Reset and reseed only the SlotLock fixtures in the local database';

    public function handle(SlotLockFixtures $fixtures): int
    {
        $fixtures->seed(reset: true);

        $this->info('SlotLock fixtures were reset and reseeded.');

        return self::SUCCESS;
    }
}
