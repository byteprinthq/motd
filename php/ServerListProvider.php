<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Node\Program;
use Pterodactyl\Events\Extensions\ExtensionDisabling;
use Pterodactyl\Events\Extensions\ExtensionRemoving;
use Pterodactyl\Events\Server\Deleting;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

final class ServerListProvider extends ExtensionProvider
{
    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if (method_exists($loader, 'addPath')) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $say = fn (string $key): string => (string) trans("ext-motd::settings.$key");
        $this->registerPermissions($say('rights'), ['view' => $say('right_view'), 'change' => $say('right_change'), 'wake' => $say('right_wake')]);
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), $this->form($say)));
        $this->registerFields(Egg::class, EggFields::class);
        $this->registerFields(Node::class, NodeFields::class);
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        $this->registerCommands([CloseCommand::class]);
        $this->registerSchedule(function (Schedule $schedule): void {
            // All three ask nodes: the schedule only puts them into the queue, and only when a server uses them.
            $schedule->call(function (): void {
                Round::dispatch('doors');
            })->everyFiveMinutes()->name('motd:doors')->withoutOverlapping(5)->when(fn (): bool => Door::waits('on', 'door'));
            $schedule->call(function (): void {
                Round::dispatch('watch');
            })->everyMinute()->name('motd:watch')->withoutOverlapping(5)->when(fn (): bool => Door::waits('door'));
            $schedule->call(function (): void {
                Round::dispatch('sleep');
            })->everyMinute()->name('motd:sleep')->withoutOverlapping(5)->when(fn (): bool => Door::waits('sleeps'));
        });
        Program::answerDoorsWith(Answer::class);
        // Switched off or removed: no door stays behind.
        Event::listen([ExtensionDisabling::class, ExtensionRemoving::class], function (ExtensionDisabling|ExtensionRemoving $event): void {
            if ($event->manifest->id === 'motd') {
                rescue(Door::closeAll(...));
            }
        });
        Server::saved(SettleDoors::after(...));
        // A deleted server leaves its port to somebody else, so its door must not lead there.
        Event::listen(Deleting::class, function (Deleting $event): void {
            $server = $event->server;
            $door = rescue(fn (): ?array => (new Sheet($server))->door());
            if ($door !== null) {
                DB::afterCommit(fn () => Door::close($server, $door));
            }
        });
    }

    /** @param \Closure(string): string $say @return list<Setting> */
    private function form(\Closure $say): array
    {
        $choices = fn (string $kind, array $all): array => array_map(fn (string $one): array => ['value' => $one, 'label' => $say("{$kind}_$one")], $all);
        $people = $say('tab_people');
        $waking = $say('tab_waking');
        $texts = $say('tab_texts');
        $form = [
            Setting::make('may', 'may', Owner::USUAL)->multiselect($choices('may', Owner::PARTS))->label($say('may'))->help($say('may_help'))->tab($people),
            Setting::make('line', 'line', '', ['nullable', 'string', 'max:100'])->label($say('line'))->help($say('line_help'))->tab($people),
            Setting::make('line_at', 'line_at', ['list'])->multiselect($choices('at', Owner::PLACES))->label($say('line_at'))->help($say('line_at_help'))->tab($people),
            Setting::make('everybody', 'everybody', true, ['boolean'])->field('toggle')->label($say('everybody'))->help($say('everybody_help'))->tab($waking),
            Setting::make('pause', 'pause', 10, ['integer', 'between:1,1440'])->field('number')->label($say('pause'))->help($say('pause_help'))->tab($waking),
            Setting::make('daily', 'daily', 12, ['integer', 'between:1,200'])->field('number')->label($say('daily'))->help($say('daily_help'))->tab($waking),
            Setting::make('shortest', 'shortest', 10, ['integer', 'between:5,1440'])->field('number')->label($say('shortest'))->help($say('shortest_help'))->tab($waking),
        ];
        foreach (Moment::names() as $moment) {
            $form[] = Setting::make("list_$moment", "list_$moment", '', ['nullable', 'string'])->textarea(300)->label($say("list_$moment"))->help($say('list_help'))->tab($texts);
            $form[] = Setting::make("join_$moment", "join_$moment", '', ['nullable', 'string'])->textarea(600)->label($say("join_$moment"))->help($say('join_help'))->tab($texts);
        }
        $form[] = Setting::make('waking', 'waking', '', ['nullable', 'string'])->textarea(600)->label($say('waking'))->help($say('join_help'))->tab($texts);

        return $form;
    }
}
