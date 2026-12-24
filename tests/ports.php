<?php
// A machine whose owner set no ports aside, then one with a single port. ports.sh starts the program for it. php ports.php make|none|one|away
// The node, its address and its two servers are only rows: Wings never hears of them.
require '/app/vendor/autoload.php';
$other = is_dir(__DIR__.'/../node/php') ? __DIR__.'/../node' : null;
if ($other) { spl_autoload_register(function (string $class) use ($other): void { if (str_starts_with($class, 'Node\\') && is_file($file = "$other/php/".strtr(substr($class, 5), '\\', '/').'.php')) { require $file; } }, prepend: true); }
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if ($other) { app('translator')->addNamespace('ext-node', "$other/resources/lang"); }
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB};
use Node\Link;
use Pterodactyl\Models\{Allocation, ExtensionSetting, Node, Server, User};
use ServerList\Sheet;

$name = 'Motd ports';
$node = Node::query()->where('name', $name)->first();
if ($argv[1] === 'away') {
    foreach (Server::query()->where('name', 'like', "$name%")->get() as $one) { ExtensionSetting::query()->where('server_id', $one->id)->delete(); DB::table('allocations')->where('server_id', $one->id)->update(['server_id' => null]); DB::table('servers')->where('id', $one->id)->delete(); }
    if ($node) { (new Link($node))->cut(); ExtensionSetting::query()->where('node_id', $node->id)->delete(); Allocation::query()->where('node_id', $node->id)->delete(); DB::table('nodes')->where('id', $node->id)->delete(); }
    exit;
}
$friend = User::query()->where('username', 'friend')->firstOrFail(); $admin = User::query()->where('username', 'admin')->firstOrFail();
if ($argv[1] === 'make') {
    $like = Server::query()->where('name', 'Survival')->firstOrFail();
    $node = $like->node->replicate(); $node->forceFill(['uuid' => (string) Illuminate\Support\Str::uuid(), 'name' => $name, 'daemon_token_id' => Illuminate\Support\Str::random(16)])->saveQuietly();
    foreach ([1, 2] as $n) {
        $place = Allocation::query()->forceCreate(['node_id' => $node->id, 'ip' => '127.0.0.1', 'port' => 25700 + $n * 5]);
        $one = $like->replicate(['uuid', 'uuidShort', 'external_id']); $uuid = (string) Illuminate\Support\Str::uuid();
        $one->forceFill(['uuid' => $uuid, 'uuidShort' => substr($uuid, 0, 8), 'name' => "$name $n", 'node_id' => $node->id, 'owner_id' => $friend->id, 'allocation_id' => $place->id, 'status' => null, 'installed_at' => now()])->saveQuietly();
        $place->forceFill(['server_id' => $one->id])->save();
    }
    exit($node->uuid.' '.(new Link($node))->make(str_repeat('A', 43).'=', 8447, '1.2.0', 'x86_64'));
}
// The program made its key at its first start; the panel is told as if it had been paired.
$line = stream_socket_client('ssl://localhost:8447', $c, $w, 10, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'capture_peer_cert' => true]]));
$public = openssl_pkey_get_details(openssl_pkey_get_public(stream_context_get_params($line)['options']['ssl']['peer_certificate']))['key'];
$settings = (new Pterodactyl\Services\Extensions\ExtensionSettings('node'))->for($node);
$settings->set('link', ['pin' => base64_encode(hash('sha256', base64_decode(preg_replace('/-.*-|\s/', '', $public)), true))] + $settings->get('link'));

$n = $wrong = 0;
$is = function (bool $right, string $name, mixed $got = null) use (&$n, &$wrong): void { $n++; if (! $right) { $wrong++; } echo $right ? "ok     $name\n" : "WRONG  $name: ".json_encode($got, 320)."\n"; };
$kernel = $app->make(Kernel::class);
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
$ask = function (User $user, string $how, string $path, ?array $body = null) use ($app, $kernel): array {
    $r = Request::create($path, $how, server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $body === null ? null : json_encode($body));
    $app->instance('request', $r); $app['auth']->forgetGuards();
    foreach ($app['router']->getRoutes() as $route) { $route->flushController(); }
    $app['auth']->guard('web')->setUser($user->fresh());
    $a = $kernel->handle($r);
    return [$a->getStatusCode(), json_decode((string) $a->getContent(), true)];
};
[$first, $second] = Server::query()->where('name', 'like', "$name%")->orderBy('name')->get()->all();
$at = fn (Server $server, string $path = ''): string => "/api/client/servers/$server->uuid/extensions/motd$path";
$there = "/api/admin/extensions/motd/nodes/$node->id";

