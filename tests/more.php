<?php
// Suspended, a node that is switched off, stopping when nobody is on, a changed setting, and what is left after a server is deleted.
// After "php live.php keep", with relay.php for the port of "Motd test". Takes about 12 minutes, because the scheduler of the panel does the stopping; "quick" leaves that out.
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
require __DIR__.'/client.php';
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Contracts\Servers\{DeletesServers, TogglesServerSuspension};
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\{ActivityLog, Server};
use ServerList\{Door, Ping, Sheet};

$n = $wrong = 0;
$is = function (bool $right, string $name, mixed $got = null) use (&$n, &$wrong): void { $n++; if (! $right) { $wrong++; } echo date('H:i:s '), $right ? "ok     $name\n" : "WRONG  $name: ".json_encode($got, 320)."\n"; };
$server = Server::query()->where('name', 'Motd test')->firstOrFail();
$fresh = fn (): Server => Server::query()->findOrFail($server->id);
$sheet = fn (): Sheet => new Sheet($fresh());
$state = function () use ($server): string { try { return (string) Daemon::server($server)->details()['state']; } catch (Throwable) { return '?'; } };
$until = function (Closure $what, int $seconds = 60): bool { $end = microtime(true) + $seconds; while (microtime(true) < $end) { if ($what()) { return true; } usleep(300_000); } return false; };
$do = function (string $what, string $want) use ($server, $state, $until): bool { for ($i = 0; $i < 8; $i++) { try { Daemon::server($server)->power($what); } catch (Throwable) {} if ($until(fn () => $state() === $want, 15)) { return true; } } return false; };
$says = fn (int $port): string => Client::plain(Client::list($port)['description'] ?? '');
$doors = fn (): array => array_column(Node\Program::of($server)->doors()['doors'], 'port');

$sheet()->put(['states' => [], 'language' => 'en', 'work' => ['on' => false], 'wake' => ['who' => 'whitelist', 'say' => null, 'sleep' => false, 'minutes' => 5]]);
if (! $sheet()->isOn()) { $sheet()->turn(true); }
Door::settle($fresh());
$port = $sheet()->door()['port'];
$do('kill', 'offline');

// Somebody woke it, but it does not begin: it counts as starting for a while. As soon as the node says that it began, that is over.
$key = ServerList\Wake::startedKey($server);
Cache::put($key, 1, 45); $is($until(fn () => str_contains($says($port), 'Starting'), 15), 'woken just now: starting', $says($port));
$do('start', 'running'); (new ServerList\Answer)->answerDoor($fresh(), $port, 'list', null, null); $do('kill', 'offline');
$is(! Cache::has($key) && $until(fn () => str_contains($says($port), 'Off at the moment'), 15), 'stopped again right away: off, not starting', $says($port));

app(TogglesServerSuspension::class)->toggle($fresh(), TogglesServerSuspension::ACTION_SUSPEND);
$is($until(fn () => str_contains($says($port), 'suspend') || str_contains($says($port), 'Not available'), 30), 'suspended: an own text', $says($port));
app(TogglesServerSuspension::class)->toggle($fresh(), TogglesServerSuspension::ACTION_UNSUSPEND);
$is($until(fn () => str_contains($says($port), 'Off at the moment'), 30), 'and back', [$says($port), 'Wings says' => $state()]);

$node = (new Pterodactyl\Services\Extensions\ExtensionSettings('motd'))->fields($server->node);
$others = Door::servers('door')->reject(fn ($one) => $one->id === $server->id)->count();
$node->set('off', true); Door::settle($fresh()); $is(! in_array($port, $doors(), true), 'switched off for the node: the port is closed', $doors());
$node->forget('off'); Door::settle($fresh()); $is(($sheet()->door()['port'] ?? 0) === $port, 'and back at the same address', $sheet()->door());

$do('start', 'running');
$is($until(fn () => str_contains($says($port), 'test server'), 20), 'while it runs, the door leads to the server itself', $says($port));
$is(($count = Ping::count($fresh())) > 0, "the panel counts the players ($count)");
// With Automation installed Server List leaves the stopping to a rule there, on purpose (Sleep::look).
$automation = ServerList\Owner::has('automation');
if ($automation) {
    $sheet()->put(['wake' => ['who' => 'whitelist', 'say' => null, 'sleep' => true, 'minutes' => 5]]);
    foreach (['Alma', 'Benno', 'Cleo', 'Dario', 'Efe'] as $name) { Daemon::server($server)->commands("leave $name"); }
    $is($until(fn () => Ping::count($fresh()) === 0, 20), 'everybody left', Ping::count($fresh()));
    // As if it had been empty for long: a look of Server List still does nothing.
    Cache::put("motd:empty:$server->id", ['from' => time() - 3600, 'seen' => time()], 600);
    $looked = now();
    ServerList\Sleep::look();
    sleep(5);
    $is($state() === 'running' && ActivityLog::query()->where('event', 'server:motd.sleep')->where('timestamp', '>=', $looked)->doesntExist(), 'Automation is there: Server List stops nothing by itself', $state());
    Cache::forget("motd:empty:$server->id");
} elseif (! in_array('quick', $argv, true)) {
    $sheet()->put(['wake' => ['who' => 'whitelist', 'say' => null, 'sleep' => true, 'minutes' => 5]]);
    sleep(130);
    $is(Cache::get("motd:empty:$server->id") === null && $state() === 'running', 'with players on nothing is counted');
    foreach (['Alma', 'Benno', 'Cleo', 'Dario', 'Efe'] as $name) { Daemon::server($server)->commands("leave $name"); }
    $is($until(fn () => Ping::count($fresh()) === 0, 20), 'everybody left', Ping::count($fresh()));
    $began = time();
    $is($until(fn () => $state() === 'offline', 900), 'stopped by the scheduler');
    $took = round((time() - $began) / 60, 1);
    $is($took >= 9.5 && $took < 13, "after $took minutes, the shortest of the owner (10) and not the 5 that were written");
    $is(ActivityLog::query()->where('event', 'server:motd.sleep')->latest('id')->first()?->properties['minutes'] === 10, 'and it is in the activity log');
}

app(DeletesServers::class)->delete($fresh());
$left = $until(fn () => isset(Client::list($port)['problem']), 8);
$is($left, 'a deleted server takes its door along', Client::list($port));
$is(Pterodactyl\Models\ExtensionSetting::query()->where('extension', 'motd')->where('server_id', $server->id)->doesntExist(), 'and its texts');
echo $wrong ? "$wrong of $n WRONG\n" : "$n right".($automation ? ', the stopping itself not tried: with Automation it is a rule there' : '')."\n";
