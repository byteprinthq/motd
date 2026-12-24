<?php
// A pretended game server that only says how many play: php said.php <port> <players> <seconds> [proxied]
// With "proxied" it is like Paper with proxies.proxy-protocol: without the line with the address first, the connection is cut.
[$port, $players, $end] = [(int) $argv[1], (int) $argv[2], time() + (int) $argv[3]];
$door = stream_socket_server("tcp://127.0.0.1:$port", $c, $w) ?: exit("$w\n");
$number = function (int $v): string { $o = ''; do { $l = $v & 127; $v >>= 7; $o .= chr($l | ($v ? 128 : 0)); } while ($v); return $o; };
$text = json_encode(['version' => ['name' => 'x', 'protocol' => 1], 'players' => ['online' => $players, 'max' => 20], 'description' => ['text' => 'said']]);
$body = "\0".$number(strlen($text)).$text;
while (time() < $end) {
    $line = @stream_socket_accept($door, 1);
    if (! $line) { continue; }
    stream_set_timeout($line, 1);
    $first = (string) fread($line, 6);
    if ((($argv[4] ?? '') === 'proxied') !== ($first === 'PROXY ')) { fclose($line); continue; }
    if ($first === 'PROXY ') { fgets($line, 108); fread($line, 1); }
    fwrite($line, $number(strlen($body)).$body); usleep(50_000); fclose($line);
}
