<?php
// Asks every route as administrator, as a person with and without the rights, as a stranger, as nobody, and with wrong input.
// The database is rolled back and no door is made. Inside a panel with the extension: php rules.php
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\{Request, UploadedFile};
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\{Egg, Server, Subuser, User};
use ServerList\{Moment, Sheet};

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
config(['cache.limiter' => 'array']);
$server = Server::query()->where('name', 'Creative')->firstOrFail();
$admin = User::query()->where('root_admin', true)->firstOrFail();
$person = User::query()->where('username', 'friend')->firstOrFail();
DB::beginTransaction();
$owner = new Pterodactyl\Services\Extensions\ExtensionSettings('motd');

$last = null;
$ask = function (?User $user, string $how, string $path, array $body = [], ?UploadedFile $file = null) use ($app, $kernel, $server, &$last): string {
    $at = "/api/client/servers/$server->uuid/extensions/motd$path";
    $r = $file ? Request::create($at, $how, $body, files: ['picture' => $file], server: ['HTTP_ACCEPT' => 'application/json']) : Request::create($at, $how, server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $how === 'GET' ? null : json_encode((object) $body));
    $app->instance('request', $r);
    $app['auth']->forgetGuards();
    foreach ($app['router']->getRoutes() as $route) { $route->flushController(); }
    if ($user) { $app['auth']->guard('web')->setUser($user->fresh()); }
    $a = $kernel->handle($r);
    $last = json_decode($a->getContent(), true);
    return $a->getStatusCode().' '.substr($a->getContent(), 0, 260);
};
$n = $wrong = 0;
$see = function (string $name, string $want, string $got) use (&$n, &$wrong): void { $n++; if (! str_starts_with($got, $want)) { $wrong++; echo "WRONG $name: wanted $want, got $got\n"; } };
$look = ['list' => null, 'join' => null, 'version' => '', 'online' => 0, 'max' => 0, 'hover' => [], 'icon' => 'server'];
$sheet = fn (array $off = [], array $more = []): array => $more + ['zone' => 'Europe/Vienna', 'real' => false, 'states' => ['off' => $off + $look] + array_fill_keys(Moment::names(), $look)];
$work = ['on' => true, 'reason' => 'New world', 'until' => now()->addHour()->toIso8601String()];
$wake = ['who' => 'whitelist', 'say' => null, 'sleep' => false, 'minutes' => 30];
$png = function (int $wide = 90, int $high = 70): UploadedFile { $at = tempnam(sys_get_temp_dir(), 'm'); imagepng(imagecreatetruecolor($wide, $high), $at); return new UploadedFile($at, 'x.png', null, null, true); };
$other = function (string $bytes, string $name): UploadedFile { $at = tempnam(sys_get_temp_dir(), 'm'); file_put_contents($at, $bytes); return new UploadedFile($at, $name, null, null, true); };
$reads = ['/', '/now'];
$writes = [['PUT', '/texts', $sheet()], ['PUT', '/work', $work], ['PUT', '/on', ['on' => false]]];

foreach ($reads as $path) { $see("nobody $path", '401', $ask(null, 'GET', $path)); $see("stranger $path", '404', $ask($person, 'GET', $path)); $see("admin $path", '200', $ask($admin, 'GET', $path)); }
foreach ([...$writes, ['PUT', '/wake', $wake]] as [$how, $path, $body]) { $see("nobody $path", '401', $ask(null, $how, $path, $body)); $see("stranger $path", '404', $ask($person, $how, $path, $body)); $see("admin $path", '200', $ask($admin, $how, $path, $body)); }

