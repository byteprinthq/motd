<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Throwable;

/**
 * A game that runs and gives the list no answer, mostly because PROXY protocol is expected on one side only. Only the node can tell:
 * it asks the panel what to say when it got nothing from the server. Looked at from the panel, a firewall in between would look the same.
 */
final class Mute
{
    /** Seconds a game has run before silence means something. */
    private const int UP = 180;

    /** So long it has to go on, and so long apart two questions of the node still belong together. */
    private const int LASTS = 120;

    private const int GAP = 600;

    /** The node found nobody there. @return bool the game runs, and this has gone on for some minutes */
    public static function heard(Server $server): bool
    {
        $boot = self::boot($server);
        if ($boot === null || now()->getTimestamp() - $boot < self::UP) {
            self::forget($server);

            return false;
        }
        $mark = self::mark($server, $boot);
        $now = now()->getTimestamp();
        if ($mark === null || $now - $mark['seen'] > self::GAP) {
            $mark = ['boot' => $boot, 'from' => $now];
        }
        Cache::put(self::key($server), ['seen' => $now] + $mark, self::GAP);

        return $now - $mark['from'] >= self::LASTS;
    }

    /** For the page. The node is only asked when there is something to check. */
    public static function is(Server $server): bool
    {
        $mark = Cache::get(self::key($server));
        if (! is_array($mark) || $mark['seen'] - $mark['from'] < self::LASTS) {
            return false;
        }
        $boot = self::boot($server);

        return $boot !== null && self::mark($server, $boot) !== null;
    }

    public static function forget(Server $server): void
    {
        Cache::forget(self::key($server));
    }

    /** What was noted about this run of the game. After a restart it counts no more. @return array{boot: int, from: int, seen: int}|null */
    private static function mark(Server $server, int $boot): ?array
    {
        $mark = Cache::get(self::key($server));

        return is_array($mark) && abs($mark['boot'] - $boot) <= 30 ? $mark : null;
    }

    /** When the game that runs now was started. Null: none runs, or the node does not say. */
    private static function boot(Server $server): ?int
    {
        try {
            $now = Daemon::server($server)->details();
        } catch (Throwable) {
            return null;
        }

        return ($now['state'] ?? '') === 'running' ? now()->getTimestamp() - intdiv((int) ($now['utilization']['uptime'] ?? 0), 1000) : null;
    }

    private static function key(Server $server): string
    {
        return "motd:mute:$server->id";
    }
}
