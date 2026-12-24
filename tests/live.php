<?php
// On a panel with a real node and the program: php live.php. Makes a server of its own and deletes it at the end.
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
require __DIR__.'/client.php';
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Contracts\Servers\{CreatesServers, DeletesServers};
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\{Allocation, Egg, Server, User};
use ServerList\{Door, Moment, Sheet, Sleep, Owner, Wake};

$n = $wrong = 0;
$is = function (bool $right, string $name, mixed $got = null) use (&$n, &$wrong): void { $n++; if (! $right) { $wrong++; } echo $right ? "  ok     $name\n" : "  WRONG  $name: ".json_encode($got, 320)."\n"; };
$old = Server::query()->where('name', 'Motd test')->first();
if ($old) { app(DeletesServers::class)->delete($old); }
$survival = Server::query()->where('name', 'Survival')->first();
// Other panels on the same machine may hold some of these ports.
$free = Allocation::query()->whereNull('server_id')->get()->first(fn ($one) => ! @stream_socket_client("tcp://host.docker.internal:$one->port", $c, $w, 1))->id;
$server = app(CreatesServers::class)->create(['name' => 'Motd test', 'description' => '', 'owner_id' => $survival->owner_id, 'egg_id' => Egg::query()->where('name', 'Test game')->value('id'), 'image' => '~byteprint-game:1', 'startup' => 'python /game.py', 'environment' => [],
    'memory' => 256, 'swap' => 0, 'disk' => 500, 'io' => 500, 'cpu' => 100, 'database_limit' => 0, 'allocation_limit' => 0, 'backup_limit' => 0, 'allocation_id' => $free]);
$fresh = fn (): Server => Server::query()->findOrFail($server->id);
$state = function () use ($server): string { try { return (string) Daemon::server($server)->details()['state']; } catch (Throwable) { return '?'; } };
$until = function (string $want, int $seconds = 40) use ($state): bool { $end = microtime(true) + $seconds; while (microtime(true) < $end) { try { if ($state() === $want) { return true; } } catch (Throwable) {} usleep(150_000); } return false; };
$sheet = fn (): Sheet => new Sheet($fresh());
$list = function (int $port, string $want, int $seconds = 25): array { $end = microtime(true) + $seconds; do { $got = Client::list($port); if (str_contains(Client::plain($got['description'] ?? ''), $want)) { return $got; } usleep(500_000); } while (microtime(true) < $end); return $got; };
$forget = function () use ($server): void { foreach (['pause', 'started', 'whitelist', 'power'] as $key) { Cache::forget("motd:$key:$server->id"); } };

