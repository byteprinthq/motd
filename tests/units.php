<?php
// What needs no panel. Run: php tests/units.php
foreach (['Refused', 'Writing', 'Picture', 'Next'] as $one) { require __DIR__."/../php/$one.php"; }
use ServerList\{Next, Picture, Refused, Writing};

$n = 0;
$is = function (mixed $got, mixed $want, string $name) use (&$n): void {
    $n++;
    if ($got !== $want) { echo "WRONG $name\n got  ".json_encode($got, 320)."\n want ".json_encode($want, 320)."\n"; exit(1); }
};
// "Back at" is a promise: a restart of Automation leaves a server that is off alone.
$is(Next::starts([['type' => 'start']]), true, 'a rule that starts brings the server back');
$is(Next::starts([['type' => 'restart', 'ahead' => 10]]), false, 'a restart does not start a server that is off');
$is(Next::starts([['type' => 'backup'], ['type' => 'stop']]), false, 'nor does a rule without a start');
$shared = json_decode(file_get_contents(__DIR__.'/writing.json'), true);
foreach ($shared['fill'] as [$text, $values, $want]) { $is(Writing::fill($text, $values), $want, $text); }
$hex = ['black' => '#000000', 'dark_blue' => '#0000aa', 'dark_green' => '#00aa00', 'dark_aqua' => '#00aaaa', 'dark_red' => '#aa0000', 'dark_purple' => '#aa00aa', 'gold' => '#ffaa00', 'gray' => '#aaaaaa', 'dark_gray' => '#555555', 'blue' => '#5555ff', 'green' => '#55ff55', 'aqua' => '#55ffff', 'red' => '#ff5555', 'light_purple' => '#ff55ff', 'yellow' => '#ffff55', 'white' => '#ffffff'];
$names = ['color' => 'colour', 'underlined' => 'under', 'strikethrough' => 'strike', 'obfuscated' => 'odd'];
foreach ($shared['pieces'] as [$text, $want]) {
    $got = array_map(function (array $piece) use ($hex, $names): array {
        $out = [];
        foreach ($piece as $key => $value) { $out[$names[$key] ?? $key] = $key === 'color' ? $hex[$value] ?? $value : $value; }
        ksort($out);

        return $out;
    }, Writing::pieces($text));
    $want = array_map(function (array $one): array { ksort($one); return $one; }, $want);
    $is($got, $want, $text);
}
$is(Writing::fits(Writing::component(str_repeat('§#ff8800x', 400))), true, 'too many colours become plain');
$is(Writing::component(str_repeat('§#ff8800x', 400))['text'], str_repeat('x', 400), 'and keep their letters');
$is(Writing::lines("a\r\nb\nc", 2), "a\nb", 'lines');
$is(Writing::component("§a{\"x\"}\n§cb")['extra'][0], ['text' => "{\"x\"}\n", 'color' => 'green'], 'quotes');

$noise = imagecreatetruecolor(500, 300);
for ($i = 0; $i < 150000; $i++) { imagesetpixel($noise, $i % 500, intdiv($i, 500), random_int(0, 0xffffff)); }
ob_start(); imagepng($noise); $made = base64_decode(Picture::of(ob_get_clean()));
$facts = getimagesizefromstring($made);
$is([$facts[0], $facts[1], $facts['mime'], strlen($made) <= 16384], [64, 64, 'image/png', true], 'noise becomes a small picture');
foreach (['' => 'picture', '<svg/>' => 'picture', "\x89PNG\r\n\x1a\nrubbish" => 'picture'] as $bytes => $word) {
    try { Picture::of($bytes); $is('taken', $word, $bytes); } catch (Refused $no) { $is($no->word, $word, 'refused'); }
}
$bomb = "\x89PNG\r\n\x1a\n\0\0\0\x0dIHDR".pack('NN', 60000, 60000)."\x08\x06\0\0\0".pack('N', 0);
try { Picture::of($bomb); $is('taken', 'refused', 'bomb'); } catch (Refused $no) { $is($no->word, 'picture_size', 'bomb'); }
echo "$n right\n";
