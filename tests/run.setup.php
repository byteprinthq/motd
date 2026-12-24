<?php
// For run.sh: "range" says which ports are set aside on the node of these tests; "port" says the port of "Motd test"; "clean" takes the servers of these tests away.
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Models\Server;

if ($argv[1] === 'range') {
    $server = Server::query()->where('name', 'Survival')->firstOrFail(); $program = Node\Program::of($server)->lookAgain();
    $why = $program->whyNot('motd');
    exit(in_array($why, ['no_ports', 'not_there'], true) ? 'none' : ($why ?? implode('-', $program->doors()['ports'])));
}
if ($argv[1] === 'port') { exit((string) Server::query()->where('name', 'Motd test')->firstOrFail()->allocation->port); }
foreach (Server::query()->whereIn('name', ['Motd test', 'Motd changes'])->get() as $server) { app(DeletesServers::class)->delete($server); }
