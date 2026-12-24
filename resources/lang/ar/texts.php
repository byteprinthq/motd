<?php

return [
    // A game that runs and gives the list no answer. No choice of texts: it says what is wrong.
    'mute' => [
        'list' => "§f§l{name}\n§cيعمل لكنه لا يجيب.",
        'join' => "§c{name} يعمل لكنه لا يجيب.\n§7أخبر صاحبه.",
    ],
    'off' => [
        'first' => [
            'list' => "§f§l{name}\n§7متوقف حاليًا.[[ §aيعود في {next_start}.]]",
            'join' => "§f{name} §7متوقف حاليًا.[[\n§aيعود في {next_start}.]]",
        ],
        'second' => [
            'list' => "§#8fa8ff§l{name}§r §#8b9ad6zzz\n§#c5cff5نائم. ادخل لتوقظه.",
            'join' => "§#c5cff5{name} نائم ولا يمكن إيقاظه الآن.\nحاول لاحقًا.",
        ],
        'third' => [
            'list' => "§#ffb454§l{name}\n§fمغلق الليلة. نراكم غدًا.",
            'join' => "§#ffb454مغلق الليلة.[[\n§fنفتح من جديد في {next_start}.]]",
        ],
    ],
    'starting' => [
        'first' => [
            'list' => "§f§l{name}\n§eيبدأ التشغيل. جاهز بعد لحظات.",
            'join' => "§eيبدأ تشغيل {name}.\n§7حاول من جديد بعد دقيقة.",
        ],
        'second' => [
            'list' => "§#ffd166§l{name}\n§#ef9f76يستيقظ. دقيقة أخرى.",
            'join' => "§#ffd166صباح الخير. {name} يستيقظ.\n§fادخل من جديد بعد دقيقة.",
        ],
        'third' => [
            'list' => "§a§l{name}\n§fيجري تحميل العوالم.",
            'join' => "§aما زال تحميل العوالم جاريًا.\n§fلن يطول الأمر.",
        ],
    ],
    'work' => [
        'first' => [
            'list' => "§f§l{name}\n§6نعمل عليه الآن.[[ §7{reason}.]][[ §aيعود في {next_start}.]]",
            'join' => "§6{name} متوقف بينما نعمل عليه.[[\n§f{reason}]][[\n§aيعود في {next_start}.]]",
        ],
        'second' => [
            'list' => "§#ff9e64§l{name}\n§#c0caf5نبني شيئًا جديدًا.",
            'join' => "§#ff9e64نبني هنا شيئًا جديدًا.[[\n§fالافتتاح في {next_start}.]]",
        ],
        'third' => [
            'list' => "§b§l{name}\n§fالتحديث جارٍ. شكرًا لانتظاركم.",
            'join' => "§bنحدّث {name}.\n§fشكرًا لانتظاركم.",
        ],
    ],
    'installing' => [
        'first' => [
            'list' => "§f§l{name}\n§bقيد الإعداد. عودوا قريبًا.",
            'join' => "§bيجري إعداد {name}.\n§7عد بعد بضع دقائق.",
        ],
        'second' => [
            'list' => "§#9ece6a§l{name}\n§fبداية جديدة. يكاد يكون جاهزًا.",
            'join' => "§#9ece6aبداية جديدة لـ {name}.\n§fيكاد يكون جاهزًا.",
        ],
    ],
    'suspended' => [
        'first' => [
            'list' => "§f§l{name}\n§7غير متاح حاليًا.",
            'join' => '§f{name} §7غير متاح حاليًا.',
        ],
        'second' => [
            'list' => "§#a9b1d6§l{name}\n§8في استراحة.",
            'join' => "§#a9b1d6{name} في استراحة.\n§7إن كان هذا خادمك، فسجّل الدخول إلى اللوحة.",
        ],
    ],
    'waking' => "§aجئت في الوقت المناسب يا {player}. يبدأ تشغيل {name} من أجلك.\n§7ادخل من جديد بعد دقيقة.",
];
