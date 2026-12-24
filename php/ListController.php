<?php

declare(strict_types=1);

namespace ServerList;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Node\Program;
use Node\Trouble;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Throwable;

final class ListController
{
    private const array LANGUAGES = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'];

    public function page(Request $request, Server $server): JsonResponse
    {
        $this->need($request, $server, 'view');
        $sheet = new Sheet($server);
        // Asking for the icon takes two questions to the node, so not at every reload.
        if (Cache::add("motd:icon:$server->id", 1, 60)) {
            $sheet->lookAtIcon();
        }

        return $this->answer($request, $server);
    }

    public function now(Request $request, Server $server): JsonResponse
    {
        $this->need($request, $server, 'view');

        $now = self::moment($server);

        return new JsonResponse(['now' => $now, 'closed' => self::closed(new Sheet($server), new Owner, $now), 'mute' => $now === 'running' && Mute::is($server)]);
    }

    public function turn(Request $request, Server $server): JsonResponse
    {
        $this->need($request, $server, 'change');
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $sheet = new Sheet($server);
        // On already, but without an address: then this is another try.
        $again = $on && $sheet->isOn() && $sheet->door() === null;
        if ($on === $sheet->isOn() && ! $again) {
            return $this->answer($request, $server);
        }
        if ($on && ! (new Owner)->wants($server)) {
            throw new Refused('not_here', status: 409);
        }
        if ($on && $server->allocation === null) {
            throw new Refused('no_address', status: 409);
        }
        $sheet->turn($on);
        try {
            Door::settle($server);
        } catch (Throwable $problem) {
            // Not half on: what the page says has to be true on the node, too.
            $again || (new Sheet($server))->turn(! $on);

            throw self::reason($problem, $server);
        }
        $again || self::log($server, $on ? 'on' : 'off');

        return $this->answer($request, $server);
    }

    public function texts(Request $request, Server $server): JsonResponse
    {
        $this->need($request, $server, 'change');
        $names = Moment::names();
        $in = $request->validate([
            'zone' => ['required', 'string', 'timezone:all'],
            'real' => ['required', 'boolean'],
            'states' => ['required', 'array:'.implode(',', $names), 'required_array_keys:'.implode(',', $names)],
            'states.*' => ['required', 'array:list,invites,join,version,online,max,hover,icon'],
            'states.*.list' => ['present', 'nullable', 'string', 'max:300'],
            'states.*.invites' => ['sometimes', 'boolean'],
            'states.*.join' => ['present', 'nullable', 'string', 'max:600'],
            'states.*.version' => ['present', 'nullable', 'string', 'max:60'],
            'states.*.online' => ['required', 'integer', 'between:0,999999'],
            'states.*.max' => ['required', 'integer', 'between:0,999999'],
            'states.*.hover' => ['present', 'array', 'list', 'max:'.Sheet::HOVER_LINES],
            'states.*.hover.*' => ['present', 'nullable', 'string', 'max:100'],
            'states.*.icon' => ['required', Rule::in(['server', 'own', 'none'])],
        ]);
        $sheet = new Sheet($server);
        $may = (new Owner)->may($request->user());
        if ((bool) $in['real'] !== $sheet->realAddress() && ! in_array('real', $may, true)) {
            throw new Refused('locked', status: 403);
        }
        $pictures = $sheet->pictures();
        $ownIcons = (new Owner)->ownIcons($server);
        $states = [];
        foreach (Moment::cases() as $moment) {
            $old = $sheet->state($moment);
            $new = $in['states'][$moment->value];
            $new = [
                'list' => self::text($new['list'], 2, 'list_lines'), 'join' => self::text($new['join'], Sheet::JOIN_LINES, 'join_lines'),
                'version' => trim((string) self::text($new['version'], 1, 'list_lines')), 'online' => (int) $new['online'], 'max' => (int) $new['max'],
                'hover' => self::hover($new['hover']), 'icon' => $new['icon'],
            ];
            if ($new['icon'] === 'own' && $old['icon'] !== 'own' && ! $ownIcons) {
                throw new Refused('plan_icon', status: 403);
            }
            $new['invites'] = $moment === Moment::Off && $new['list'] !== null && (bool) ($in['states'][$moment->value]['invites'] ?? $old['invites']);
            foreach (['list' => 'texts', 'invites' => 'texts', 'join' => 'texts', 'version' => 'version', 'online' => 'numbers', 'max' => 'numbers', 'hover' => 'hover', 'icon' => 'icon'] as $key => $part) {
                if ($new[$key] !== $old[$key] && ! in_array($part, $may, true)) {
                    throw new Refused('locked', status: 403);
                }
            }
            foreach (['list', 'join'] as $key) {
                if ($new[$key] !== null && ! Writing::fits(['text' => '', 'extra' => Writing::pieces($new[$key])])) {
                    throw new Refused('colours');
                }
            }
            if ($new['icon'] === 'own' && ! isset($pictures[$moment->value])) {
                throw new Refused('no_picture');
            }
            $states[$moment->value] = $new;
        }
        // What was silent with one setting may answer with the other.
        if ((bool) $in['real'] !== $sheet->realAddress()) {
            Mute::forget($server);
        }
        $sheet->put(['zone' => $in['zone'], 'real' => (bool) $in['real'], 'states' => $states]);
        self::log($server, 'texts');

        return $this->saved($request, $server);
    }

