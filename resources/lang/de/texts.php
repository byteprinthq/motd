<?php

return [
    // A game that runs and gives the list no answer. No choice of texts: it says what is wrong.
    'mute' => [
        'list' => "§f§l{name}\n§cLäuft, antwortet aber nicht.",
        'join' => "§c{name} läuft, antwortet aber nicht.\n§7Sag es dem Besitzer.",
    ],
    'off' => [
        'first' => [
            'list' => "§f§l{name}\n§7Gerade aus.[[ §aWieder da: {next_start}.]]",
            'join' => "§f{name} §7ist gerade aus.[[\n§aWieder da: {next_start}.]]",
        ],
        'second' => [
            'list' => "§#8fa8ff§l{name}§r §#8b9ad6zzz\n§#c5cff5Schläft. Tritt bei, um ihn zu wecken.",
            'join' => "§#c5cff5{name} schläft und lässt sich gerade nicht wecken.\nVersuch es später noch einmal.",
        ],
        'third' => [
            'list' => "§#ffb454§l{name}\n§fFür heute geschlossen. Bis morgen!",
            'join' => "§#ffb454Für heute geschlossen.[[\n§fWir öffnen wieder: {next_start}.]]",
        ],
    ],
    'starting' => [
        'first' => [
            'list' => "§f§l{name}\n§eStartet. Gleich bereit.",
            'join' => "§e{name} startet gerade.\n§7Versuch es in einer Minute noch einmal.",
        ],
        'second' => [
            'list' => "§#ffd166§l{name}\n§#ef9f76Wacht auf. Noch eine Minute.",
            'join' => "§#ffd166Guten Morgen! {name} wacht gerade auf.\n§fTritt in einer Minute noch einmal bei.",
        ],
        'third' => [
            'list' => "§a§l{name}\n§fDie Welten werden geladen.",
            'join' => "§aDie Welten werden noch geladen.\n§fEs dauert nicht lange.",
        ],
    ],
    'work' => [
        'first' => [
            'list' => "§f§l{name}\n§6Wir arbeiten daran.[[ §7{reason}.]][[ §aWieder da: {next_start}.]]",
            'join' => "§6{name} ist aus, weil wir daran arbeiten.[[\n§f{reason}]][[\n§aWieder da: {next_start}.]]",
        ],
        'second' => [
            'list' => "§#ff9e64§l{name}\n§#c0caf5Hier entsteht etwas Neues.",
            'join' => "§#ff9e64Hier entsteht etwas Neues.[[\n§fEröffnung: {next_start}.]]",
        ],
        'third' => [
            'list' => "§b§l{name}\n§fUpdate läuft. Danke fürs Warten.",
            'join' => "§bWir aktualisieren {name}.\n§fDanke fürs Warten.",
        ],
    ],
    'installing' => [
        'first' => [
            'list' => "§f§l{name}\n§bWird eingerichtet. Schau bald wieder vorbei.",
            'join' => "§b{name} wird gerade eingerichtet.\n§7Schau in ein paar Minuten wieder vorbei.",
        ],
        'second' => [
            'list' => "§#9ece6a§l{name}\n§fEin neuer Anfang. Fast fertig.",
            'join' => "§#9ece6aEin neuer Anfang für {name}.\n§fFast fertig.",
        ],
    ],
    'suspended' => [
        'first' => [
            'list' => "§f§l{name}\n§7Zurzeit nicht verfügbar.",
            'join' => '§f{name} §7ist zurzeit nicht verfügbar.',
        ],
        'second' => [
            'list' => "§#a9b1d6§l{name}\n§8Macht eine Pause.",
            'join' => "§#a9b1d6{name} macht eine Pause.\n§7Ist das dein Server? Dann melde dich im Panel an.",
        ],
    ],
    'waking' => "§aGut, dass du kommst, {player}! {name} startet für dich.\n§7Tritt in einer Minute noch einmal bei.",
];
