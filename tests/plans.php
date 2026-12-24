<?php
// With Plans: what this extension does with a stand-in for \Plans\Plans. The database is rolled back, no node is asked for anything that changes it.
// Run in a panel container with Node, from a copy of this folder: php tests/plans.php
declare(strict_types=1);

require '/app/vendor/autoload.php';
spl_autoload_register(static function (string $c): void {
    foreach (['ServerList\\' => dirname(__DIR__).'/php/', 'Node\\' => '/app/extensions/node/php/'] as $space => $folder) {
        if (str_starts_with($c, $space) && is_file($f = $folder.str_replace('\\', '/', substr($c, strlen($space))).'.php')) {
            require $f;
        }
    }
});
// The stand-in stands before the panel starts, so that an installed Plans is never asked. Without Plans = not enabled.
eval('namespace Plans; class Plans { public static function open($e, $s): bool { return !in_array($e, $GLOBALS["shut"], true) && ($e !== "motd" || $GLOBALS["open"]); } public static function limit($e, $s, $k): mixed { return $GLOBALS["wire"][$k] ?? null; } }');
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'array', 'cache.limiter' => 'array']);
$GLOBALS['enabled'] = [];
$GLOBALS['open'] = true;
$GLOBALS['wire'] = [];
$GLOBALS['shut'] = [];
$app->instance(Pterodactyl\Services\Extensions\ExtensionRepository::class, new class extends Pterodactyl\Services\Extensions\ExtensionRepository
{
    public function __construct() {}
    public function enabled(): Illuminate\Support\Collection { return collect($GLOBALS['enabled']); }
});
$app->make('translator')->addNamespace('ext-motd', dirname(__DIR__).'/resources/lang');

use Illuminate\Http\{Request, UploadedFile};
use Illuminate\Support\Facades\{Bus, Cache, DB};
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\{Server, User};
use ServerList\{Allowed, Answer, ListController, Moment, Owner, Refused, Sheet, Sleep, Wake, WakeServer};

$wrong = $asked = 0;
$is = function (string $name, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want).', got '.json_encode($got)."\n"; }
};
/** Plans is installed from here on, saying what is given here. */
$plans = function (array $plan = [], bool $open = true): void {
    $GLOBALS['enabled'] = ['plans' => true];
    $GLOBALS['wire'] = $plan;
    $GLOBALS['open'] = $open;
};

$declared = json_decode((string) @file_get_contents(dirname(__DIR__).'/plans.json'), true) ?? [];
$is('plans.json: the games', ['minecraft-java', 'minecraft-proxy'], $declared['games'] ?? null);
$is('plans.json: the limits', ['wake', 'icon'], array_keys($declared['limits'] ?? []));
$is('php/Allowed.php is there', true, class_exists(Allowed::class));
if ($wrong) {
    echo "$asked asked, $wrong wrong (not wired yet)\n";
    exit(1);
}

