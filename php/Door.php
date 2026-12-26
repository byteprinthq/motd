<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Support\Facades\Cache;
use Node\Program;
use Node\Trouble;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\ExtensionSetting;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Throwable;

/** The port people connect to. It belongs to the program on the node; the port of the server itself stays free for the server. */
final class Door
{
    /** Even when nothing changed, it is looked at again after so many seconds. */
    private const int SURE = 3600;

    /** So many ports are tried for a new door. */
    private const int TRIES = 40;

    /**
     * Makes the door as the sheet wants it, or takes it away. Every change ends here.
     *
     * @throws Trouble
     */
    public static function settle(Server $server, bool $look = true): void
    {
        Cache::lock("motd:door:$server->id", 60)->block(20, function () use ($server, $look): void {
            $sheet = new Sheet($server);
            $owner = new Owner;
            $door = $sheet->door();
            if ($door !== null && $door['node'] !== $server->node_id) {
                self::close($server, $door);
                $door = null;
            }
            if (! $sheet->isOn() || ! $owner->wants($server) || $server->allocation === null) {
                if ($door !== null) {
                    self::take(Program::of($server), $door['port']);
                }
                $sheet->setDoor(null);
                self::trouble($server, null);

                return;
            }
            $to = $server->allocation->port;
            // It would lead to a port that is somebody else's by now, or it sits on an address a server needs at its start.
            if ($door !== null && ($door['to'] !== $to || self::isAddress($server, $door['port']))) {
                $program = Program::of($server);
                $kept = self::isAddress($server, $door['port']);
                self::take($program, $door['port']);
                $sheet->setDoor(null);
                $kept && $sheet->forgetPort();
                $door = null;
            }
            // Kept on the node for the time in which the panel cannot be asked.
            $answer = Answer::of($sheet, $owner, Moment::of($server, $sheet, null)) + ['icon' => null, 'ask' => true, 'real_address' => $sheet->realAddress()];
            $names = self::names($sheet, $owner, $server);
            $sum = hash('sha256', (string) json_encode([$to, $answer, $names]));
            if (! $look && $door !== null && $door['sum'] === $sum && $door['seen'] > time() - self::SURE) {
                return;
            }
            $program = Program::of($server);
            $there = $program->doors();
            $is = $door !== null && in_array($door['port'], array_column($there['doors'], 'port'), true);
            // From 1.2 the program turns strangers away by itself. An older one does not know the word.
            $knows = in_array('names', (array) ($there['options'] ?? []), true);
            if (! $is || $door['sum'] !== $sum || ($door['names'] ?? false) !== $knows) {
                $port = self::open($server, $program, $door['port'] ?? $sheet->lastPort(), $to, $answer + ($knows && $names !== null ? ['names' => $names, 'stranger' => $answer['refusal']] : []));
                $door = ['node' => $server->node_id, 'port' => $port, 'to' => $to, 'sum' => $sum, 'names' => $knows, 'seen' => time()];
            }
            // Ours from before that nobody remembers, after a panel was put back from a copy.
            foreach ($there['doors'] as $other) {
                if ($other['port'] !== $door['port'] && ($other['ask'] ?? false)) {
                    $program->removeDoor($other['port']);
                }
            }
            $sheet->setDoor(['seen' => time()] + $door);
            self::trouble($server, null);
        });
    }

    /** The port from before, so that the address stays; otherwise a free one. @param array<string, mixed> $answer */
    private static function open(Server $server, Program $program, ?int $before, int $to, array $answer): int
    {
        return Cache::lock("motd:ports:$server->node_id", 30)->block(15, function () use ($server, $program, $before, $to, $answer): int {
            if ($before !== null) {
                try {
                    $program->setDoor($before, $to, $answer);

                    return $before;
                } catch (Trouble $trouble) {
                    throw_unless(in_array($trouble->reason, ['port_taken', 'port_kept', 'no_ports'], true), $trouble);
                }
            }
            // The first one the program calls free may be an address of the panel, or taken by another program on that machine.
            $there = $program->doors();
            $range = Ports::from($there);
            if ($range === null) {
                throw new Refused('no_ports', Ports::names($server->node, null), 409);
            }
            $all = range($range['first'], min($range['last'], $range['first'] + 5000));
            $kept = Allocation::query()->where('node_id', $server->node_id)->whereIn('port', $all)->pluck('port')->all();
            $first = is_int($there['free'] ?? null) ? [$there['free']] : [];
            foreach (array_slice(array_diff(array_unique([...$first, ...($first === [] ? [] : $all)]), $kept), 0, self::TRIES) as $port) {
                try {
                    $program->setDoor($port, $to, $answer);

                    return $port;
                } catch (Trouble $trouble) {
                    throw_unless(in_array($trouble->reason, ['port_taken', 'port_kept'], true), $trouble);
                }
            }

            throw new Refused('no_port', Ports::names($server->node, $range), 409);
        });
    }

    private static function isAddress(Server $server, int $port): bool
    {
        return Allocation::query()->where('node_id', $server->node_id)->where('port', $port)->exists();
    }

    /** Away with it. That it is gone already is fine; a silent program may still have it. */
    private static function take(Program $program, int $port): void
    {
        try {
            $program->removeDoor($port);
        } catch (Trouble $trouble) {
            throw_unless(in_array($trouble->reason, ['not_found', 'missing', 'not_there', 'no_ports'], true), $trouble);
        }
    }