    /** A picture for one state or for all of them. Any size; it is made to fit. */
    public function picture(Request $request, Server $server): JsonResponse
    {
        $this->need($request, $server, 'change');
        $this->part($request, 'icon');
        throw_unless((new Owner)->ownIcons($server), new Refused('plan_icon', status: 403));
        $in = $request->validate(['for' => ['required', Rule::in(['all', ...Moment::names()])], 'picture' => ['required', 'file']]);
        /** @var UploadedFile $file */
        $file = $in['picture'];
        throw_if($file->getSize() > 4 * 1024 * 1024, new Refused('file_size'));
        $picture = Picture::of((string) file_get_contents($file->getRealPath()));
        $sheet = new Sheet($server);
        $states = [];
        foreach (Moment::cases() as $moment) {
            $state = $sheet->state($moment);
            if ($in['for'] === 'all' || $in['for'] === $moment->value) {
                $sheet->setPicture($moment, $picture);
                $state['icon'] = 'own';
            }
            $states[$moment->value] = $state;
        }
        $sheet->put(['states' => $states]);
        self::log($server, 'icon');

        return $this->saved($request, $server);
    }

    public function work(Request $request, Server $server): JsonResponse
    {
        $this->need($request, $server, 'change');
        $this->part($request, 'work');
        $in = $request->validate(['on' => ['required', 'boolean'], 'reason' => ['present', 'nullable', 'string', 'max:80'], 'until' => ['present', 'nullable', 'date', 'after:now', 'before:+1 year']]);
        $before = (new Sheet($server))->work();
        $work = ['on' => (bool) $in['on'], 'reason' => Writing::clean((string) preg_replace('/\s+/u', ' ', Writing::plain((string) $in['reason']))), 'until' => $in['until'] === null ? null : CarbonImmutable::parse($in['until'])->utc()->toIso8601String()];
        (new Sheet($server))->put(['work' => $work]);
        if ($work['on'] !== $before['on']) {
            self::log($server, $work['on'] ? 'work_on' : 'work_off', ['reason' => $work['reason']]);
        }

        return $this->saved($request, $server);
    }

    public function wake(Request $request, Server $server): JsonResponse
    {
        $this->need($request, $server, 'wake');
        // Who lets others start the server has to be allowed to start it.
        abort_unless($request->user()->can('control.start', $server), 403);
        $in = $request->validate(['who' => ['required', Rule::in(['nobody', 'whitelist', 'everybody'])], 'say' => ['present', 'nullable', 'string', 'max:600'], 'sleep' => ['required', 'boolean'], 'minutes' => ['required', 'integer', 'between:5,1440']]);
        $owner = new Owner;
        $before = (new Sheet($server))->wake();
        $wake = ['who' => $in['who'], 'say' => self::text($in['say'], Sheet::JOIN_LINES, 'join_lines'), 'sleep' => (bool) $in['sleep'], 'minutes' => (int) $in['minutes']];
        if ([$wake['who'], $wake['say']] !== [$before['who'], $before['say']]) {
            $this->part($request, 'wake');
        }
        if ([$wake['sleep'], $wake['minutes']] !== [$before['sleep'], $before['minutes']]) {
            $this->part($request, 'sleep');
            abort_unless($request->user()->can('control.stop', $server), 403);
        }
        if ($wake['who'] === 'everybody' && $before['who'] !== 'everybody' && ! $owner->everybody()) {
            throw new Refused('everybody', status: 403);
        }
        if (($wake['who'] !== 'nobody' || $wake['sleep']) && ! $owner->joins($server)) {
            throw new Refused('plan_wake', status: 403);
        }
        if ($wake['sleep'] && ! $before['sleep'] && $wake['who'] === 'nobody') {
            throw new Refused('sleep_alone');
        }
        if ($wake['sleep'] && $wake['minutes'] < $owner->shortest() && $wake['minutes'] !== $before['minutes']) {
            throw new Refused('minutes', ['minutes' => $owner->shortest()]);
        }
        $wake['sleep'] = $wake['sleep'] && $wake['who'] !== 'nobody';
        (new Sheet($server))->put(['wake' => $wake]);
        self::log($server, 'waking', ['who' => $wake['who']]);

        return $this->saved($request, $server);
    }

