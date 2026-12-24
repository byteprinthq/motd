<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Throwable;

/** Starts a server because somebody wanted to join. */
final class WakeServer implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 50;

    /** Longer than this nobody waits for a server. */
    private const int SECONDS = 60;

    private readonly int $asked;

    public function __construct(private readonly string $server, private readonly string $player)
    {
        $this->asked = now()->getTimestamp();
        $this->afterCommit();
    }

    public function handle(): void
    {
        $server = Server::query()->where('uuid', $this->server)->first();
        if ($server === null) {
            return;
        }
        $sheet = new Sheet($server);
        $owner = new Owner;
        // The queue may have been busy for long, and meanwhile somebody may have changed their mind.
        $late = now()->getTimestamp() - $this->asked > self::SECONDS;
        $power = Moment::power($server, true);
        if ($late || ! $sheet->isOn() || ! $owner->wants($server) || ! (new Wake($sheet, $owner))->mayWake($this->player) || Busy::with($server) || $power !== 'offline' || Moment::of($server, $sheet, $power) !== Moment::Off) {
            Cache::forget(Wake::startedKey($server));

            return;
        }
        try {
            Daemon::server($server)->power('start');
        } catch (Throwable $problem) {
            Cache::forget(Wake::startedKey($server));

            throw $problem;
        }
        Cache::forget("motd:power:$server->id");
        Activity::event('server:motd.wake')->subject($server)->property(['player' => $this->player])->log();
    }
}