if ($argv[1] === 'none') {
    [$code, $page] = $ask($friend, 'GET', $at($first));
    $easy = method_exists(\Node\Program::class, 'freePort'); echo 'with Node '.($easy ? '1.3 or newer' : 'before 1.3')."\n";
    $plain = trans('ext-motd::ui.stops.no_ports', [], 'en');
    $is($code === 200 && $page['on'] === false && $page['problem'] === $plain && $page['setup'] === null, 'the owner of a server reads it before switching on, and whom to ask', [$code, $page['problem'] ?? null, $page['setup'] ?? null]);
    $is(! str_contains(json_encode($page), 'config.toml'), 'but nothing about files of that machine');
    [$code, $page] = $ask($admin, 'GET', $at($first)); $setup = $page['setup'];
    $is($setup['word'] === 'no_ports' && $setup['node'] === $name && $setup['now'] === null && ($easy ? $setup['page'] === ['title' => 'Node', 'ports' => 'Set up ports'] && str_contains($page['problem'], '“Set up ports”') && ! str_contains($page['problem'], 'config.toml') : $setup['page'] === null && str_contains($page['problem'], 'config.toml')), $easy ? 'an administrator reads where Node shows the command' : 'an administrator reads the steps', [$page['problem'], $setup['page']]);
    $is($setup['line'] === 'motd_ports = "25720-25739"', 'with a range that has no address of the panel in it', $setup['line']);
    [$code, $said] = $ask($friend, 'PUT', $at($first, '/on'), ['on' => true]);
    $is($code === 409 && $said['errors'][0]['code'] === 'no_ports' && $said['errors'][0]['detail'] === $plain && ! (new Sheet($first->fresh()))->isOn(), 'switching on all the same: the same sentence, and it stays off', [$code, $said]);
    $page = $ask($friend, 'GET', $at($first))[1]; $page['states']['off']['list'] = 'Written before';
    [$code, $said] = $ask($friend, 'PUT', $at($first, '/texts'), ['zone' => $page['zone'], 'real' => false, 'states' => $page['states']]);
    $is($code === 200 && (new Sheet($first->fresh()))->state(ServerList\Moment::Off)['list'] === 'Written before', 'texts can be written already', [$code]);
    [$code, $said] = $ask($admin, 'GET', $there);
    $is($code === 200 && $said['setup']['word'] === 'no_ports' && $said['all'] === null, 'the page of the node says it, too', [$code, $said]);
    $is($ask($friend, 'GET', $there)[0] === 403, 'only to administrators', $ask($friend, 'GET', $there)[0]);
} else {
    // What Node said a moment ago ("not there") is still remembered here.
    [$code, $page] = $ask($friend, 'GET', $at($first));
    $is($page['problem'] === null && $page['setup'] === null, 'one port set aside: nothing stands in the way, without waiting a minute', $page['problem']);
    [$code, $page] = $ask($friend, 'PUT', $at($first, '/on'), ['on' => true]);
    $is($code === 200 && ($page['address']['port'] ?? 0) === 25990 && $page['states']['off']['list'] === 'Written before', 'the first server gets it, and its texts are there', [$code, $page['address'] ?? $page]);
    [$code, $page] = $ask($friend, 'GET', $at($second));
    $is($page['problem'] === trans('ext-motd::ui.stops.no_port', [], 'en'), 'the second reads that all are taken, before switching on', $page['problem']);
    [$code, $page] = $ask($admin, 'GET', $at($second));
    $is(($page['setup']['word'] ?? '') === 'no_port' && $page['setup']['line'] === 'motd_ports = "25990-26010"' && $page['setup']['now'] === '25990-25990' && $page['setup']['page'] === null, 'an administrator reads how to make the range larger, with the same first port', $page['setup'] ?? null);
    $said = $ask($friend, 'PUT', $at($second, '/on'), ['on' => true]);
    $is($said[0] === 409 && $said[1]['errors'][0]['code'] === 'no_port', 'switching on all the same: refused', $said);
    [$code, $said] = $ask($admin, 'GET', $there);
    $is($said['used'] === 1 && $said['all'] === 1 && $said['now'] === '25990-25990' && $said['setup']['word'] === 'no_port', 'the page of the node counts: 1 of 1', $said);
    [$code, $page] = $ask($friend, 'PUT', $at($first, '/on'), ['on' => false]);
    $is($code === 200 && $page['problem'] === null && $ask($friend, 'GET', $at($second))[1]['problem'] === null, 'given back: the second can have it', [$code, $page['problem'] ?? null]);
}
echo $wrong ? "$wrong of $n WRONG\n" : "$n right\n";
exit($wrong ? 1 : 0);
