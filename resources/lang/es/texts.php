<?php

return [
    // A game that runs and gives the list no answer. No choice of texts: it says what is wrong.
    'mute' => [
        'list' => "§f§l{name}\n§cEncendido, pero no responde.",
        'join' => "§c{name} está encendido, pero no responde.\n§7Avisa a su dueño.",
    ],
    'off' => [
        'first' => [
            'list' => "§f§l{name}\n§7Apagado por ahora.[[ §aVuelve: {next_start}.]]",
            'join' => "§f{name} §7está apagado por ahora.[[\n§aVuelve: {next_start}.]]",
        ],
        'second' => [
            'list' => "§#8fa8ff§l{name}§r §#8b9ad6zzz\n§#c5cff5Dormido. Entra para despertarlo.",
            'join' => "§#c5cff5{name} está dormido y ahora no se puede despertar.\nInténtalo más tarde.",
        ],
        'third' => [
            'list' => "§#ffb454§l{name}\n§fCerrado por esta noche. ¡Hasta mañana!",
            'join' => "§#ffb454Cerrado por esta noche.[[\n§fAbrimos de nuevo: {next_start}.]]",
        ],
    ],
    'starting' => [
        'first' => [
            'list' => "§f§l{name}\n§eArrancando. Listo en un momento.",
            'join' => "§e{name} está arrancando.\n§7Inténtalo de nuevo en un minuto.",
        ],
        'second' => [
            'list' => "§#ffd166§l{name}\n§#ef9f76Se está despertando. Un minuto más.",
            'join' => "§#ffd166¡Buenos días! {name} se está despertando.\n§fVuelve a entrar en un minuto.",
        ],
        'third' => [
            'list' => "§a§l{name}\n§fCargando los mundos.",
            'join' => "§aLos mundos todavía se están cargando.\n§fNo tardará mucho.",
        ],
    ],
    'work' => [
        'first' => [
            'list' => "§f§l{name}\n§6Estamos trabajando en él.[[ §7{reason}.]][[ §aVuelve: {next_start}.]]",
            'join' => "§6{name} está parado mientras trabajamos en él.[[\n§f{reason}]][[\n§aVuelve: {next_start}.]]",
        ],
        'second' => [
            'list' => "§#ff9e64§l{name}\n§#c0caf5Estamos construyendo algo nuevo.",
            'join' => "§#ff9e64Aquí estamos construyendo algo nuevo.[[\n§fApertura: {next_start}.]]",
        ],
        'third' => [
            'list' => "§b§l{name}\n§fActualización en curso. Gracias por esperar.",
            'join' => "§bEstamos actualizando {name}.\n§fGracias por esperar.",
        ],
    ],
    'installing' => [
        'first' => [
            'list' => "§f§l{name}\n§bEn preparación. Vuelve pronto.",
            'join' => "§b{name} se está preparando.\n§7Vuelve en unos minutos.",
        ],
        'second' => [
            'list' => "§#9ece6a§l{name}\n§fUn nuevo comienzo. Casi listo.",
            'join' => "§#9ece6aUn nuevo comienzo para {name}.\n§fCasi está listo.",
        ],
    ],
    'suspended' => [
        'first' => [
            'list' => "§f§l{name}\n§7No disponible por ahora.",
            'join' => '§f{name} §7no está disponible por ahora.',
        ],
        'second' => [
            'list' => "§#a9b1d6§l{name}\n§8Se toma un descanso.",
            'join' => "§#a9b1d6{name} se toma un descanso.\n§7Si es tu servidor, entra en el panel.",
        ],
    ],
    'waking' => "§a¡Llegas a tiempo, {player}! {name} está arrancando para ti.\n§7Vuelve a entrar en un minuto.",
];
