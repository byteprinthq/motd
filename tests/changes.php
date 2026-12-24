<?php
// What must not go wrong when something changes behind the back of the extension: ports, rights, a queue that was away, other work on the server.
// On a panel with the program of Node, as the user of the panel: php changes.php. It makes a server of its own and takes it away again.
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
require __DIR__.'/client.php';
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB, Schema};
use Node\Program;
use Pterodactyl\Contracts\Servers\{CreatesServers, DeletesServers};
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\{Allocation, Backup, Egg, Server, User};
use Pterodactyl\Services\Extensions\ExtensionSettings;
use ServerList\{Door, Owner, Ping, Sheet, Sleep, Wake, WakeServer};

$n = $wrong = 0;
$is = function (bool $right, string $name, mixed $got = null) use (&$n, &$wrong): void { $n++; if (! $right) { $wrong++; } echo $right ? "ok     $name\n" : "WRONG  $name: ".json_encode($got, 320)."\n"; };
$until = function (Closure $what, int $seconds = 20): bool { $end = microtime(true) + $seconds; while (microtime(true) < $end) { if ($what()) { return true; } usleep(200_000); } return false; };
$free = fn (): Allocation => Allocation::query()->whereNull('server_id')->orderByDesc('port')->firstOrFail();
$admin = User::query()->where('username', 'admin')->firstOrFail(); $friend = User::query()->where('username', 'friend')->firstOrFail();
$server = app(CreatesServers::class)->create(['name' => 'Motd changes', 'description' => '', 'owner_id' => $friend->id, 'egg_id' => Egg::query()->where('name', 'Test game')->value('id'), 'image' => '~byteprint-game:1', 'startup' => 'python /game.py', 'environment' => [],
    'memory' => 256, 'swap' => 0, 'disk' => 500, 'io' => 500, 'cpu' => 100, 'database_limit' => 0, 'allocation_limit' => 3, 'backup_limit' => 3, 'allocation_id' => $free()->id]);
$fresh = fn (): Server => Server::query()->findOrFail($server->id);
$sheet = fn (): Sheet => new Sheet($fresh());
$owner = new ExtensionSettings('motd');
$had = ['may' => $owner->get('may'), 'everybody' => $owner->get('everybody')];
$made = $talk = [];
$state = function () use ($server): string { try { return (string) Daemon::server($server)->details()['state']; } catch (Throwable) { return '?'; } };
$doors = fn (): array => array_column(Program::of($fresh())->doors()['doors'], 'to', 'port');
$kernel = $app->make(Kernel::class);
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
$ask = function (User $user, string $how, string $path, ?array $body = null) use ($app, $kernel, $server): array {
    $r = Request::create("/api/client/servers/$server->uuid/extensions/motd$path", $how, server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $body === null ? null : json_encode($body));
    $app->instance('request', $r); $app['auth']->forgetGuards();
    foreach ($app['router']->getRoutes() as $route) { $route->flushController(); }
    $app['auth']->guard('web')->setUser($user->fresh());
    $a = $kernel->handle($r);
    return [$a->getStatusCode(), json_decode((string) $a->getContent(), true)];
};
$talks = function (int $port, int $players, string $how = '') use (&$talk): void { foreach ($talk as $one) { proc_terminate($one, 9); proc_close($one); } $talk = $port ? [proc_open(['php', __DIR__.'/said.php', (string) $port, (string) $players, '120', $how], [], $pipes)] : []; usleep(700_000); };

