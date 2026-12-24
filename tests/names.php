<?php
// Only with a program from 1.2 on: two friends and a stranger at one door. "php live.php keep" first; makes nothing of its own, leaves the server off.
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
require __DIR__.'/client.php';
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\{ActivityLog, Server};
use ServerList\{Door, Sheet};

$n = $wrong = 0;
$is = function (bool $right, string $name, mixed $got = null) use (&$n, &$wrong): void { $n++; if (! $right) { $wrong++; } echo $right ? "ok     $name\n" : "WRONG  $name: ".json_encode($got, 320)."\n"; };
$server = Server::query()->where('name', $argv[1] ?? 'Motd test')->firstOrFail();
$fresh = fn (): Server => Server::query()->findOrFail($server->id);
$sheet = fn (): Sheet => new Sheet($fresh());
$state = function () use ($server): string { try { return (string) Daemon::server($server)->details()['state']; } catch (Throwable) { return '?'; } };
$off = function () use ($server, $state): bool { for ($i = 0; $i < 60 && $state() !== 'offline'; $i++) { try { Daemon::server($server)->power('kill'); } catch (Throwable) {} sleep(1); } return $state() === 'offline'; };
$forget = function () use ($server): void { foreach (['pause', 'started', 'whitelist', 'power'] as $key) { Cache::forget("motd:$key:$server->id"); } Cache::forget("motd:day:$server->id:".now()->toDateString()); foreach (['127.0.0.1'] as $one) { Cache::forget('motd:from:'.hash('sha256', $one).':'.now()->toDateString()); } };
$wakes = fn (): int => ActivityLog::query()->where('event', 'server:motd.wake')->count();
$says = fn (array $got): string => (string) ($got['says'] ?? json_encode($got));

if (! in_array('names', Node\Program::of($server)->doors()['options'] ?? [], true)) { exit("not tried: this program does not know names yet\n"); }
$write = fn (string ...$names) => Daemon::server($server)->files()->putContent('whitelist.json', json_encode(array_map(fn ($one) => ['uuid' => '00000000-0000-0000-0000-000000000001', 'name' => $one], $names)));
$sheet()->put(['states' => [], 'work' => ['on' => false], 'wake' => ['who' => 'whitelist', 'say' => null, 'sleep' => false, 'minutes' => 5]]);
$sheet()->isOn() || $sheet()->turn(true);
$is($off(), 'off at the start');
$write('Mira', 'Noa_2'); $forget(); Door::settle($fresh()); sleep(11);
$port = $sheet()->door()['port'];
$is(($sheet()->door()['names'] ?? null) === true, 'the door knows that this program takes names', $sheet()->door());

$before = $wakes();
$got = Client::join($port, 'Stranger'); sleep(2);
$is(str_contains($says($got), 'is off at the moment') && $wakes() === $before && $state() === 'offline', 'a stranger reads that it is off, and nothing starts', $got);
$got = [Client::join($port, 'mira'), Client::join($port, 'NOA_2')];
$is(str_contains($says($got[0]), 'Good timing, mira!'), 'a friend starts it, also in small letters', $got[0]);
// Both come from one address, and the program asks the panel only once in ten seconds for one: the second reads the stored answer.
$is(isset($got[1]['says']) && ! str_contains(strtolower($says($got[1])), 'mira'), 'a second friend at the same moment does not read what was meant for the first', $got[1]);
for ($i = 0; $i < 20 && $wakes() === $before; $i++) { usleep(500_000); }
$is($wakes() === $before + 1, 'started once', $wakes() - $before);
// A moment after the start was sent Wings still says offline.
$begun = function () use ($state): void { for ($i = 0; $i < 60 && $state() === 'offline'; $i++) { usleep(500_000); } };
$begun();
$is($off(), 'off again');

$write('Noa_2'); $forget(); Door::settle($fresh()); sleep(11); $before = $wakes();
$got = Client::join($port, 'Mira'); sleep(2);
$is(! str_contains($says($got), 'Good timing') && $wakes() === $before, 'who was taken off the whitelist starts nothing any more', $got);
$write(); $forget(); Door::settle($fresh()); sleep(11);
$got = Client::join($port, 'Noa_2'); sleep(2);
$is(! str_contains($says($got), 'Good timing') && $wakes() === $before, 'an empty whitelist: nobody', $got);
// Added later, by the Players page or in the game: nobody saves the Server list page, only the look of every minute passes.
$write(); $forget(); Door::settle($fresh()); sleep(11);
$write('Kim_3'); $forget(); Door::watch(); sleep(11); $before = $wakes();
$got = Client::join($port, 'Kim_3'); sleep(2);
$is(str_contains($says($got), 'Good timing, Kim_3!'), 'a friend added to the whitelist since starts it within a minute', $got);
for ($i = 0; $i < 20 && $wakes() === $before; $i++) { usleep(500_000); }
$begun();
$is($off(), 'off once more');
$write(); $forget(); Door::watch(); sleep(11); $before = $wakes();
$got = Client::join($port, 'Kim_3'); sleep(2);
$is(! str_contains($says($got), 'Good timing') && $wakes() === $before, 'and one taken off it since starts nothing', $got);
$sheet()->put(['wake' => ['who' => 'everybody', 'say' => null, 'sleep' => false, 'minutes' => 5]]); $forget(); Door::settle($fresh()); sleep(11);
$got = Client::join($port, 'Anybody');
$is(str_contains($says($got), 'Good timing, Anybody!'), 'everybody: no list holds anybody back', $got);
for ($i = 0; $i < 20 && $wakes() === $before; $i++) { usleep(500_000); }
$begun();
$is($off(), 'off at the end');
echo $wrong ? "$wrong of $n WRONG\n" : "$n right\n";
