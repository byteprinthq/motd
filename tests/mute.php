<?php
// A game that runs and gives no answer (PROXY protocol expected on one side only, status switched off): after some minutes the list and the
// page say so, instead of "Starting" for ever. The node is played by the test, the database is rolled back. Inside a panel: php mute.php
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, DB};
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\{Server, User};
use ServerList\{Answer, Sheet};

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
Cache::setDefaultDriver('array');
config(['cache.limiter' => 'array']);
$server = Server::query()->where('name', 'Creative')->firstOrFail();
$admin = User::query()->where('root_admin', true)->firstOrFail();
DB::beginTransaction();
$server->user->forceFill(['language' => 'en'])->save();
(new Pterodactyl\Services\Extensions\ExtensionSettings('motd'))->fields($server->egg)->set('use', 'yes');
$sheet = new Sheet($server);
$sheet->turn(true);
$sheet->setDoor(['node' => $server->node_id, 'port' => 47999, 'to' => $server->allocation->port, 'sum' => 'x', 'seen' => time()]);
$sheet->put(['real' => true]);
// Installed, whatever the panel of the tests says about it.
$server->forceFill(['installed_at' => now(), 'status' => null])->saveQuietly();

$node = new class { public string $state = 'running'; public int $up = 0;
    public function server(mixed $server): object { return $this; }
    /** @return array<string, mixed> */
    public function details(): array { return ['state' => $this->state, 'utilization' => ['uptime' => $this->up * 1000]]; } };
Daemon::swap($node);
$wrong = $asked = 0;
$is = function (string $name, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want).', got '.json_encode($got)."\n"; }
};
// Time passes for the game and for the panel alike.
$at = time();
Carbon::setTestNow(Carbon::createFromTimestamp($at));
$pass = function (int $seconds) use (&$at, $node): void { $at += $seconds; $node->up += $seconds; Carbon::setTestNow(Carbon::createFromTimestamp($at)); };
$says = function (string $kind = 'status') use ($server): string {
    $answer = (new Answer)->answerDoor($server->fresh(), 47999, $kind, $kind === 'join' ? 'Alex' : null, '1.2.3.4');
    $text = (string) json_encode($kind === 'join' ? $answer['refusal'] : $answer['about']['description']);

    return str_contains($text, 'does not answer') ? 'mute' : (str_contains($text, 'tarting') || str_contains($text, 'aking') ? 'starting' : $text);
};
$page = function (string $path = '') use ($app, $kernel, $server, $admin): ?bool {
    $r = Request::create("/api/client/servers/$server->uuid/extensions/motd$path", 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
    $app->instance('request', $r);
    $app['auth']->forgetGuards();
    $app['auth']->guard('web')->setUser($admin->fresh());

    return json_decode((string) $kernel->handle($r)->getContent(), true)['mute'] ?? null;
};

$node->up = 60;
$is('just up', 'starting', $says());
$pass(600);
$is('one look without an answer proves nothing', 'starting', $says());
$is('nothing on the page yet', false, $page('/now'));
$pass(130);
$is('still no answer after minutes: the list says so', 'mute', $says());
$is('and so does who joins', 'mute', $says('join'));
$is('the page is told', true, $page());
$is('also while it stays open', true, $page('/now'));
$node->up = 20;
$pass(10);
$is('started anew: forgotten on the page', false, $page('/now'));
$is('and it is starting again', 'starting', $says());
$pass(400);
$says();
$pass(1200);
$is('two looks long apart are no proof', 'starting', $says());
$node->state = 'offline';
$pass(10);
$is('off: nothing to say about it', false, $page('/now'));

// Woken and up faster than the panel forgets what the node said last: the first question has to see that it runs.
$started = ServerList\Wake::startedKey($server);
Cache::put("motd:power:$server->id", 'offline', 600);
Cache::put($started, 1, 600);
$node->state = 'running';
$node->up = 5;
(new Answer)->answerDoor($server->fresh(), 47999, 'status', null, '1.2.3.4');
$is('woken and already running: the start is over after one question', false, Cache::has($started));

Carbon::setTestNow();
DB::rollBack();
echo $wrong ? "$wrong of $asked WRONG\n" : "$asked right\n";
exit($wrong ? 1 : 0);