    /** The node only leads to ports its owner opened for this; its own sentence speaks of names. */
    private static function reason(Throwable $problem, Server $server): Throwable
    {
        return $problem instanceof Trouble && $problem->reason === 'port_closed' ? new Refused('port_closed', ['port' => (string) $server->allocation?->port], 409) : $problem;
    }

    private static function sentence(Throwable $trouble, Server $server): string
    {
        $trouble = self::reason($trouble, $server);

        return match (true) {
            $trouble instanceof Refused => $trouble->sentence(),
            $trouble instanceof Trouble => $trouble->getMessage(),
            default => (string) trans('ext-motd::ui.trouble.other'),
        };
    }

    /** Switched on, but there is no address: why, as far as the last try told. */
    private static function missing(Server $server): string
    {
        $word = Door::lastTrouble($server);
        $why = match (true) {
            $word === null, $word === 'failed' => '',
            in_array($word, ['no_ports', 'no_port'], true) => (new Refused($word, Ports::names($server->node, Ports::look($server)['range'] ?? null)))->sentence(),
            in_array($word, ['no_address', 'not_here'], true) => (new Refused($word))->sentence(),
            default => self::sentence(new Trouble($word), $server),
        };

        return trim((string) trans('ext-motd::ui.stops.no_door').' '.$why);
    }

    private function saved(Request $request, Server $server): JsonResponse
    {
        try {
            Door::settle($server);
        } catch (Throwable $trouble) {
            Door::trouble($server, $trouble);

            // It is kept, and the clock tries again. Whoever saved it should know that it is not out there yet.
            return $this->answer($request, $server, (string) trans('ext-motd::ui.stops.saved_only', ['why' => self::sentence($trouble, $server)]));
        }

        return $this->answer($request, $server);
    }

    private function answer(Request $request, Server $server, ?string $problem = null): JsonResponse
    {
        $sheet = new Sheet($server);
        $owner = new Owner;
        $user = $request->user();
        $wants = $owner->wants($server);
        $why = $wants ? Program::of($server)->whyNot('motd') : null;
        $door = $sheet->door();
        // No port to be had: that is said before anybody writes texts. Asked for anew, as the other answer is up to a minute old.
        $ports = Ports::none($why) || $why === null && $wants && ($door === null || ! $sheet->isOn()) ? Ports::look($server) : null;
        $lacks = $ports['lacks'] ?? null;
        if (Ports::none($why) && isset($ports['range'])) {
            $why = null;
        }
        // An address from before is taken up again, also when no other port is left.
        if ($lacks === 'no_port' && ! $sheet->isOn() && $sheet->lastPort() !== null) {
            $lacks = null;
        }
        $setup = null;
        if ($lacks !== null) {
            $problem ??= (new Refused($lacks, Ports::names($server->node, $ports['range'])))->sentence();
            $setup = $user->root_admin ? Ports::steps($lacks, $server->node, $ports['range']) : null;
        }
        if ($problem === null && $why === null && $wants && $sheet->isOn() && $door === null) {
            $problem = self::missing($server);
        }
        $states = $texts = [];
        foreach (Moment::cases() as $moment) {
            $states[$moment->value] = $sheet->state($moment);
            $texts[$moment->value] = [
                'usual' => ['list' => $owner->text($moment->value, 'list', $sheet->language()), 'join' => $owner->text($moment->value, 'join', $sheet->language())],
                'ready' => self::readyTexts($moment->value, $sheet->language()),
            ];
        }
        $lines = [];
        foreach (Owner::PLACES as $place) {
            $lines[$place] = $owner->line($place);
        }

        $now = self::moment($server);

        return new JsonResponse([
            'wants' => $wants,
            'problem' => $why === null || $problem !== null ? $problem : (new Trouble($why))->getMessage(),
            'setup' => $setup,
            'on' => $sheet->isOn(),
            'address' => $door === null || ! $sheet->isOn() ? null : ['host' => Door::host($server), 'node' => $server->node->fqdn, 'port' => $door['port']],
            'direct' => $server->allocation === null ? null : ['host' => Door::host($server), 'port' => $server->allocation->port],
            'now' => $now,
            'closed' => self::closed($sheet, $owner, $now),
            'mute' => $now === 'running' && Mute::is($server),
            'language' => $sheet->language(),
            'zone' => $sheet->zone(),
            'real' => $sheet->realAddress(),
            'states' => $states,
            'texts' => $texts,
            'pictures' => (object) $sheet->pictures(),
            'values' => $sheet->values(),
            'lines' => $lines,
            'work' => $sheet->work(),
            'wake' => $sheet->wake() + ['usual' => $owner->waking($sheet->language())],
            'limits' => ['pause' => $owner->pause(), 'daily' => $owner->daily(), 'shortest' => $owner->shortest(), 'everybody' => $owner->everybody(), 'address' => Wake::PER_ADDRESS],
            'silent' => Sleep::isSilent($server),
            'may' => $owner->may($user),
            'plan' => ['wake' => $owner->joins($server), 'icon' => $owner->ownIcons($server)],
            'can' => ['change' => $user->can('ext.motd.change', $server), 'wake' => $user->can('ext.motd.wake', $server) && $user->can('control.start', $server), 'stop' => $user->can('control.stop', $server)],
            // The normal text of a running server has its place in Config, rules in Automation.
            'others' => ['config' => Owner::has('config') && $user->can('ext.config.view', $server) ? self::called('config', ['menu.main', 'title']) : null, 'automation' => Owner::automates($server) ? self::called('automation', ['menu', 'title']) : null],
        ]);
    }