Bus::fake();
DB::beginTransaction();
try {
    $server = Server::query()->where('name', 'Creative')->firstOrFail();
    $admin = User::query()->where('root_admin', true)->firstOrFail();
    // Installed and ready, whatever the panel of the tests says about it. Rolled back.
    $server->forceFill(['installed_at' => now(), 'status' => null])->saveQuietly();
    $sheet = fn (): Sheet => new Sheet($server);
    $sheet()->turn(true);
    $sheet()->put(['wake' => ['who' => 'everybody', 'say' => null, 'sleep' => true, 'minutes' => 30], 'states' => ['off' => ['list' => 'Join to start', 'invites' => true, 'join' => 'Asleep', 'icon' => 'server']]]);
    $settings = (new Pterodactyl\Services\Extensions\ExtensionSettings('motd'))->for($server);
    $settings->set('door', ['node' => $server->node_id, 'port' => 40000, 'to' => 25565, 'sum' => 'x', 'seen' => time()]);
    // A node that says: the server is off. It counts how often it is asked.
    $daemon = new class
    {
        public int $asked = 0;
        public function server($server): static { return $this; }
        public function details(): array { $this->asked++; return ['state' => 'offline']; }
        public function power(string $do): never { throw new RuntimeException("power $do"); }
    };
    Daemon::swap($daemon);
    $wake = fn (): Wake => new Wake($sheet(), new Owner);
    $forget = function () use ($server): void { foreach (['motd:pause:', 'motd:started:'] as $key) { Cache::forget($key.$server->id); } };
    $join = fn (): array => (new Answer)->answerDoor($server, 40000, 'join', 'Alex', '203.0.113.7') ?? [];
    $list = fn (): string => json_encode((new Answer)->answerDoor($server, 40000, 'ping', null, '203.0.113.7')['about']['description'] ?? null);

    // Without Plans: as before.
    foreach ($declared['limits'] as $key => $one) { $is("without Plans the default of plans.json: $key", $one['default'], Allowed::limit($server, $key, $one['default'])); }
    $is('without Plans: somebody can start it', null, $wake()->closed());
    $is('without Plans: may wake', true, $wake()->mayWake('Alex'));
    $is('without Plans: the list invites', true, str_contains($list(), 'Join to start'));

    foreach (['closed here' => [[], false], 'no starting by joining in the plan' => [['wake' => false, 'icon' => true], true]] as $case => [$values, $open]) {
        $plans($values, $open);
        $forget();
        $is("$case: nobody can start it", 'plan', $wake()->closed());
        $is("$case: may not wake", false, $wake()->mayWake('Alex'));
        $is("$case: the list does not invite", false, str_contains($list(), 'Join to start'));
        $is("$case: the address still answers a join", true, str_contains(json_encode($join()['refusal'] ?? null), 'Asleep'));
        $is("$case: nothing was started", 0, Bus::dispatched(WakeServer::class)->count());
        // Stopping when nobody is on goes with it: the node is not even asked how many play.
        $daemon->asked = 0;
        Cache::put("motd:empty:$server->id", ['from' => 0, 'seen' => time()], 600);
        Sleep::one($server, new Owner);
        $is("$case: not stopped for being empty", [0, false], [$daemon->asked, Cache::has("motd:empty:$server->id")]);
        $is("$case: what was set stays", ['everybody', true, true, 40000], [$sheet()->wake()['who'], $sheet()->wake()['sleep'], $sheet()->isOn(), $sheet()->door()['port'] ?? null]);
    }

    // The routes of the page. A closed page is refused by Plans itself; here are the limits.
    $as = function (string $action, array $body = [], array $files = []) use ($app, $server, $admin): string {
        $request = Request::create('/', 'PUT', $body, files: $files, server: ['HTTP_ACCEPT' => 'application/json']);
        $request->setUserResolver(fn () => $admin);
        $app->instance('request', $request);
        $app['auth']->guard()->setUser($admin);
        try {
            (new ListController)->{$action}($request, $server);
        } catch (Refused $no) {
            return $no->word;
        }

        return 'done';
    };
    $png = function (): UploadedFile { $at = tempnam(sys_get_temp_dir(), 'm'); imagepng(imagecreatetruecolor(64, 64), $at); return new UploadedFile($at, 'x.png', null, null, true); };
    $look = ['list' => null, 'join' => null, 'version' => '', 'online' => 0, 'max' => 0, 'hover' => [], 'icon' => 'server'];
    $texts = fn (string $icon): array => ['zone' => 'UTC', 'real' => false, 'states' => ['off' => ['icon' => $icon] + $look] + array_fill_keys(Moment::names(), $look)];

    $plans(['wake' => false, 'icon' => false]);
    $is('who may start it cannot be set', 'plan_wake', $as('wake', ['who' => 'whitelist', 'say' => null, 'sleep' => false, 'minutes' => 30]));
    $is('a picture of their own is refused', 'plan_icon', $as('picture', ['for' => 'off'], ['picture' => $png()]));
    $is('choosing an own icon is refused', 'plan_icon', $as('texts', $texts('own')));
    $is('nothing was kept of it', [[], 'server'], [$sheet()->pictures(), $sheet()->state(Moment::Off)['icon']]);
    $refusal = fn (string $word): string => (new Refused($word))->sentence();
    foreach (['plan_wake', 'plan_icon'] as $word) { $is("the refusal has words: $word", false, str_contains($refusal($word), 'ext-motd::')); }

    // Lowered below what exists: a picture that is there is still shown and saving goes on.
    $sheet()->setPicture(Moment::Off, 'cGljdHVyZQ==');
    $sheet()->put(['states' => $texts('own')['states']]);
    $is('an own icon that exists is still shown', 'cGljdHVyZQ==', $sheet()->icon(Moment::Off));
    $is('and saving the texts keeps it', 'done', $as('texts', $texts('own')));
    $is('it may be given up', 'done', $as('texts', $texts('none')));

    // Stopping an empty server is left to Automation only where Automation is there for this server.
    $GLOBALS['enabled'] = ['plans' => true, 'automation' => true];
    $is('Automation is open here: it stops', true, Owner::automates($server));
    $GLOBALS['shut'] = ['automation'];
    $is('Automation is closed here: this extension stops', false, Owner::automates($server));
    $GLOBALS['enabled'] = ['automation' => true];
    $is('Automation without Plans: it stops', true, Owner::automates($server));
    $GLOBALS['enabled'] = ['plans' => true];
    $is('no Automation at all', false, Owner::automates($server));
    $GLOBALS['shut'] = [];

    $plans(['wake' => true, 'icon' => true]);
    $forget();
    $sheet()->put(['wake' => ['who' => 'everybody', 'say' => null, 'sleep' => false, 'minutes' => 30]]);
    $is('open again: somebody can start it', null, $wake()->closed());
    $is('open again: a picture', 'done', $as('picture', ['for' => 'off'], ['picture' => $png()]));
} finally {
    DB::rollBack();
}

echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
