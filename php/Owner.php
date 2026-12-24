<?php

declare(strict_types=1);

namespace ServerList;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use Throwable;

/** What the owner of the panel decided. Read anew each time: a queue worker lives longer than a setting. */
final class Owner
{
    /** What people may change by themselves. */
    public const array PARTS = ['texts', 'numbers', 'hover', 'version', 'icon', 'work', 'wake', 'sleep', 'real'];

    /** One wrong tick there and nobody gets in: only when the owner says so. */
    public const array USUAL = ['texts', 'numbers', 'hover', 'version', 'icon', 'work', 'wake', 'sleep'];

    /** Where the line of the owner can stand. */
    public const array PLACES = ['list', 'join', 'hover'];

    private readonly ExtensionSettings $settings;

    public function __construct()
    {
        $this->settings = new ExtensionSettings('motd');
    }

    /** The default text of the owner, or the one that comes along, in this language. */
    public function text(string $moment, string $kind, string $language): string
    {
        $own = $this->settings->get("{$kind}_$moment");

        return is_string($own) && trim($own) !== '' ? Writing::lines($own, $kind === 'join' ? Sheet::JOIN_LINES : 2) : (string) trans("ext-motd::texts.$moment.first.$kind", [], $language);
    }

    public function waking(string $language): string
    {
        $own = $this->settings->get('waking');

        return is_string($own) && trim($own) !== '' ? Writing::lines($own, Sheet::JOIN_LINES) : (string) trans('ext-motd::texts.waking', [], $language);
    }

    /** @return list<string> */
    public function may(User $user): array
    {
        $may = $this->settings->get('may', self::USUAL);

        return $user->root_admin ? self::PARTS : array_values(array_intersect(self::PARTS, is_array($may) ? $may : self::USUAL));
    }

    public function line(string $place): string
    {
        $line = $this->settings->get('line');
        $places = $this->settings->get('line_at', ['list']);

        return is_string($line) && is_array($places) && in_array($place, $places, true) ? trim(Writing::lines($line, 1)) : '';
    }

    public function everybody(): bool
    {
        return (bool) $this->settings->get('everybody', true);
    }

    /** Minutes between two starts by joining. */
    public function pause(): int
    {
        return max(1, (int) $this->settings->get('pause', 10));
    }

    public function daily(): int
    {
        return max(1, (int) $this->settings->get('daily', 12));
    }

    public function shortest(): int
    {
        return max(5, (int) $this->settings->get('shortest', 10));
    }

    /** Is this a server for Minecraft (Java Edition), on a node where the owner wants this? */
    public function wants(Server $server): bool
    {
        if ((bool) $this->settings->fields($server->node)->get('off', false)) {
            return false;
        }

        return match ($this->settings->fields($server->egg)->get('use')) {
            'yes' => true,
            'no' => false,
            default => self::looksRight($server),
        };
    }

    public static function looksRight(Server $server): bool
    {
        $about = strtolower($server->egg->name.' '.$server->startup);
        if (preg_match('/bedrock|nukkit|pocketmine|geyser/', $about) === 1) {
            return false;
        }

        return in_array('eula', (array) $server->egg->inherit_features, true) || preg_match('/velocity|bungeecord|waterfall/', $about) === 1;
    }

    /** May joining start this server (and, with that, may it be stopped when nobody is on)? Plans decides. */
    public function joins(Server $server): bool
    {
        return Allowed::open($server) && (bool) Allowed::limit($server, 'wake', true);
    }

    /** May a new picture of one's own be chosen? Pictures that are there stay. */
    public function ownIcons(Server $server): bool
    {
        return (bool) Allowed::limit($server, 'icon', true);
    }

    /** Another extension of ours that is switched on. */
    /** Automation has a rule that stops an empty server. It is left to that, unless Plans closes Automation on this server. */
    public static function automates(Server $server): bool
    {
        if (! self::has('automation')) {
            return false;
        }
        try {
            return ! self::has('plans') || ! class_exists(\Plans\Plans::class) || \Plans\Plans::open('automation', $server);
        } catch (Throwable $trouble) {
            report($trouble);

            return true;
        }
    }

    public static function has(string $extension): bool
    {
        return app(ExtensionRepository::class)->enabled()->has($extension);
    }
}