    /** Who may wake it, when only people on the whitelist may. Null: the panel is asked for everybody. @return list<string>|null */
    private static function names(Sheet $sheet, Owner $owner, Server $server): ?array
    {
        if ($sheet->wake()['who'] !== 'whitelist') {
            return null;
        }
        $names = (new Wake($sheet, $owner))->whitelist();
        if ($names === null || count($names) > 5000) {
            return null;
        }
        sort($names);

        return $names;
    }

    /** What went wrong at the last try, for the page. */
    /** A node that does not answer is not asked for its other servers. */
    public static function silent(Server $server, Throwable $trouble): void
    {
        if (Round::noAnswer($trouble) || $trouble instanceof Trouble && $trouble->reason === 'silent') {
            Round::leaveOut($server->node_id);
        }
    }

    public static function trouble(Server $server, ?Throwable $trouble): void
    {
        $key = "motd:trouble:$server->id";
        $trouble === null ? Cache::forget($key) : Cache::put($key, match (true) { $trouble instanceof Trouble => $trouble->reason, $trouble instanceof Refused => $trouble->word, default => 'failed' }, 900);
    }

    public static function lastTrouble(Server $server): ?string
    {
        return Cache::get("motd:trouble:$server->id");
    }

    /** Every minute, and when a server gets another address: doors that must not stay as they are. A node is only asked where one has to be looked at. */
    /** Asked before anything runs: is there a server with one of these settings? */
    public static function waits(string ...$keys): bool
    {
        return (bool) rescue(fn (): bool => ExtensionSetting::query()->where('extension', 'motd')->whereIn('key', $keys)->whereNotNull('server_id')->exists(), false, false);
    }

    public static function watch(float $until = INF): void
    {
        foreach (self::servers('door')->shuffle() as $server) {
            if (microtime(true) > $until) {
                return;
            }
            if (Round::leftOut($server->node_id)) {
                continue;
            }
            $door = (new Sheet($server))->door();
            if ($door === null) {
                continue;
            }
            $moved = ! ($door['node'] === $server->node_id && $door['to'] === $server->allocation?->port && ! self::isAddress($server, $door['port']));
            // The door holds a copy of the whitelist, to turn strangers away by itself. The list changes without this page: on the Players
            // page, in the game, in the files. So it is read again, and the node is only told when something is different.
            if (! $moved && ! (($door['names'] ?? false) && (new Sheet($server))->wake()['who'] === 'whitelist')) {
                continue;
            }
            try {
                self::settle($server, $moved);
            } catch (Throwable $trouble) {
                self::silent($server, $trouble);
                self::trouble($server, $trouble);
            }
        }
    }

    /** @param array{node: int, port: int} $door */
    public static function close(Server $server, array $door): void
    {
        try {
            $node = Node::query()->find($door['node']);
            if ($node !== null) {
                // The program asks for the server by its uuid, so a server that moved away is still known there.
                Program::of((clone $server)->setRelation('node', $node))->removeDoor($door['port']);
            }
        } catch (Throwable) {
            // The node is silent, or the door is gone. The program itself clears up when the folder of the server is gone.
        }
    }

    /** Every few minutes: times pass, names, ports and states change. */
    public static function refreshAll(float $until = INF): void
    {
        $end = min($until, microtime(true) + 45);
        foreach (self::servers('on')->merge(self::servers('door'))->unique('id')->shuffle() as $server) {
            if (microtime(true) > $end) {
                return;
            }
            if (Round::leftOut($server->node_id)) {
                continue;
            }
            try {
                $sheet = new Sheet($server);
                if ($sheet->isOn() && Cache::add("motd:icon:$server->id", 1, 3600)) {
                    $sheet->lookAtIcon();
                }
                if (Round::leftOut($server->node_id)) {
                    continue;
                }
                self::settle($server, look: false);
            } catch (Throwable $trouble) {
                // A silent node has its last answer. The next look is in five minutes.
                self::silent($server, $trouble);
                self::trouble($server, $trouble);
            }
        }
    }

    /** Takes all doors away and keeps what was written. @return int doors that are left because their node is silent */
    public static function closeAll(): int
    {
        $left = 0;
        foreach (self::servers('door') as $server) {
            $sheet = new Sheet($server);
            try {
                $door = $sheet->door();
                if ($door !== null) {
                    Program::of($server)->removeDoor($door['port']);
                }
                $sheet->setDoor(null);
            } catch (Trouble $trouble) {
                $trouble->reason === 'not_found' ? $sheet->setDoor(null) : $left++;
            } catch (Throwable) {
                $left++;
            }
        }

        return $left;
    }

    /** @return \Illuminate\Support\Collection<int, Server> servers with a row of this name */
    public static function servers(string $key): \Illuminate\Support\Collection
    {
        return Server::query()->with(['node', 'egg', 'allocation'])
            ->whereIn('id', ExtensionSetting::query()->where('extension', 'motd')->where('key', $key)->whereNotNull('server_id')->select('server_id'))->get()->toBase();
    }

    /** What people type into the game. */
    public static function host(Server $server): string
    {
        $allocation = $server->allocation;
        $alias = (string) $allocation?->ip_alias;

        return $alias !== '' ? $alias : (filter_var($allocation?->ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ?: $server->node->fqdn);
    }
}
