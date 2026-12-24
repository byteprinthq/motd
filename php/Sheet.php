<?php

declare(strict_types=1);

namespace ServerList;

use Carbon\CarbonImmutable;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/** What was written for one server. Goes with the server when it is deleted. */
final class Sheet
{
    public const int JOIN_LINES = 5;

    public const int HOVER_LINES = 10;

    private readonly ExtensionSettings $settings;

    /** @var array<string, mixed> */
    private array $data;

    public function __construct(public readonly Server $server)
    {
        $this->settings = (new ExtensionSettings('motd'))->for($server);
        $data = $this->settings->get('sheet');
        $this->data = is_array($data) ? $data : [];
    }

    public function isOn(): bool
    {
        return (bool) $this->settings->get('on', false);
    }

    public function turn(bool $on): void
    {
        $on ? $this->settings->set('on', true) : $this->settings->forget('on');
    }

    /** @return array{node: int, port: int, to: int, sum: string, seen: int, names?: bool}|null */
    public function door(): ?array
    {
        $door = $this->settings->get('door');

        return is_array($door) ? $door : null;
    }

    /** @param array{node: int, port: int, to: int, sum: string, seen: int, names?: bool}|null $door */
    public function setDoor(?array $door): void
    {
        if ($door === null) {
            $this->settings->forget('door');

            return;
        }
        $this->settings->set('door', $door);
        $this->settings->set('port', $door['port']);
    }

    /** The port of the last door: whoever switches it on again wants the same address. */
    public function lastPort(): ?int
    {
        $port = $this->settings->get('port');

        return is_int($port) ? $port : null;
    }

    public function forgetPort(): void
    {
        $this->settings->forget('port');
    }

    /** The one of the server's owner: the game does not say which one a player reads. */
    public function language(): string
    {
        return (string) ($this->server->user?->language ?: config()->string('app.locale'));
    }

    public function zone(): string
    {
        return (string) ($this->data['zone'] ?? config()->string('app.timezone'));
    }

    public function realAddress(): bool
    {
        return (bool) ($this->data['real'] ?? false);
    }

    /** @return array{list: ?string, invites: bool, join: ?string, version: string, online: int, max: int, hover: list<string>, icon: string} null: the default text */
    public function state(Moment $moment): array
    {
        $state = (array) ($this->data['states'][$moment->value] ?? []);

        return [
            'list' => is_string($state['list'] ?? null) ? $state['list'] : null,
            // Promises that joining starts the server: only shown while that is so.
            'invites' => $moment === Moment::Off && is_string($state['list'] ?? null) && ($state['invites'] ?? false) === true,
            'join' => is_string($state['join'] ?? null) ? $state['join'] : null,
            'version' => (string) ($state['version'] ?? ''),
            'online' => (int) ($state['online'] ?? 0),
            'max' => (int) ($state['max'] ?? 0),
            'hover' => array_values(array_map(strval(...), (array) ($state['hover'] ?? []))),
            'icon' => (string) ($state['icon'] ?? 'server'),
        ];
    }

    /** @return array{on: bool, reason: string, until: ?string} */
    public function work(): array
    {
        $work = (array) ($this->data['work'] ?? []);

        return ['on' => (bool) ($work['on'] ?? false), 'reason' => (string) ($work['reason'] ?? ''), 'until' => is_string($work['until'] ?? null) ? $work['until'] : null];
    }

    public function isWork(): bool
    {
        return $this->work()['on'];
    }

    /** @return array{who: string, say: ?string, sleep: bool, minutes: int} */
    public function wake(): array
    {
        $wake = (array) ($this->data['wake'] ?? []);

        return ['who' => (string) ($wake['who'] ?? 'nobody'), 'say' => is_string($wake['say'] ?? null) ? $wake['say'] : null, 'sleep' => (bool) ($wake['sleep'] ?? false), 'minutes' => (int) ($wake['minutes'] ?? 30)];
    }

    /** @param array<string, mixed> $parts zone, real, states, work, wake: each replaces the one before */
    public function put(array $parts): void
    {
        $this->data = $parts + $this->data;
        $this->settings->set('sheet', $this->data);
        // A row of its own, so that the clock finds these servers without reading all others.
        $wake = $this->wake();
        $wake['sleep'] && $wake['who'] !== 'nobody' ? $this->settings->set('sleeps', true) : $this->settings->forget('sleeps');
    }

    /** The picture for a state, as base64. */
    public function icon(Moment $moment): ?string
    {
        $picture = match ($this->state($moment)['icon']) {
            'own' => $this->settings->get("picture_$moment->value"),
            'server' => $this->settings->get('picture_server'),
            default => null,
        };

        return is_string($picture) ? $picture : null;
    }

    public function setPicture(Moment $moment, string $picture): void
    {
        $this->settings->set("picture_$moment->value", $picture);
    }

    /** @return array<string, string> own pictures and the one of the server, by state */
    public function pictures(): array
    {
        $all = [];
        foreach (['server', ...Moment::names()] as $name) {
            $picture = $this->settings->get("picture_$name");
            if (is_string($picture)) {
                $all[$name] = $picture;
            }
        }

        return $all;
    }

    /** Looks at server-icon.png again. */
    public function lookAtIcon(): void
    {
        $picture = Picture::ofServer($this->server);
        if ($picture !== $this->settings->get('picture_server')) {
            $picture === null ? $this->settings->forget('picture_server') : $this->settings->set('picture_server', $picture);
        }
    }

    /** @return array<string, string> what {…} stands for */
    public function values(?string $player = null): array
    {
        return [
            'name' => Writing::clean($this->server->name),
            'next_start' => $this->time(Next::start($this)),
            'reason' => Writing::clean($this->work()['reason']),
            'player' => Writing::clean($player ?? ''),
        ];
    }

    private function time(?CarbonImmutable $time): string
    {
        if ($time === null) {
            return '';
        }
        $time = $time->setTimezone($this->zone())->locale(str_replace('-', '_', $this->language()));

        return $time->isSameDay(now($this->zone())) ? $time->format('H:i T') : $time->translatedFormat('j M H:i T');
    }
}
