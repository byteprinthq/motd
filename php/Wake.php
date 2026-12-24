<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Throwable;

/**
 * Somebody tries to join a server that is off. The name is only what a stranger wrote, so the limits have to hold even when
 * every name is a lie: one start in so many minutes, so many a day, and few from one address on the whole panel.
 */
final class Wake
{
    /** Starts from one address in a day, for all servers together. */
    public const int PER_ADDRESS = 6;

    /** So long a server that was woken counts as starting, before the node says so. */
    private const int BEGINS = 45;

    public function __construct(private readonly Sheet $sheet, private readonly Owner $owner) {}

    public static function startedKey(Server $server): string
    {
        return "motd:started:$server->id";
    }

    /** Is the server started for this one? */
    public function ask(string $name, string $address): bool
    {
        $server = $this->sheet->server;
        if (preg_match('/^[A-Za-z0-9_]{2,16}$/D', $name) !== 1 || ! $this->mayWake($name)) {
            return false;
        }
        $day = self::dayKey($server);
        $from = 'motd:from:'.hash('sha256', self::network($address)).':'.now()->toDateString();
        // The one who gets this in starts the server, however many come at the same moment.
        if (! Cache::add(self::pauseKey($server), 1, $this->owner->pause() * 60)) {
            return false;
        }
        // Counted and compared in one step, so that two at once do not both get the last one.
        $counted = [];
        foreach ([$day => $this->owner->daily(), $from => self::PER_ADDRESS] as $key => $most) {
            Cache::add($key, 0, 86400);
            $counted[] = $key;
            if ((int) Cache::increment($key) > $most) {
                array_map(Cache::decrement(...), $counted);
                Cache::forget(self::pauseKey($server));

                return false;
            }
        }
        Cache::put(self::startedKey($server), 1, self::BEGINS);
        WakeServer::dispatch($server->uuid, $name);

        return true;
    }

    /** Why nobody who joins now starts it; null: somebody can. Without the limit for one address, as the list is the same for all. */
    public function closed(): ?string
    {
        $server = $this->sheet->server;
        $who = $this->sheet->wake()['who'];

        return match (true) {
            ! $this->owner->joins($server) => 'plan',
            $who === 'nobody' => 'nobody',
            $who === 'everybody' && ! $this->owner->everybody() => 'forbidden',
            Cache::has(self::pauseKey($server)) => 'pause',
            (int) Cache::get(self::dayKey($server), 0) >= $this->owner->daily() => 'day',
            Busy::with($server) => 'busy',
            $who === 'whitelist' && ($this->whitelist() ?? []) === [] => 'whitelist',
            default => null,
        };
    }

    private static function dayKey(Server $server): string
    {
        return "motd:day:$server->id:".now()->toDateString();
    }

    public static function pauseKey(Server $server): string
    {
        return "motd:pause:$server->id";
    }

    public function mayWake(string $name): bool
    {
        return $this->owner->joins($this->sheet->server) && match ($this->sheet->wake()['who']) {
            'everybody' => $this->owner->everybody(),
            'whitelist' => in_array(strtolower($name), $this->whitelist() ?? [], true),
            default => false,
        };
    }

    /** @return list<string>|null names in small letters; null: the node did not say */
    public function whitelist(): ?array
    {
        $server = $this->sheet->server;

        return Cache::remember("motd:whitelist:$server->id", 30, static function () use ($server): ?array {
            try {
                $files = Daemon::server($server)->files();
                $there = array_filter($files->getDirectory('/'), static fn (array $one): bool => ($one['name'] ?? '') === 'whitelist.json');
                $list = $there === [] ? [] : json_decode($files->getContent('whitelist.json', 2 * 1024 * 1024), true);
            } catch (Throwable) {
                return null;
            }

            return is_array($list) ? array_values(array_map(static fn (string $one): string => strtolower($one), array_filter(array_column($list, 'name'), static fn (mixed $one): bool => is_string($one) && preg_match('/^[A-Za-z0-9_]{1,16}$/D', $one) === 1))) : [];
        });
    }

    /** One house, one address: with IPv6 everybody has more addresses than one can count. */
    private static function network(string $address): string
    {
        $raw = @inet_pton($address);

        return $raw !== false && strlen($raw) === 16 ? substr($raw, 0, 8) : $address;
    }
}