    /** The texts to take, in a language somebody chose. */
    public function ready(Request $request, Server $server): JsonResponse
    {
        $this->need($request, $server, 'view');
        $language = $request->validate(['language' => ['required', Rule::in(self::LANGUAGES)]])['language'];
        $ready = [];
        foreach (Moment::names() as $moment) {
            $ready[$moment] = self::readyTexts($moment, $language);
        }

        return new JsonResponse(['ready' => $ready]);
    }

    /** @return list<array{list: string, join: string, invites: bool}> */
    private static function readyTexts(string $moment, string $language): array
    {
        $all = [];
        foreach ((array) trans("ext-motd::texts.$moment", [], $language) as $name => $text) {
            $all[] = $text + ['invites' => $moment === Moment::Off->value && $name === 'second'];
        }

        return $all;
    }

    /** The name of another extension as the menu shows it to this person, from its own words. @param list<string> $keys */
    private static function called(string $id, array $keys): string
    {
        foreach ($keys as $key) {
            $name = trans("ext-$id::ui.$key");
            if (is_string($name) && $name !== '' && $name !== "ext-$id::ui.$key") {
                return $name;
            }
        }

        return ucfirst($id);
    }

    /** Why joining does not start the server now. A silent node is not asked a second time. */
    private static function closed(Sheet $sheet, Owner $owner, string $now): ?string
    {
        return $now === 'unknown' && $sheet->wake()['who'] !== 'nobody' ? 'silent' : (new Wake($sheet, $owner))->closed();
    }

    private static function moment(Server $server): string
    {
        $power = Moment::power($server);

        return $power === 'running' && $server->status === null ? 'running' : ($power === null && $server->status === null ? 'unknown' : Moment::of($server, new Sheet($server), $power)->value);
    }

    private static function language(Request $request): string
    {
        return (string) ($request->user()->language ?: config()->string('app.locale'));
    }

    /** Empty means: the default text. */
    private static function text(?string $text, int $lines, string $word): ?string
    {
        $text = rtrim((string) preg_replace('/[\x00-\x09\x0b-\x1f\x7f]/u', '', str_replace(["\r\n", "\r"], "\n", (string) $text)));
        if (substr_count($text, "\n") >= $lines) {
            throw new Refused($word, ['lines' => $lines]);
        }

        return trim(Writing::plain($text)) === '' ? null : $text;
    }

    /** @param list<?string> $lines @return list<string> empty lines between others stay, those at the end go */
    private static function hover(array $lines): array
    {
        $lines = array_map(static fn (?string $line): string => trim((string) preg_replace('/[\x00-\x1f\x7f]/u', ' ', (string) $line)), $lines);
        while ($lines !== [] && end($lines) === '') {
            array_pop($lines);
        }

        return $lines;
    }

    private function part(Request $request, string $part): void
    {
        if (! in_array($part, (new Owner)->may($request->user()), true)) {
            throw new Refused('locked', status: 403);
        }
    }

    private function need(Request $request, Server $server, string $right): void
    {
        // The panel answers questions of its pages in English; what is refused here should be readable.
        app()->setLocale(self::language($request));
        abort_unless($request->user()->can("ext.motd.$right", $server), 403);
    }

    /** @param array<string, string> $about */
    private static function log(Server $server, string $what, array $about = []): void
    {
        Activity::event("server:motd.$what")->subject($server)->property($about)->log();
    }
}
