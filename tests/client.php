<?php
// A small client of our own for Minecraft's server list and for a try to join. No real game was used.
final class Client
{
    public static function number(int $value): string
    {
        $value &= 0xffffffff; $out = '';
        do { $low = $value & 127; $value >>= 7; $out .= chr($low | ($value ? 128 : 0)); } while ($value);
        return $out;
    }

    public static function packet(int $id, string $body): string
    {
        $inside = self::number($id).$body;
        return self::number(strlen($inside)).$inside;
    }

    private static function text(string $text): string { return self::number(strlen($text)).$text; }

    private static function hello(string $host, int $port, int $next, int $version): string
    {
        return self::packet(0, self::number($version).self::text($host).pack('n', $port).self::number($next));
    }

    private static function read($line, int $length): string
    {
        $all = '';
        while (strlen($all) < $length) { $part = fread($line, $length - strlen($all)); if ($part === false || $part === '') { throw new RuntimeException('closed'); } $all .= $part; }
        return $all;
    }

    private static function readNumber($line): int
    {
        $value = $shift = 0;
        do { $byte = ord(self::read($line, 1)); $value |= ($byte & 127) << $shift; $shift += 7; } while ($byte > 127 && $shift < 35);
        return $value;
    }

    private static function answer($line): array
    {
        $length = self::readNumber($line);
        if ($length > 40000) { throw new RuntimeException('too long'); }
        $body = self::read($line, $length);
        $at = 0;
        $number = function () use ($body, &$at): int { $v = $s = 0; do { $b = ord($body[$at++]); $v |= ($b & 127) << $s; $s += 7; } while ($b > 127); return $v; };
        $id = $number(); $size = $number();
        return [$id, substr($body, $at, $size), $size];
    }

    private static function open(int $port, int $wait)
    {
        $line = @stream_socket_client('tcp://'.(getenv('DOOR_HOST') ?: '127.0.0.1').":$port", $code, $why, 3) ?: throw new RuntimeException("no connection: $why");
        stream_set_timeout($line, $wait);
        return $line;
    }

    /** What the list shows, with the time there and back, or a problem. */
    public static function list(int $port, int $version = 770): array
    {
        try {
            $line = self::open($port, 8);
            fwrite($line, self::hello('play.example.test', $port, 1, $version).self::packet(0, ''));
            [$id, $text, $size] = self::answer($line);
            fwrite($line, self::packet(1, 'abcdefgh'));
            $pong = self::read($line, self::readNumber($line));
            fclose($line);
            return ($id === 0 ? json_decode($text, true, 32, JSON_THROW_ON_ERROR) : []) + ['bytes' => $size, 'pong' => $pong === "\1abcdefgh"];
        } catch (Throwable $no) { return ['problem' => $no->getMessage()]; }
    }

    /** What somebody reads who tries to join; ['in' => true] when a server took the connection instead. */
    public static function join(int $port, string $name, int $version = 770): array
    {
        try {
            $line = self::open($port, 10);
            fwrite($line, self::hello('play.example.test', $port, 2, $version).self::packet(0, self::text($name).str_repeat("\0", 16)));
            [$id, $text] = self::answer($line);
            fclose($line);
            return $id === 0 && is_array($read = json_decode($text, true)) ? ['says' => self::plain($read)] : ['in' => true];
        } catch (Throwable $no) { return ['problem' => $no->getMessage()]; }
    }

    public static function raw(int $port, string $bytes): string
    {
        $line = self::open($port, 10); fwrite($line, $bytes); $got = (string) stream_get_contents($line); fclose($line);
        return $got;
    }

    public static function plain(mixed $part): string
    {
        return is_string($part) ? $part : ($part['text'] ?? '').implode('', array_map(self::plain(...), $part['extra'] ?? []));
    }
}