try {
    $is($until(fn () => $fresh()->status === null && $fresh()->installed_at !== null, 90), 'installed');
    $sheet()->put(['language' => 'en', 'wake' => ['who' => 'everybody', 'say' => null, 'sleep' => false, 'minutes' => 5]]);
    $sheet()->turn(true); Door::settle($fresh());
    $door = $sheet()->door(); $to = $fresh()->allocation->port;
    $is(($doors()[$door['port']] ?? null) === $to, 'a door that leads to the server', [$door, $doors()]);

    echo "ports\n";
    $made[] = Allocation::query()->forceCreate(['node_id' => $server->node_id, 'ip' => '127.0.0.1', 'port' => $door['port']]);
    Door::refreshAll();
    $now = $sheet()->door();
    $is($now !== null && $now['port'] !== $door['port'] && ! isset($doors()[$door['port']]), 'its port became an address of the panel: the door moves away', [$now, $doors()]);

    // The first one the program calls free is an address of the panel, too.
    $sheet()->turn(false); Door::settle($fresh());
    (new ExtensionSettings('motd'))->for($server)->forget('port');
    for ($i = 0; $i < 2; $i++) { $next = $doors() === [] ? Program::of($fresh())->doors()['free'] : null; if ($next && ! Allocation::query()->where('port', $next)->exists()) { $made[] = Allocation::query()->forceCreate(['node_id' => $server->node_id, 'ip' => '127.0.0.1', 'port' => $next]); } }
    $sheet()->turn(true);
    try { Door::settle($fresh()); $why = null; } catch (Throwable $t) { $why = $t::class.' '.$t->getMessage(); }
    $is($sheet()->door() !== null, 'the first free port is not to be had: the next one is taken', $why);
    foreach ($made as $one) { $one->delete(); } $made = [];
    if ($sheet()->door() === null) { Door::settle($fresh()); }

    // The server gets another address, and the node does not lead there: not in server_ports.
    $old = $fresh()->allocation; $door = $sheet()->door();
    $strange = $made[] = Allocation::query()->forceCreate(['node_id' => $server->node_id, 'ip' => '127.0.0.1', 'port' => 24999, 'server_id' => $server->id]);
    $fresh()->update(['allocation_id' => $strange->id]);
    $is($until(fn () => ! in_array($old->port, $doors(), true), 12), 'another address: the door does not lead to the old one any more, without waiting for the clock', $doors());
    Door::refreshAll();
    $is(! in_array($old->port, $doors(), true), 'also after the clock', $doors());
    $fresh()->update(['allocation_id' => $old->id]); $strange->delete(); $made = [];
    $until(fn () => in_array($old->port, $doors(), true), 12) || Door::settle($fresh());
    $is(($doors()[$sheet()->door()['port']] ?? null) === $old->port, 'and back', $doors());

    echo "waking\n";
    // Docker takes its time, so what counts is whether a start was sent; the activity log says that.
    $before = (int) DB::table('activity_logs')->max('id');
    $starts = function () use (&$before): int { return DB::table('activity_logs')->where('event', 'server:motd.wake')->where('id', '>', $before)->count(); };
    $off = function () use ($server, $state, $until): void { Cache::forget("motd:started:$server->id"); for ($i = 0; $i < 6 && $state() !== 'offline'; $i++) { try { Daemon::server($server)->power('kill'); } catch (Throwable) {} $until(fn () => $state() === 'offline', 5); } };
    $tried = function (string $name, WakeServer $job, bool $want = false) use ($is, $starts, &$before, $off): void {
        for ($i = 0, $why = null; $i < 5; $i++) { try { $job->handle(); $why = null; break; } catch (Throwable $t) { $why = $t->getMessage(); sleep(3); } }
        $is(($starts() > 0) === $want && $why === null, $name, [$starts(), $why]); $off(); $before = (int) DB::table('activity_logs')->max('id');
    };
    $tried('a fresh start does happen', new WakeServer($server->uuid, 'Alma'), true);
    $late = new WakeServer($server->uuid, 'Alma');
    Illuminate\Support\Carbon::setTestNow(now()->addMinutes(10)); Carbon\CarbonImmutable::setTestNow(now());
    $tried('a start that waited ten minutes in the queue does not happen', $late);
    Illuminate\Support\Carbon::setTestNow(); Carbon\CarbonImmutable::setTestNow();
    foreach ([
        'the owner does not let everybody any more' => fn () => $owner->set('everybody', false),
        'only the whitelist, and the name is not on it' => fn () => $sheet()->put(['wake' => ['who' => 'whitelist', 'say' => null, 'sleep' => false, 'minutes' => 5]]),
        'switched off meanwhile' => fn () => $sheet()->turn(false),
    ] as $name => $change) {
        $job = new WakeServer($server->uuid, 'Alma'); $change(); $tried("$name: no start", $job);
        $had['everybody'] === null ? $owner->forget('everybody') : $owner->set('everybody', $had['everybody']); $sheet()->turn(true);
        $sheet()->put(['wake' => ['who' => 'everybody', 'say' => null, 'sleep' => false, 'minutes' => 5]]);
    }

    echo "inviting\n";
    $promise = 'Knock and it wakes'; $normal = Client::plain(ServerList\Writing::component(ServerList\Writing::fill((new Owner)->text('off', 'list', $sheet()->language()), $sheet()->values())));
    $sheet()->put(['states' => ['off' => ['list' => $promise, 'invites' => true]]]);
    $day = "motd:day:$server->id:".now()->toDateString();
    $free = function () use ($server, $day): void { foreach (['pause', 'started', 'power', 'whitelist'] as $key) { Cache::forget("motd:$key:$server->id"); } Cache::forget($day); };
    $reads = function () use ($fresh, $sheet): string { return Client::plain((new ServerList\Answer)->answerDoor($fresh(), $sheet()->door()['port'], 'list', null, null)['about']['description']); };
    $everybody = ['wake' => ['who' => 'everybody', 'say' => null, 'sleep' => false, 'minutes' => 5]];
    // A start that was sent before may begin only now: it has to stay off for a while.
    for ($quiet = 0, $most = 0; $quiet < 15 && $most < 90; $most++) { $state() === 'offline' ? $quiet++ : [$off(), $quiet = 0]; sleep(1); }
    $free();
    $is($reads() === $promise, 'joining can start it: the list invites', $reads());
    $is(Client::plain(ServerList\Answer::of($sheet(), new Owner, ServerList\Moment::Off)['about']['description']) === $normal, 'what the node keeps for when the panel is away does not', $normal);
    foreach ([
        'nobody' => [fn () => $sheet()->put(['wake' => ['who' => 'nobody'] + $everybody['wake']]), fn () => $sheet()->put($everybody)],
        'forbidden' => [fn () => $owner->set('everybody', false), fn () => $had['everybody'] === null ? $owner->forget('everybody') : $owner->set('everybody', $had['everybody'])],
        'pause' => [fn () => Cache::put(Wake::pauseKey($fresh()), 1, 60), $free],
        'day' => [fn () => Cache::put($day, (new Owner)->daily(), 60), $free],
        'whitelist' => [fn () => $sheet()->put(['wake' => ['who' => 'whitelist'] + $everybody['wake']]), fn () => $sheet()->put($everybody)],
        'busy' => [function () use (&$backup, $server): void { $backup = Backup::query()->forceCreate(['server_id' => $server->id, 'uuid' => (string) Illuminate\Support\Str::uuid(), 'name' => 'x', 'ignored_files' => [], 'disk' => 'wings', 'is_successful' => false, 'completed_at' => null]); }, function () use (&$backup): void { $backup->forceDelete(); }],
    ] as $why => [$begin, $end]) {
        $begin(); $got = [$reads(), $ask($friend, 'GET', '/now')[1]['closed'] ?? null]; $end();
        $is($got === [$normal, $why], "$why: the list shows the default text, and the page knows why", $got);
    }
    $is($reads() === $promise && $ask($friend, 'GET', '/now')[1]['closed'] === null, 'and it comes back', $reads());
    $sheet()->put(['states' => ['off' => ['list' => $promise]]] + ['wake' => ['who' => 'nobody'] + $everybody['wake']]);
    $is($reads() === $promise, 'a text that does not invite stays, whoever may start the server', $reads());
    // Through the program on the node: it asks again when its answer is older than ten seconds.
    $sheet()->put(['states' => ['off' => ['list' => $promise, 'invites' => true]]] + $everybody); $free(); Door::settle($fresh()); $port = $sheet()->door()['port'];
    $seen = fn (): string => Client::plain(Client::list($port)['description'] ?? '');
    $is($until(fn () => $seen() === $promise, 25), 'in a client: the invitation', $seen());
    Cache::put($day, (new Owner)->daily(), 120);
    $is($until(fn () => $seen() === $normal, 25), 'in a client, the limit of the day reached: the default text', $seen());
    $free(); $sheet()->put(['states' => []]);

    echo "counting\n";
    $is(Ping::count($fresh()) === null, 'nobody there: not known');
    $talks($to, 3); $is(Ping::count($fresh()) === 3, 'three play', Ping::count($fresh()));
    $sheet()->put(['real' => true]); $talks($to, 4, 'proxied');
    $is(Ping::count($fresh()) === 4, 'also when the server wants the real address first', Ping::count($fresh()));
    $sheet()->put(['real' => false]);
    $proxy = $fresh(); $egg = $proxy->egg->replicate(); $egg->inherit_features_from = null; $egg->features = []; $egg->name = 'Velocity'; $egg->setRelations([]); $proxy->setRelation('egg', $egg);
    $talks($to, 2); $is(Ping::count($proxy) === 2, 'also with Velocity', Ping::count($proxy));

    echo "other work\n";
    $talks($to, 0);
    $sheet()->put(['wake' => ['who' => 'everybody', 'say' => null, 'sleep' => true, 'minutes' => 5]]);
    Daemon::server($server)->power('start'); $until(fn () => $state() === 'running');
    // As if nobody had been on for a long time.
    $empty = function () use ($server): void { Cache::put("motd:empty:$server->id", ['from' => time() - 9000, 'seen' => time()], 600); };
    $real = Daemon::getFacadeRoot();
    $works = function (string $name, Closure $begin, Closure $end) use ($empty, $fresh, $is, $state): void {
        $begin(); $empty(); $asked = Sleeping::stops($fresh()); $end();
        $is(! $asked, "$name: it is not stopped");
    };
    final class Sleeping { public static ?object $real = null; public static bool $stopped = false;
        public static function stops(Server $server): bool {
            self::$stopped = false; self::$real ??= Daemon::getFacadeRoot(); $real = self::$real;
            Daemon::swap(new class($real) { public function __construct(private object $real) {} public function server(...$a): object { $one = $this->real->server(...$a); return new class($one) { public function __construct(private object $one) {}
                public function details(...$a): array { $d = $this->one->details(...$a); $d['state'] = 'running'; $d['utilization']['uptime'] = 99_999_999; return $d; }
                public function power(string $s): void { Sleeping::$stopped = $s === 'stop'; }
                public function __call($m, $a) { return $this->one->$m(...$a); } }; } public function __call($m, $a) { return $this->real->$m(...$a); } });
            try { Sleep::one($server, new Owner); } finally { Daemon::swap($real); }
            return self::$stopped; } }
    $empty(); $is(Sleeping::stops($fresh()), 'nobody is on and nothing else is done: it is stopped');
    $backup = null;
    $works('a backup runs', function () use (&$backup, $server): void { $backup = Backup::query()->forceCreate(['server_id' => $server->id, 'uuid' => (string) Illuminate\Support\Str::uuid(), 'name' => 'x', 'ignored_files' => [], 'disk' => 'wings', 'is_successful' => false, 'completed_at' => null]); }, function () use (&$backup): void { $backup->forceDelete(); });
    foreach (['worldx_jobs' => 'server_id', 'versions_changes' => 'server_id', 'rusttools_wipes' => 'server_id', 'market_changes' => 'server_id', 'impo_imports' => 'server_id', 'bakplus_runs' => 'uuid'] as $table => $by) {
        // Only what is asked for: the extension itself does not have to be there.
        $was = Schema::hasTable($table);
        if (! $was) { Schema::create($table, function ($t) use ($by): void { $t->id(); $t->string($by, 40); $t->string('status', 16); $t->timestamp('updated_at')->nullable(); }); }
        else { echo "       $table is there already, left out\n"; continue; }
        try { $works($table, fn () => DB::table($table)->insert([$by => $by === 'uuid' ? $server->uuid : $server->id, 'status' => 'running', 'updated_at' => now()]), fn () => DB::table($table)->delete()); } finally { Schema::drop($table); }
    }
    $talks(0, 0); Daemon::server($server)->power('kill'); $until(fn () => $state() === 'offline');

    echo "pages\n";
    $draft = function (array $page, array $with = []): array { return $with + ['zone' => $page['zone'], 'real' => $page['real'], 'states' => $page['states']]; };
    $page = $ask($friend, 'GET', '')[1];
    [$code] = $ask($friend, 'PUT', '/texts', $draft($page, ['real' => true]));
    $is($code === 403 && ! $sheet()->realAddress(), 'people do not switch on the real address by themselves', $code); $sheet()->put(['real' => false]);
    [$code] = $ask($admin, 'PUT', '/texts', $draft($page, ['real' => true])); $is($code === 200, 'an administrator does', $code); $sheet()->put(['real' => false]);
    Program::of($fresh())->removeDoor($sheet()->door()['port']); $sheet()->setDoor(null);
    $ask($admin, 'GET', ''); $is($doors() === [] && $sheet()->door() === null, 'looking at the page opens nothing', $doors());
    [$code, $page] = $ask($friend, 'PUT', '/on', ['on' => true]); $is($code === 200 && $doors() !== [] && $page['address'] !== null, 'switching on again does', $code);
    // Saved, but the node refuses it: the port of the program itself. A machine without server_ports takes nearly every other one.
    $strange = $made[] = Allocation::query()->forceCreate(['node_id' => $server->node_id, 'ip' => '127.0.0.1', 'port' => 8446, 'server_id' => $server->id]);
    DB::table('servers')->where('id', $server->id)->update(['allocation_id' => $strange->id]);
    $page['states']['off']['list'] = 'Changed'; [$code, $page] = $ask($friend, 'PUT', '/texts', $draft($page));
    $is($code === 200 && $sheet()->state(ServerList\Moment::Off)['list'] === 'Changed' && is_string($page['problem']) && $page['problem'] !== '', 'saved, and the page says what did not work', [$code, $page['problem'] ?? null]);
    DB::table('servers')->where('id', $server->id)->update(['allocation_id' => $old->id]); $strange->delete(); $made = [];

    echo "signs\n";
    DB::table('servers')->where('id', $server->id)->update(['name' => "Cedar\u{202E}yellaV\u{200B}\u{2066}\u{FEFF}"]);
    $is($sheet()->values()['name'] === 'CedaryellaV', 'no hidden signs from the name', $sheet()->values());
    $sheet()->put(['zone' => 'America/New_York', 'work' => ['on' => true, 'reason' => "new\u{202E}\u{2028}world", 'until' => now()->addHours(30)->toIso8601String()]]);
    $is(preg_match('/^new ?world$/', $sheet()->values()['reason']) === 1, 'nor from the reason', $sheet()->values());
    $is(preg_match('/\b(EST|EDT)$/', $sheet()->values()['next_start']) === 1, 'the time names its zone', $sheet()->values());
    $sheet()->put(['work' => ['on' => false]]);

    echo "language\n";
    $friend->forceFill(['language' => 'ar'])->saveQuietly(); $sheet()->put(['states' => []]);
    $ar = trans('ext-motd::texts.off.first.list', [], 'ar'); $de = trans('ext-motd::texts.off.first.list', [], 'de');
    $page = $ask($admin, 'GET', '')[1];
    $is($page['texts']['off']['usual']['list'] === $ar, 'the texts that come along are in the language of the server\'s owner', $page['texts']['off']['usual']);
    $page['states']['off']['list'] = 'Mine'; $ask($admin, 'PUT', '/texts', $draft($page));
    $friend->forceFill(['language' => 'de'])->saveQuietly(); $page = $ask($admin, 'GET', '')[1];
    $is($page['states']['off']['list'] === 'Mine' && $page['texts']['starting']['usual']['list'] !== $page['texts']['off']['usual']['list'] && $page['texts']['off']['usual']['list'] === $de, 'what somebody wrote stays, the rest follows the owner', $page['states']['off']);

    if (Owner::has('config')) {
        $was = User::query()->whereKey($friend->id)->value('language');
        $friend->forceFill(['language' => 'ar'])->saveQuietly(); $called = $ask($friend, 'GET', '')[1]['others']['config']; $friend->forceFill(['language' => $was])->saveQuietly();
        $is($called === trans('ext-config::ui.menu.main', [], 'ar') && $called !== 'Config', 'the page for the running server is named as in the menu', $called);
    }

    echo "counters\n";
    $address = '198.51.100.'.random_int(1, 250); $from = 'motd:from:'.hash('sha256', $address).':'.now()->toDateString();
    Cache::put($from, 6, 600); Cache::forget(Wake::pauseKey($fresh()));
    $is(! (new Wake($sheet(), new Owner))->ask('Alma', $address) && (int) Cache::get($from) === 6 && ! Cache::has(Wake::pauseKey($fresh())), 'over the limit: no start, nothing counted, no pause for the others', [Cache::get($from), Cache::get(Wake::pauseKey($fresh()))]);
} catch (Throwable $trouble) { $wrong++; echo 'WRONG  '.$trouble::class.': '.$trouble->getMessage().' '.$trouble->getFile().':'.$trouble->getLine()."\n"; } finally {
    $talks(0, 0); $friend->forceFill(['language' => 'en'])->saveQuietly();
    foreach ($had as $key => $value) { $value === null ? $owner->forget($key) : $owner->set($key, $value); }
    DB::table('servers')->where('id', $server->id)->update(['allocation_id' => ($old ?? $server->allocation)->id]);
    app(DeletesServers::class)->delete($fresh()); foreach ($made as $one) { $one->delete(); }
}
echo $wrong ? "$wrong of $n WRONG\n" : "$n right\n";
