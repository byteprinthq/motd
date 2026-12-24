<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Pterodactyl\Models\Server;

/** A server got another address, or a new one came: no door may lead to a port of somebody else or sit where a server has to start. */
final class SettleDoors implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 50;

    public function __construct()
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        gc_collect_cycles(); // What the jobs before left lying. PHP itself waits with that until the worker is nearly full.
        Door::watch();
    }

    /** What the panel does with an address that matters here. */
    public static function after(Server $server): void
    {
        if ($server->wasRecentlyCreated || $server->wasChanged(['allocation_id', 'node_id'])) {
            self::dispatch();
        }
    }
}
