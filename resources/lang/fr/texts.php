<?php

return [
    // A game that runs and gives the list no answer. No choice of texts: it says what is wrong.
    'mute' => [
        'list' => "§f§l{name}\n§cEn marche, mais ne répond pas.",
        'join' => "§c{name} est en marche, mais ne répond pas.\n§7Préviens son propriétaire.",
    ],
    'off' => [
        'first' => [
            'list' => "§f§l{name}\n§7Éteint pour le moment.[[ §aRetour : {next_start}.]]",
            'join' => "§f{name} §7est éteint pour le moment.[[\n§aRetour : {next_start}.]]",
        ],
        'second' => [
            'list' => "§#8fa8ff§l{name}§r §#8b9ad6zzz\n§#c5cff5Endormi. Rejoignez pour le réveiller.",
            'join' => "§#c5cff5{name} dort et ne peut pas être réveillé maintenant.\nRéessayez plus tard.",
        ],
        'third' => [
            'list' => "§#ffb454§l{name}\n§fFermé pour ce soir. À demain !",
            'join' => "§#ffb454Fermé pour ce soir.[[\n§fRéouverture : {next_start}.]]",
        ],
    ],
    'starting' => [
        'first' => [
            'list' => "§f§l{name}\n§eDémarrage. Prêt dans un instant.",
            'join' => "§e{name} démarre.\n§7Réessayez dans une minute.",
        ],
        'second' => [
            'list' => "§#ffd166§l{name}\n§#ef9f76Se réveille. Encore une minute.",
            'join' => "§#ffd166Bonjour ! {name} se réveille.\n§fRejoignez à nouveau dans une minute.",
        ],
        'third' => [
            'list' => "§a§l{name}\n§fChargement des mondes.",
            'join' => "§aLes mondes sont encore en chargement.\n§fCe ne sera pas long.",
        ],
    ],
    'work' => [
        'first' => [
            'list' => "§f§l{name}\n§6Maintenance en cours.[[ §7{reason}.]][[ §aRetour : {next_start}.]]",
            'join' => "§6{name} est arrêté pour maintenance.[[\n§f{reason}]][[\n§aRetour : {next_start}.]]",
        ],
        'second' => [
            'list' => "§#ff9e64§l{name}\n§#c0caf5Du nouveau se prépare.",
            'join' => "§#ff9e64Du nouveau se prépare ici.[[\n§fOuverture : {next_start}.]]",
        ],
        'third' => [
            'list' => "§b§l{name}\n§fMise à jour en cours. Merci de patienter.",
            'join' => "§bNous mettons {name} à jour.\n§fMerci de patienter.",
        ],
    ],
    'installing' => [
        'first' => [
            'list' => "§f§l{name}\n§bEn cours d’installation. Revenez bientôt.",
            'join' => "§b{name} est en cours d’installation.\n§7Revenez dans quelques minutes.",
        ],
        'second' => [
            'list' => "§#9ece6a§l{name}\n§fUn nouveau départ. Presque prêt.",
            'join' => "§#9ece6aUn nouveau départ pour {name}.\n§fC’est presque prêt.",
        ],
    ],
    'suspended' => [
        'first' => [
            'list' => "§f§l{name}\n§7Indisponible pour le moment.",
            'join' => '§f{name} §7est indisponible pour le moment.',
        ],
        'second' => [
            'list' => "§#a9b1d6§l{name}\n§8Fait une pause.",
            'join' => "§#a9b1d6{name} fait une pause.\n§7Si c’est votre serveur, connectez-vous au panel.",
        ],
    ],
    'waking' => "§aVous tombez bien, {player} ! {name} démarre pour vous.\n§7Rejoignez à nouveau dans une minute.",
];
