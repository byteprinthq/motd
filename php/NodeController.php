<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Http\JsonResponse;
use Node\Program;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;

/** For the page of a node: are ports set aside here, and how many are in use? */
final class NodeController
{
    public function show(Node $node): JsonResponse
    {
        $why = Program::on($node)->lookAgain()->whyNot('motd');
        $used = Door::servers('door')->filter(fn (Server $server): bool => (new Sheet($server))->door()['node'] === $node->id)->count();
        if ($why !== null && ! Ports::none($why)) {
            return new JsonResponse(['why' => $why, 'used' => $used, 'all' => null, 'now' => null, 'setup' => null]);
        }
        // The program only tells its ports to a server, so a node without one says no more than whether there are any.
        $server = $node->servers()->first();
        $said = $server === null ? null : Ports::look($server);
        $range = $said['range'] ?? null;
        $word = $said === null ? ($why === null ? null : 'no_ports') : $said['lacks'];

        return new JsonResponse([
            'why' => null,
            'used' => $used,
            'all' => $range === null ? null : $range['last'] - $range['first'] + 1,
            'now' => $range === null ? null : "$range[first]-$range[last]",
            'setup' => $word === null ? null : Ports::steps($word, $node, $range),
        ]);
    }
}
