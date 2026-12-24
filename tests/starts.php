<?php
// Many starts, stops and kills in a row, a reinstall, and people knocking all the time: does a start ever fail because a port is taken?
// php starts.php <port of a door> <rounds>   The server is "Motd test" of live.php keep. Speaks to Wings only. DOOR_HOST: where the door is.
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
require __DIR__.'/client.php';
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

$server = Server::query()->where('name', 'Motd test')->firstOrFail();
if ($argv[1] === 'about') { exit("$server->uuid {$server->allocation->port}"); }
$state = fn (): string => (string) Daemon::server($server)->details()['state'];
$until = function (string $want, int $seconds = 40) use ($state): bool { $end = microtime(true) + $seconds; while (microtime(true) < $end) { try { if ($state() === $want) { return true; } } catch (Throwable) {} usleep(60_000); } return false; };
if ($argv[1] === 'off') { $until('offline', 1) || Daemon::server($server)->power('kill'); exit($until('offline') ? 0 : 1); }
if ($argv[1] === 'once') {
    Daemon::server($server)->power('kill'); $until('offline'); Daemon::server($server)->power('start');
    echo $until('running', 15) ? "it started: this test would notice nothing\n" : "it does not start, as it should be\n";
    exit;
}
[$door, $rounds] = [(int) $argv[1], (int) $argv[2]];
@unlink('/tmp/motd-stop');
// Somebody who asks the whole time, in a process of his own.
$knock = proc_open(['php', '-r', 'require $argv[1]; $n = [0, 0, 0]; $end = time() + 5400; while (time() < $end && ! file_exists("/tmp/motd-stop")) { $a = Client::list('.$door.'); $n[isset($a["problem"]) ? 2 : (str_contains(json_encode($a["description"]), "test server") ? 1 : 0)]++; if (isset($a["problem"])) { $why[$a["problem"]] = ($why[$a["problem"]] ?? 0) + 1; } usleep(20000); } echo json_encode(["by the door" => $n[0], "by the server" => $n[1], "no answer" => $n[2], "why" => $why ?? []]);', __DIR__.'/client.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
[$failed, $again] = [0, 0];
// Wings does one power action at a time and drops what comes meanwhile, so ask again. What a taken port does to a start is read from its log by lonely.sh.
$do = function (string $what, string $want) use ($server, $until, &$again): bool {
    for ($try = 0; $try < 12; $try++) {
        $again += (int) ($try > 0);
        try { Daemon::server($server)->power($what); } catch (Throwable) { sleep(1); continue; }
        if ($until($want, 15)) { return true; }
    }
    return false;
};
$do('kill', 'offline');
for ($round = 1; $round <= $rounds; $round++) {
    if (! $do('start', 'running')) { $failed++; echo "round $round: did not start\n"; continue; }
    $in = false;
    for ($i = 0; $i < 10 && ! $in; $i++) { $got = Client::list($door); $in = str_contains(json_encode($got), 'test server'); if (! $in) { usleep(400_000); } }
    if (! $in) { $failed++; echo "round $round: the door does not lead in ".json_encode($got)."\n"; }
    if (! $do($round % 3 === 0 ? 'kill' : 'stop', 'offline')) { $failed++; echo "round $round: did not end\n"; }
}
echo "$rounds starts, $failed failed, $again times asked again because Wings was busy\n";
if (in_array('reinstall', $argv, true)) {
    Daemon::server($server)->reinstall();
    sleep(4);
    for ($i = 0; $i < 60; $i++) { try { Daemon::server($server)->power('start'); if ($until('running', 6)) { break; } } catch (Throwable) { sleep(1); } }
    echo 'after a reinstall: ', $state(), "\n";
    $do('kill', 'offline');
}
touch('/tmp/motd-stop');
echo 'meanwhile: ', stream_get_contents($pipes[1]), stream_get_contents($pipes[2]), "\n";
