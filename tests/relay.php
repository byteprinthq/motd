<?php
// Only for this bench, where Docker opens a server's port on the machine and the panel sits in a network of its own:
// php relay.php <port> <seconds>   makes 127.0.0.1:<port> lead to the same port of the machine, but only while something listens there.
[$port, $end] = [(int) $argv[1], time() + (int) $argv[2]];
$door = null; $pairs = []; $looked = 0;
while (time() < $end) {
    if (microtime(true) - $looked > 1) {
        $looked = microtime(true);
        $up = @stream_socket_client("tcp://host.docker.internal:$port", $c, $w, 1);
        if ($up && ! $door) { $door = @stream_socket_server("tcp://127.0.0.1:$port", $c, $w) ?: null; }
        if (! $up && $door) { fclose($door); $door = null; }
        if ($up) { fclose($up); }
    }
    $read = array_merge($door ? [$door] : [], ...array_map(fn ($p) => [$p[0], $p[1]], $pairs)); $write = $except = null;
    if ($read === []) { usleep(100_000); continue; }
    if (! @stream_select($read, $write, $except, 0, 200_000)) { continue; }
    foreach ($read as $line) {
        if ($line === $door) {
            $in = @stream_socket_accept($door, 0); $out = @stream_socket_client("tcp://host.docker.internal:$port", $c, $w, 2);
            if ($in && $out) { $pairs[] = [$in, $out]; }
            continue;
        }
        foreach ($pairs as $n => [$a, $b]) {
            if ($line !== $a && $line !== $b) { continue; }
            $bytes = @fread($line, 65536);
            if ($bytes === '' || $bytes === false) { fclose($a); fclose($b); unset($pairs[$n]); break; }
            @fwrite($line === $a ? $b : $a, $bytes);
        }
    }
}
