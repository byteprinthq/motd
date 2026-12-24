<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Throwable;

/** What a server that does not answer is doing right now. */
enum Moment: string
{
    case Off = 'off';
    case Starting = 'starting';
    case Work = 'work';
    case Installing = 'installing';
    case Suspended = 'suspended';

    /**
     * @param string|null $power what the node says, or null when nobody asked it
     */
    public static function of(Server $server, Sheet $sheet, ?string $power): self
    {
        return match (true) {
            $server->isSuspended() => self::Suspended,
            // Installing, installing failed, a backup is brought back, on the way to another node.
            $server->status !== null, $server->installed_at === null, $server->transfer !== null => self::Installing,
            in_array($power, ['starting', 'running'], true) => self::Starting,
            $sheet->isWork(), (bool) $server->node->maintenance_mode => self::Work,
            default => self::Off,
        };
    }

    /** offline, starting, running, stopping; null when the node is silent. Remembered for some seconds: many may ask at once. */
    public static function power(Server $server, bool $fresh = false): ?string
    {
        $key = "motd:power:$server->id";
        $known = $fresh ? null : Cache::get($key);
        if (is_string($known)) {
            return $known;
        }
        try {
            $power = (string) (Daemon::server($server)->details()['state'] ?? 'offline');
        } catch (Throwable) {
            return null;
        }
        Cache::put($key, $power, 4);

        return $power;
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_column(self::cases(), 'value');
    }
}
