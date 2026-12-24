<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Console\Command;

/** For whoever wants every door gone before the extension goes, and to know whether that worked. */
final class CloseCommand extends Command
{
    protected $signature = 'motd:close';

    protected $description = 'Take the doors of the extension Server List away on all nodes. What people wrote is kept.';

    public function handle(): int
    {
        $left = Door::closeAll();
        $left === 0 ? $this->info('All doors are gone.') : $this->error("$left left: their nodes did not answer. Try again when they do.");

        return $left === 0 ? self::SUCCESS : self::FAILURE;
    }
}
