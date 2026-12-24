<?php

declare(strict_types=1);

namespace ServerList;

use Node\Program;
use Node\Trouble;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;

/** The ports the owner of a machine set aside for answers, and what to do when there are none, or none left. Only that owner can change it, on the machine. */
final class Ports
{
    public const string FILE = '/etc/byteprint-node/config.toml';

    public const string RESTART = 'systemctl restart byteprint-node';

    /** So many are proposed at once: one server needs one. */
    private const int STEP = 20;

    /** @param array<string, mixed> $said the answer of doors() @return array{first: int, last: int}|null */
    public static function from(array $said): ?array
    {
        $ports = array_values((array) ($said['ports'] ?? []));

        return count($ports) === 2 ? ['first' => (int) $ports[0], 'last' => (int) $ports[1]] : null;
    }

    /**
     * Asked for anew. Null: the node did not say. lacks: no_ports (none set aside), no_port (all taken), or null.
     *
     * @return array{range: array{first: int, last: int}|null, lacks: ?string}|null
     */
    public static function look(Server $server): ?array
    {
        try {
            $said = Program::of($server)->doors();
        } catch (Trouble) {
            return null;
        }
        $range = self::from($said);

        return ['range' => $range, 'lacks' => $range === null ? 'no_ports' : (is_int($said['free'] ?? null) ? null : 'no_port')];
    }

    /** The line for the settings on the machine: a range without addresses of the panel, or the one that is there, made longer so that no address changes. */
    public static function line(Node $node, ?array $now): string
    {
        if ($now !== null) {
            return self::write($now['first'], min(65535, $now['last'] + self::STEP));
        }
        $used = Allocation::query()->where('node_id', $node->id)->orderBy('port')->distinct()->pluck('port')->all();
        // From 32768 on Linux takes ports for connections of its own.
        foreach ([...range(25700, 32740, self::STEP), ...range(20000, 25680, self::STEP), ...range(10000, 19980, self::STEP)] as $first) {
            if (array_filter($used, static fn (int $port): bool => $port >= $first && $port < $first + self::STEP) === []) {
                return self::write($first, $first + self::STEP - 1);
            }
        }

        return self::write(25700, 25700 + self::STEP - 1);
    }

    /** Node found out itself that none are set aside. Before its version 1.3 the word was the one for anything missing. */
    public static function none(?string $why): bool
    {
        return in_array($why, ['no_ports', 'not_there'], true);
    }

    /** From 1.3 on the page of Node shows one command for it, as long as no range is there. Its own words for where. @return array{title: string, ports: string}|null */
    private static function page(?array $now): ?array
    {
        return $now === null && method_exists(Program::class, 'freePort') ? ['title' => (string) trans('ext-node::ui.menu'), 'ports' => (string) trans('ext-node::ui.ports')] : null;
    }

    /** What the sentence of a refusal names. @return array<string, string> */
    public static function names(Node $node, ?array $now): array
    {
        return (self::page($now) ?? []) + ['node' => $node->name, 'file' => self::FILE, 'line' => self::line($node, $now), 'restart' => self::RESTART];
    }

    /** The steps, for the page of an administrator. @return array{word: string, node: string, file: string, line: string, restart: string, now: ?string, page: array{title: string, ports: string}|null} */
    public static function steps(string $word, Node $node, ?array $now): array
    {
        return ['word' => $word, 'node' => $node->name, 'file' => self::FILE, 'line' => self::line($node, $now), 'restart' => self::RESTART,
            'now' => $now === null ? null : "$now[first]-$now[last]", 'page' => self::page($now)];
    }

    private static function write(int $first, int $last): string
    {
        return "motd_ports = \"$first-$last\"";
    }
}
