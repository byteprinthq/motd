<?php
// A planned time stays the same moment whatever zone the panel has. php zones.php <zone>, once each for UTC, Europe/Berlin and America/New_York.
putenv('APP_TIMEZONE='.$argv[1]); $_ENV['APP_TIMEZONE'] = $_SERVER['APP_TIMEZONE'] = $argv[1];
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['app.timezone' => $argv[1]]); date_default_timezone_set($argv[1]);
use Illuminate\Support\Facades\{Auth, DB};
use Pterodactyl\Models\{Schedule, Server, User};
$server = Server::query()->where('name', 'Motd test')->firstOrFail(); $admin = User::query()->where('root_admin', true)->firstOrFail();
$right = true; $say = function (string $what, string $got, string $want) use (&$right): void { $ok = $got === $want; $right = $right && $ok; echo $ok ? 'ok     ' : 'WRONG  ', "$what: $got", $ok ? '' : ", wanted $want", "\n"; };
$moment = now()->addDays(2)->setTimezone('Europe/Vienna')->setTime(18, 0);
DB::beginTransaction();
try {
    Auth::setUser($admin);
    (new ServerList\Sheet($server))->put(['zone' => 'Europe/Vienna', 'language' => 'en']);
    $ask = Illuminate\Http\Request::create('/', 'PUT', ['on' => true, 'reason' => 'x', 'until' => $moment->clone()->utc()->format('Y-m-d\TH:i:s.v\Z')]); $ask->setUserResolver(fn () => $admin);
    $got = (new ServerList\ListController)->work($ask, $server)->getData(true);
    $say("$argv[1], end of the work", $got['values']['next_start'], $moment->format('j M H:i T'));
    $say("$argv[1], the page gets it back", (string) Carbon\Carbon::parse($got['work']['until'])->getTimestamp(), (string) $moment->getTimestamp());
    (new ServerList\Sheet($server))->put(['work' => ['on' => false]]);
    $plan = Schedule::query()->forceCreate(['server_id' => $server->id, 'name' => 'x', 'cron_day_of_week' => '*', 'cron_month' => '*', 'cron_day_of_month' => '*', 'cron_hour' => '*', 'cron_minute' => '1', 'is_active' => true, 'is_processing' => false, 'only_when_online' => false, 'next_run_at' => $moment->clone()->setTimezone($argv[1])]);
    $plan->tasks()->forceCreate(['schedule_id' => $plan->id, 'sequence_id' => 1, 'action' => 'power', 'payload' => 'start', 'time_offset' => 0, 'is_queued' => false, 'continue_on_failure' => false]);
    $say("$argv[1], a schedule", (new ServerList\Sheet($server->fresh()))->values()['next_start'], $moment->format('j M H:i T'));
} finally { DB::rollBack(); }
exit($right ? 0 : 1);
