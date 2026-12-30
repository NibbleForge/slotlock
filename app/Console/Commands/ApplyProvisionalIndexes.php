<?php

namespace App\Console\Commands;

use App\Support\LocalMongoDatabase;
use App\Support\ProvisionalMongoIndexes;
use Illuminate\Console\Command;

class ApplyProvisionalIndexes extends Command
{
    protected $signature = 'slotlock:indexes';

    protected $description = 'Apply the provisional MongoDB indexes to the local SlotLock database';

    public function handle(LocalMongoDatabase $target, ProvisionalMongoIndexes $indexes): int
    {
        $indexes->apply($target->connect());

        $this->info('Provisional indexes '.ProvisionalMongoIndexes::VERSION.' are ready.');

        return self::SUCCESS;
    }
}
