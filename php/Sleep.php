<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Throwable;

/** Stops servers nobody plays on. Only when the game itself said "nobody" at every look, without a gap. */
final class Sleep
{
    /** Once a minute. */
    public static function look(float $until = INF): void
    {
        $owner = new Owner;
        $end = min($until, microtime(true) + 45);
        foreach (Door::servers('sleeps')->shuffle() as $server) {
            if (microtime(true) > $end) {
                return;
            }
            // The extension Automation has a rule for this. Two that stop the same server would get in each other's way.
            if (Owner::automates($server)) {
                Cache::forget(self::key($server));

                continue;
            }
            if (Round::leftOut($server->node_id)) {
                // Not known means not empty.
                Cache::forget(self::key($server));

                continue;
            }
            try {
                self::one($server, $owner);
            } catch (Throwable $trouble) {
                Door::silent($server, $trouble);
                // Not known means not empty.
                Cache::forget(self::key($server));
            }
        }
    }

    public static function one(Server $server, Owner $owner): void
    {
        $sheet = new Sheet($server);
        $wake = $sheet->wake();
        // A server that nobody can wake is not put to sleep.
        if (! $sheet->isOn() || $sheet->door() === null || ! $wake['sleep'] || $wake['who'] === 'nobody' || $wake['who'] === 'everybody' && ! $owner->everybody() || ! $owner->wants($server) || ! $owner->joins($server) || $server->status !== null || $server->transfer !== null) {
            Cache::forget(self::key($server));

            return;
        }
        // A backup, another game being put in: not in the middle of it, and the time begins anew afterwards.
        if (Busy::with($server)) {
            Cache::forget(self::key($server));

            return;
        }
        $now = Daemon::server($server)->details();
        $wait = max($wake['minutes'], $owner->shortest()) * 60;
        $running = ($now['state'] ?? '') === 'running';
        $count = $running ? Ping::count($server) : null;
        // For the page: it runs for some minutes and still does not say how many play.
        $running && $count === null && (int) ($now['utilization']['uptime'] ?? 0) > 180_000 ? Cache::put(self::silentKey($server), 1, 86400) : Cache::forget(self::silentKey($server));
        if (! $running || $count !== 0) {
            Cache::forget(self::key($server));

            return;
        }
        $since = Cache::get(self::key($server));
        if (! is_array($since) || $since['seen'] < time() - 150) {
            // The first look, or some were left out: then somebody may have been on meanwhile.
            $since = ['from' => time()];
        }
        Cache::put(self::key($server), ['from' => $since['from'], 'seen' => time()], 600);
        if (time() - $since['from'] < $wait || (int) ($now['utilization']['uptime'] ?? 0) < $wait * 1000) {
            return;
        }
        Cache::forget(self::key($server));
        if (Ping::count($server) !== 0 || Busy::with($server)) {
            return;
        }
        Daemon::server($server)->power('stop');
        Cache::forget("motd:power:$server->id");
        Activity::event('server:motd.sleep')->subject($server)->property(['minutes' => intdiv($wait, 60)])->log();
    }

    /** Is it known that this server does not tell how many play? */
    public static function isSilent(Server $server): bool
    {
        return Cache::has(self::silentKey($server));
    }

    private static function silentKey(Server $server): string
    {
        return "motd:server-silent:$server->id";
    }

    private static function key(Server $server): string
    {
        return "motd:empty:$server->id";
    }
}
