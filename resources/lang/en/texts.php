<?php

return [
    // A game that runs and gives the list no answer. No choice of texts: it says what is wrong.
    'mute' => [
        'list' => "§f§l{name}\n§cRuns, but does not answer.",
        'join' => "§c{name} runs, but does not answer.\n§7Tell its owner.",
    ],
    'off' => [
        'first' => [
            'list' => "§f§l{name}\n§7Off at the moment.[[ §aBack at {next_start}.]]",
            'join' => "§f{name} §7is off at the moment.[[\n§aBack at {next_start}.]]",
        ],
        'second' => [
            'list' => "§#8fa8ff§l{name}§r §#8b9ad6zzz\n§#c5cff5Asleep. Join to wake it up.",
            'join' => "§#c5cff5{name} is asleep and cannot be woken right now.\nTry again later.",
        ],
        'third' => [
            'list' => "§#ffb454§l{name}\n§fClosed for tonight. See you tomorrow!",
            'join' => "§#ffb454Closed for tonight.[[\n§fWe open again at {next_start}.]]",
        ],
    ],
    'starting' => [
        'first' => [
            'list' => "§f§l{name}\n§eStarting. Ready in a moment.",
            'join' => "§e{name} is starting.\n§7Try again in a minute.",
        ],
        'second' => [
            'list' => "§#ffd166§l{name}\n§#ef9f76Waking up. One more minute.",
            'join' => "§#ffd166Good morning! {name} is waking up.\n§fJoin again in a minute.",
        ],
        'third' => [
            'list' => "§a§l{name}\n§fLoading the worlds.",
            'join' => "§aThe worlds are still loading.\n§fIt will not take long.",
        ],
    ],
    'work' => [
        'first' => [
            'list' => "§f§l{name}\n§6We are working on it.[[ §7{reason}.]][[ §aBack at {next_start}.]]",
            'join' => "§6{name} is stopped while we work on it.[[\n§f{reason}]][[\n§aBack at {next_start}.]]",
        ],
        'second' => [
            'list' => "§#ff9e64§l{name}\n§#c0caf5Something new is being built.",
            'join' => "§#ff9e64Something new is being built here.[[\n§fOpening at {next_start}.]]",
        ],
        'third' => [
            'list' => "§b§l{name}\n§fUpdate in progress. Thank you for waiting.",
            'join' => "§bWe are updating {name}.\n§fThank you for waiting.",
        ],
    ],
    'installing' => [
        'first' => [
            'list' => "§f§l{name}\n§bBeing set up. Come back soon.",
            'join' => "§b{name} is being set up.\n§7Come back in a few minutes.",
        ],
        'second' => [
            'list' => "§#9ece6a§l{name}\n§fA new beginning. Almost ready.",
            'join' => "§#9ece6aA new beginning for {name}.\n§fIt is almost ready.",
        ],
    ],
    'suspended' => [
        'first' => [
            'list' => "§f§l{name}\n§7Not available at the moment.",
            'join' => '§f{name} §7is not available at the moment.',
        ],
        'second' => [
            'list' => "§#a9b1d6§l{name}\n§8Taking a break.",
            'join' => "§#a9b1d6{name} is taking a break.\n§7If this is your server, sign in to the panel.",
        ],
    ],
    'waking' => "§aGood timing, {player}! {name} is starting for you.\n§7Join again in a minute.",
];
