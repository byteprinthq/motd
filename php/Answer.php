<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Support\Facades\Cache;
use Node\AnswersDoors;
use Pterodactyl\Models\Server;

/** What a door says while its server does not answer. */
final class Answer implements AnswersDoors
{
    /** The node asks here. A name is not proven: anybody can write any name. @return array<string, mixed>|null */
    public function answerDoor(Server $server, int $port, string $kind, ?string $name, ?string $address): ?array
    {
        $sheet = new Sheet($server);
        $owner = new Owner;
        if (! $sheet->isOn() || ($sheet->door()['port'] ?? null) !== $port || ! $owner->wants($server)) {
            return null;
        }
        // Just woken: a server can start faster than the panel forgets what the node said last, so the node is asked anew.
        $power = Moment::power($server, $kind === 'join' || Cache::has(Wake::startedKey($server)));
        $moment = Moment::of($server, $sheet, $power);
        if (in_array($power, ['starting', 'running'], true)) {
            // It began. If it ends soon, it is off and not "starting".
            Cache::forget(Wake::startedKey($server));
        }
        if ($moment === Moment::Off && Cache::has(Wake::startedKey($server))) {
            // Woken just now; the node has not begun yet.
            $moment = Moment::Starting;
        }
        // While it still stops, or while the node is silent, a start would fail and the message would be a lie.
        if ($kind === 'join' && $moment === Moment::Off && $power === 'offline' && $name !== null && ! Busy::with($server) && (new Wake($sheet, $owner))->ask($name, (string) $address)) {
            return self::of($sheet, $owner, Moment::Starting, $name, waking: true);
        }

        $open = $moment === Moment::Off && $power === 'offline' && $sheet->state($moment)['invites'] && (new Wake($sheet, $owner))->closed() === null;

        // It runs and still gives no answer: after some minutes "Starting" would be a promise nobody keeps.
        if ($power === 'running' && $moment === Moment::Starting && Mute::heard($server)) {
            return self::mute($sheet, $owner, $name);
        }

        return self::of($sheet, $owner, $moment, $name, open: $open);
    }

    /** @return array{about: array<string, mixed>, refusal: array<string, mixed>, icon?: string} */
    private static function mute(Sheet $sheet, Owner $owner, ?string $player): array
    {
        $answer = self::of($sheet, $owner, Moment::Starting, $player);
        $text = fn (string $kind): array => Writing::component(Writing::fill((string) trans("ext-motd::texts.mute.$kind", [], $sheet->language()), $sheet->values($player)));
        $answer['about'] = ['description' => $text('list'), 'version' => null, 'players' => ['online' => 0, 'max' => 0, 'sample' => []]];
        $answer['refusal'] = $text('join');

        return $answer;
    }

    /**
     * Without $open the list never invites to start the server: the node keeps this answer for when the panel is away, and then nobody can.
     *
     * @return array{about: array<string, mixed>, refusal: array<string, mixed>, icon?: string}
     */
    public static function of(Sheet $sheet, Owner $owner, Moment $moment, ?string $player = null, bool $waking = false, bool $open = false): array
    {
        $state = $sheet->state($moment);
        $values = $sheet->values($player);
        $language = $sheet->language();
        $list = Writing::lines(($state['invites'] && ! $open ? null : $state['list']) ?? $owner->text($moment->value, 'list', $language), 2);
        $join = $waking ? $sheet->wake()['say'] ?? $owner->waking($language) : $state['join'] ?? $owner->text($moment->value, 'join', $language);
        $hover = array_map(fn (string $line): string => self::cut(Writing::fill($line, $values)), $state['hover']);

        $list = Writing::fill($list, $values);
        $join = Writing::fill(Writing::lines($join, Sheet::JOIN_LINES), $values);
        if (($line = $owner->line('list')) !== '') {
            $list = explode("\n", $list)[0]."\n§r$line";
        }
        if (($line = $owner->line('join')) !== '') {
            $join .= "\n\n§r$line";
        }
        if (($line = $owner->line('hover')) !== '') {
            $hover[] = self::cut($line);
        }
        $version = trim(Writing::plain(Writing::fill($state['version'], $values)));
        $answer = [
            'about' => [
                'description' => Writing::component($list),
                'version' => $version === '' ? null : ['name' => mb_substr($version, 0, 100)],
                'players' => ['online' => $state['online'], 'max' => $state['max'], 'sample' => $hover],
            ],
            'refusal' => Writing::component($join),
        ];
        $icon = $sheet->icon($moment);

        return $icon === null ? $answer : $answer + ['icon' => $icon];
    }

    private static function cut(string $line): string
    {
        return mb_substr($line, 0, 100);
    }
}