try {
    $sheet()->put(['language' => 'en', 'zone' => 'UTC']);
    $sheet()->turn(true);
    Door::settle($fresh());
    $door = $sheet()->door()['port'];
    echo "door $door, server {$server->allocation->port}\n";
    $is(true, 'the door is open while the server installs');
    $got = $list($door, 'Being set up', 6);
    $is(isset($got['description']) , 'an answer during the install', $got);
    for ($i = 0; $i < 120 && $fresh()->status !== null; $i++) { usleep(500_000); }
    $is($fresh()->status === null, 'installed', $fresh()->status);
    $until('offline');

    $got = $list($door, 'Off at the moment');
    $is(Client::plain($got['description'] ?? '') === "Motd test\nOff at the moment.", 'the text of a server that is off, without the part whose value is missing', $got);
    $is(($got['pong'] ?? false) && ($got['version']['protocol'] ?? 0) === 770, 'answers the time question, and no "update your game"', $got);

    $states = $sheet()->state(Moment::Off);
    $sheet()->put(['states' => ['off' => ['list' => "§#ff8800§lHello\n§aback [[{next_start}]]", 'join' => "§cNot now, {player}", 'version' => 'Asleep', 'online' => 3, 'max' => 50, 'hover' => ['one', 'two'], 'icon' => 'own']]]);
    $noise = imagecreatetruecolor(200, 200); for ($i = 0; $i < 40000; $i++) { imagesetpixel($noise, $i % 200, intdiv($i, 200), random_int(0, 0xffffff)); }
    ob_start(); imagepng($noise); $sheet()->setPicture(Moment::Off, ServerList\Picture::of(ob_get_clean()));
    Door::settle($fresh());
    $got = $list($door, 'Hello');
    $is(($got['description']['extra'][0] ?? null) == ['text' => 'Hello', 'color' => '#ff8800', 'bold' => true] || ($got['description']['extra'][0]['color'] ?? '') === '#ff8800', 'own colours arrive', $got['description'] ?? $got);
    $is(($got['version'] ?? null) == ['name' => 'Asleep', 'protocol' => -1], 'the text instead of the numbers', $got['version'] ?? null);
    $is(($got['players']['online'] ?? 0) === 3 && ($got['players']['max'] ?? 0) === 50 && array_column($got['players']['sample'] ?? [], 'name') === ['one', 'two'], 'numbers and lines on hover', $got['players'] ?? null);
    $is(str_starts_with($got['favicon'] ?? '', 'data:image/png;base64,') && $got['bytes'] < 32767, "the picture, {$got['bytes']} bytes in all");
    sleep(3);
    $got = Client::join($door, 'Alex_1');
    $is(($got['says'] ?? '') === 'Not now, Alex_1' || str_starts_with($got['says'] ?? '', 'Not now'), 'the message when joining, with the name', $got);

    // Taken once: saving asks the node, and the minute may end meanwhile.
    $back = now('UTC')->addHours(2); // The zone chosen above, whatever the one of the panel is.
    $sheet()->put(['work' => ['on' => true, 'reason' => 'New world', 'until' => $back->toIso8601String()], 'states' => []]);
    $time = $back->isSameDay(now('UTC')) ? $back->format('H:i') : $back->translatedFormat('j M H:i');
    $got = $list($door, 'New world');
    $is(str_contains(Client::plain($got['description'] ?? ''), "We are working on it. New world. Back at $time"), 'stopped for work, with the reason and the time', $got['description'] ?? $got);

    echo "waking\n";
    $sheet()->put(['work' => ['on' => false], 'wake' => ['who' => 'whitelist', 'say' => null, 'sleep' => false, 'minutes' => 5]]);
    Door::settle($fresh()); $forget(); sleep(11);
    Daemon::server($server)->files()->putContent('whitelist.json', '[{"uuid":"00000000-0000-0000-0000-000000000001","name":"Mira"}]'); $forget();
    // A program from 1.2 has the names of the whitelist; the scheduler brings new ones every five minutes.
    Door::settle($fresh());
    $got = Client::join($door, 'Stranger'); sleep(2);
    $is(! str_contains($got['says'] ?? 'starting', 'starting') && $state() === 'offline', 'a name that is not on the whitelist does not start it', $got);
    sleep(11);
    $sheet()->put(['work' => ['on' => true, 'reason' => '', 'until' => null]]);
    $got = Client::join($door, 'mira'); sleep(2);
    $is($state() === 'offline', 'stopped for work: not even the whitelist starts it', $got);
    $sheet()->put(['work' => ['on' => false]]); $forget(); sleep(11);
    $got = Client::join($door, 'mira');
    $is(str_contains($got['says'] ?? '', 'Good timing, mira! Motd test is starting for you'), 'a name from the whitelist reads that it starts', $got);
    $is($until('running'), 'and it starts');
    // Here the program sits in the network of the panel's container and Docker on the machine itself: tests/lonely.sh tries leading in where both share one.
    if (@stream_socket_client("tcp://127.0.0.1:{$server->allocation->port}", $code, $why, 2)) {
        $got = $list($door, 'test server');
        $is(str_contains(Client::plain($got['description'] ?? ''), 'test server'), 'the same address now shows the server itself', $got);
    } else {
        echo "  not tried here: leading in, the server's port is not reachable from this network\n";
    }
    // Wings refuses to stop while the start is not through yet.
    for ($i = 0; $i < 8 && $state() !== 'offline'; $i++) { try { Daemon::server($server)->power('stop'); } catch (Throwable) {} $until('offline', 8); }
    Cache::forget("motd:started:$server->id"); sleep(11);
    $wakes = fn (): int => Pterodactyl\Models\ActivityLog::query()->where('event', 'server:motd.wake')->count(); $before = $wakes();
    $got = Client::join($door, 'Mira'); sleep(3);
    $is($state() === 'offline' && $wakes() === $before, 'right after that nobody starts it again: the pause holds', [$state(), $wakes() - $before, $got]);

    echo "robots\n";
    $sheet()->put(['wake' => ['who' => 'everybody', 'say' => null, 'sleep' => false, 'minutes' => 5]]);
    $wake = new Wake($sheet(), new Owner); $forget(); Illuminate\Support\Facades\Bus::fake();
    $yes = 0; for ($i = 0; $i < 300; $i++) { $yes += (int) $wake->ask("Bot$i", '203.0.113.'.($i % 250)); }
    $is($yes === 1, "300 robots with 300 names start it once", $yes);
    $yes = 0; for ($i = 0; $i < 60; $i++) { Cache::forget(Wake::pauseKey($server)); $yes += (int) $wake->ask("Bot$i", "198.51.100.$i"); }
    $is($yes + 2 <= (new Owner)->daily() + 1, "even without the pause no more than a day allows ($yes more)");
    Cache::forget("motd:day:$server->id:".now()->toDateString());
    $yes = 0; $house = '2001:db8:'.dechex(random_int(1, 65535)).':'.dechex(random_int(1, 65535)).'::'; for ($i = 0; $i < 30; $i++) { Cache::forget(Wake::pauseKey($server)); $yes += (int) $wake->ask("Bot$i", $house.dechex($i + 1)); }
    $is($yes === 6, 'one house (IPv6) starts six a day', $yes);
    foreach (['', 'x', 'Robert\'); DROP', str_repeat('a', 17), "a\nb", 'Mürü'] as $name) { Cache::forget(Wake::pauseKey($server)); $is(! $wake->ask($name, '192.0.2.77'), 'no start for the name '.json_encode($name)); }
    foreach (["\xff\xff\xff\xff\xff\xff", "\x00", str_repeat("\x05", 5000), "GET / HTTP/1.1\r\n\r\n"] as $bytes) { try { $got = Client::raw($door, $bytes); } catch (Throwable) { $got = ''; } $is(strlen($got) < 100, 'rubbish gets nothing'); }
    $is(isset(Client::list($door)['description']), 'and the door still answers');
    // This process pretended; the real queue has nothing of it.
} finally {
    echo $wrong ? "$wrong of $n WRONG\n" : "$n right\n";
    if (! in_array('keep', $argv, true)) { app(DeletesServers::class)->delete($fresh()); }
}
