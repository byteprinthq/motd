<?php
// Words whose name is put together in the code exist in every language, and every ready text fits into the game. Run: php tests/words.php
require __DIR__.'/../php/Writing.php';
$n = $wrong = 0;
$has = function (string $language, string $file, array $keys) use (&$n, &$wrong): void {
    $all = require __DIR__."/../resources/lang/$language/$file.php";
    foreach ($keys as $key) { $n++; $at = $all; foreach (explode('.', $key) as $part) { $at = $at[$part] ?? null; } if (! is_string($at) || trim($at) === '') { $wrong++; echo "$language/$file: $key is missing\n"; } }
};
$states = ['off', 'starting', 'work', 'installing', 'suspended'];
$pre = fn (string $start, array $all): array => array_map(fn (string $one): string => $start.$one, $all);
preg_match_all("/new Refused\('(\w+)'|, '(list_lines|join_lines)'/", implode('', array_map(file_get_contents(...), glob(__DIR__.'/../php/*.php'))), $found);
$stops = array_values(array_unique(array_filter([...$found[1], ...$found[2]])));
foreach (['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh', 'zh-Hans'] as $language) {
    $has($language, 'ui', [...$pre('state.', $states), ...$pre('stops.', $stops), ...$pre('part.', ['texts', 'numbers', 'hover', 'version', 'icon', 'work', 'wake', 'sleep', 'real']), ...$pre('wake.', ['nobody_about', 'everybody_about', 'unproven']), ...$pre('style.', ['l', 'o', 'n', 'm', 'k', 'r']), ...$pre('value.', ServerList\Writing::VALUES), 'icon_server', 'icon_own', 'icon_none', 'now_running', 'now_unknown', 'mute.real', 'mute.plain', 'egg_auto', 'egg_yes', 'egg_no', 'wake.nobody', 'wake.whitelist', 'wake.everybody', ...$pre('closed.', ['nobody', 'forbidden', 'whitelist', 'pause', 'day', 'busy', 'silent']), ...$pre('stops.', ['no_ports_owner', 'no_ports_page', 'no_port_owner']), ...$pre('case.', ['starts_everybody', 'stays_everybody', 'starts_whitelist', 'stays_whitelist', 'list'])]);
    $has($language, 'texts', ['mute.list', 'mute.join']);
    $has($language, 'settings', [...$pre('list_', $states), ...$pre('join_', $states), ...$pre('may_', ['texts', 'numbers', 'hover', 'version', 'icon', 'work', 'wake', 'sleep', 'real']), 'at_list', 'at_join', 'at_hover']);
    $texts = require __DIR__."/../resources/lang/$language/texts.php";
    foreach ($states as $state) {
        foreach ($texts[$state] as $set => $pair) {
            foreach ([['list', 2, 300], ['join', 5, 600]] as [$kind, $lines, $long]) {
                foreach ([[], ['name' => 'Survival', 'next_start' => '24 Dec 18:00', 'reason' => 'New world', 'player' => 'Alex']] as $values) {
                    $n++; $text = ServerList\Writing::fill($pair[$kind], $values + ['name' => 'Survival']);
                    if (substr_count($text, "\n") >= $lines || mb_strlen($pair[$kind]) > $long || preg_match('/[{}]|\[\[|\]\]|  /', $text)) { $wrong++; echo "$language $state $set $kind: $text\n"; }
                }
            }
        }
    }
}
echo $wrong ? "$wrong of $n WRONG\n" : "$n right\n";