$sub = Subuser::query()->forceCreate(['user_id' => $person->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect']]);
$with = fn (string ...$rights) => $sub->forceFill(['permissions' => ['websocket.connect', ...$rights]])->save();
foreach ($reads as $path) { $see("without the right $path", '403', $ask($person, 'GET', $path)); }
$with('ext.motd.view');
foreach ($reads as $path) { $see("may look $path", '200', $ask($person, 'GET', $path)); }
// With Automation the stopping is done there, and the page is told to say so (WakeCard.tsx: the sentence instead of the switch, and what an older setting does).
if (ServerList\Owner::has('automation')) {
    $ask($person, 'GET', '/');
    $n++; if (! is_string($last['others']['automation'])) { $wrong++; echo 'WRONG the page does not name Automation: '.json_encode($last['others'])."\n"; }
}
foreach ([...$writes, ['PUT', '/wake', $wake]] as [$how, $path, $body]) { $see("may only look $path", '403', $ask($person, $how, $path, $body)); }
$see('may only look, picture', '403', $ask($person, 'POST', '/picture', ['for' => 'off'], $png()));
$with('ext.motd.change');
$see('change alone does not show the page', '403', $ask($person, 'GET', '/'));
$with('ext.motd.view', 'ext.motd.change');
foreach ($writes as [$how, $path, $body]) { $see("may change $path", '200', $ask($person, $how, $path, $body)); }
$see('may change the picture', '200', $ask($person, 'POST', '/picture', ['for' => 'all'], $png()));
$see('change is not wake', '403', $ask($person, 'PUT', '/wake', $wake));
$with('ext.motd.view', 'ext.motd.wake');
$see('wake without the right to start', '403', $ask($person, 'PUT', '/wake', $wake));
$see('wake is not change', '403', $ask($person, 'PUT', '/texts', $sheet()));
$with('ext.motd.view', 'ext.motd.wake', 'control.start');
$see('wake', '200', $ask($person, 'PUT', '/wake', ['who' => 'everybody'] + $wake));
$see('sleep without the right to stop', '403', $ask($person, 'PUT', '/wake', ['sleep' => true] + $wake));
$with('ext.motd.view', 'ext.motd.change', 'ext.motd.wake', 'control.start', 'control.stop');
$see('sleep', '200', $ask($person, 'PUT', '/wake', ['sleep' => true] + $wake));

// What the owner keeps for himself.
$see('icons back', '200', $ask($person, 'PUT', '/texts', $sheet()));
$owner->set('may', ['texts']); $owner->set('everybody', false); $owner->set('shortest', 20);
$see('texts may', '200', $ask($person, 'PUT', '/texts', $sheet(['list' => 'Mine'])));
foreach (['version' => 'x', 'online' => 5, 'hover' => ['x'], 'icon' => 'none'] as $key => $value) { $see("locked $key", '403', $ask($person, 'PUT', '/texts', $sheet([$key => $value] + ['list' => 'Mine']))); }
$see('locked picture', '403', $ask($person, 'POST', '/picture', ['for' => 'off'], $png()));
$see('locked work', '403', $ask($person, 'PUT', '/work', $work));
$see('locked wake', '403', $ask($person, 'PUT', '/wake', ['who' => 'nobody', 'sleep' => false] + $wake));
$see('locked, but the administrator may', '200', $ask($admin, 'PUT', '/texts', $sheet(['online' => 5])));
$owner->forget('may');
$see('the real address is not in it at the start', '403', $ask($person, 'PUT', '/texts', $sheet([], ['real' => true])));
$owner->set('may', ServerList\Owner::PARTS);
$see('the real address, when the owner lets people', '200', $ask($person, 'PUT', '/texts', $sheet([], ['real' => true])));
$see('and back', '200', $ask($person, 'PUT', '/texts', $sheet()));
$see('everybody is not allowed', '403', $ask($person, 'PUT', '/wake', ['who' => 'everybody'] + $wake));
$see('shorter than the owner wants', '422', $ask($person, 'PUT', '/wake', ['sleep' => true, 'minutes' => 6] + $wake));
$ask($person, 'PUT', '/wake', ['who' => 'nobody', 'sleep' => false] + $wake);
$see('sleep without waking', '422', $ask($person, 'PUT', '/wake', ['who' => 'nobody', 'sleep' => true] + $wake));

// Wrong input.
$bad = ['three lines' => ['list' => "a\nb\nc"], 'six lines' => ['join' => "1\n2\n3\n4\n5\n6"], 'long' => ['list' => str_repeat('x', 301)], 'number' => ['online' => -1], 'number text' => ['max' => 'many'], 'version array' => ['version' => ['x']], 'icon' => ['icon' => '../x'], 'hover many' => ['hover' => array_fill(0, 11, 'x')], 'hover long' => ['hover' => [str_repeat('x', 101)]], 'more' => ['html' => 'x'], 'colours' => ['join' => str_repeat('§1§l§o§n§m§kx', 46)]];
foreach ($bad as $name => $off) { $see("wrong $name", $name === 'colours' ? '' : '422', $ask($admin, 'PUT', '/texts', $sheet($off))); }
$see('wrong zone', '422', $ask($admin, 'PUT', '/texts', $sheet([], ['zone' => 'Moon/Base'])));
$see('invites is no yes or no', '422', $ask($admin, 'PUT', '/texts', $sheet(['list' => 'x', 'invites' => 'perhaps'])));
$see('an invitation', '200', $ask($admin, 'PUT', '/texts', $sheet(['list' => 'x', 'invites' => true])));
$n++; if ($last['states']['off']['invites'] !== true || $last['states']['work']['invites'] !== false) { $wrong++; echo "WRONG invites is kept\n"; }
$see('the default text invites nobody', '200', $ask($admin, 'PUT', '/texts', $sheet(['list' => null, 'invites' => true])));
$n++; if ($last['states']['off']['invites'] !== false) { $wrong++; echo "WRONG the default text invites\n"; }
$see('state missing', '422', $ask($admin, 'PUT', '/texts', ['zone' => 'UTC', 'real' => false, 'states' => ['off' => $look]]));
$see('no body', '422', $ask($admin, 'PUT', '/texts'));
foreach (['until' => now()->subHour()->toIso8601String(), 'reason' => str_repeat('x', 81), 'on' => 'maybe'] as $key => $value) { $see("work $key", '422', $ask($admin, 'PUT', '/work', [$key => $value] + $work)); }
foreach (['who' => 'robots', 'minutes' => 0, 'say' => "1\n2\n3\n4\n5\n6", 'sleep' => 'x'] as $key => $value) { $see("wake $key", '422', $ask($admin, 'PUT', '/wake', [$key => $value] + $wake)); }
foreach (['text' => $other('hello', 'x.png'), 'svg' => $other('<svg xmlns="http://www.w3.org/2000/svg"/>', 'x.png'), 'php' => $other('<?php echo 1;', 'x.php'), 'huge' => $png(3001, 10), 'heavy' => $other(str_repeat('a', 4 * 1024 * 1024 + 1), 'x.png')] as $name => $file) { $see("picture $name", '422', $ask($admin, 'POST', '/picture', ['for' => 'off'], $file)); }
$see('picture for nothing', '422', $ask($admin, 'POST', '/picture', ['for' => 'x'], $png()));
$see('picture missing', '422', $ask($admin, 'POST', '/picture', ['for' => 'off']));

// What arrives is text, whatever somebody writes.
$see('odd texts', '200', $ask($admin, 'PUT', '/texts', $sheet(['list' => "<b>\"x\"</b>\x07 {name}", 'hover' => ['', 'a', '', '']])));
$n++; if ($last['states']['off']['list'] !== '<b>"x"</b> {name}' || $last['states']['off']['hover'] !== ['', 'a']) { $wrong++; echo 'WRONG cleaned: '.json_encode($last['states']['off'])."\n"; }
$ask($admin, 'PUT', '/work', ['reason' => "§cRed\n{name}"] + $work);
$n++; if ($last['work']['reason'] !== 'Red {name}') { $wrong++; echo 'WRONG reason: '.$last['work']['reason']."\n"; }

$see('ready texts in another language', '200', $ask($admin, 'GET', '/ready?language=ar'));
$n++; if (($last['ready']['off'][0]['list'] ?? '') !== trans('ext-motd::texts.off.first.list', [], 'ar')) { $wrong++; echo "WRONG ready texts\n"; }
$see('ready texts in no language', '422', $ask($admin, 'GET', '/ready?language=xx'));

// Not for this egg, not on this node.
$fields = $owner->fields($server->egg);
$fields->set('use', 'no');
$see('egg says no', '409', $ask($admin, 'PUT', '/on', ['on' => true]));
$fields->forget('use');
$owner->fields($server->node)->set('off', true);
$see('node says no', '409', $ask($admin, 'PUT', '/on', ['on' => true]));
DB::rollBack();
echo $wrong ? "$wrong of $n WRONG\n" : "$n right\n";
