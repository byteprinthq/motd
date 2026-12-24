<?php

return [
    // A game that runs and gives the list no answer. No choice of texts: it says what is wrong.
    'mute' => [
        'list' => "§f§l{name}\n§c已运行，但没有响应。",
        'join' => "§c{name} 已运行，但没有响应。\n§7请告诉服主。",
    ],
    'off' => [
        'first' => [
            'list' => "§f§l{name}\n§7目前已关闭。[[ §a{next_start} 恢复。]]",
            'join' => "§f{name} §7目前已关闭。[[\n§a{next_start} 恢复。]]",
        ],
        'second' => [
            'list' => "§#8fa8ff§l{name}§r §#8b9ad6zzz\n§#c5cff5正在休眠。加入即可唤醒。",
            'join' => "§#c5cff5{name} 正在休眠，暂时无法唤醒。\n请稍后再试。",
        ],
        'third' => [
            'list' => "§#ffb454§l{name}\n§f今晚已关闭，明天见！",
            'join' => "§#ffb454今晚已关闭。[[\n§f{next_start} 重新开放。]]",
        ],
    ],
    'starting' => [
        'first' => [
            'list' => "§f§l{name}\n§e正在启动，马上就好。",
            'join' => "§e{name} 正在启动。\n§7请一分钟后重试。",
        ],
        'second' => [
            'list' => "§#ffd166§l{name}\n§#ef9f76正在醒来，再等一分钟。",
            'join' => "§#ffd166早上好！{name} 正在醒来。\n§f请一分钟后再加入。",
        ],
        'third' => [
            'list' => "§a§l{name}\n§f正在加载世界。",
            'join' => "§a世界仍在加载。\n§f不会太久。",
        ],
    ],
    'work' => [
        'first' => [
            'list' => "§f§l{name}\n§6正在维护。[[ §7{reason}。]][[ §a{next_start} 恢复。]]",
            'join' => "§6{name} 正在停机维护。[[\n§f{reason}]][[\n§a{next_start} 恢复。]]",
        ],
        'second' => [
            'list' => "§#ff9e64§l{name}\n§#c0caf5正在打造新内容。",
            'join' => "§#ff9e64这里正在打造新内容。[[\n§f{next_start} 开放。]]",
        ],
        'third' => [
            'list' => "§b§l{name}\n§f正在更新，感谢等待。",
            'join' => "§b我们正在更新 {name}。\n§f感谢等待。",
        ],
    ],
    'installing' => [
        'first' => [
            'list' => "§f§l{name}\n§b正在配置，请稍后再来。",
            'join' => "§b{name} 正在配置。\n§7请几分钟后再来。",
        ],
        'second' => [
            'list' => "§#9ece6a§l{name}\n§f全新开始，即将就绪。",
            'join' => "§#9ece6a{name} 全新开始。\n§f即将就绪。",
        ],
    ],
    'suspended' => [
        'first' => [
            'list' => "§f§l{name}\n§7暂时不可用。",
            'join' => '§f{name} §7暂时不可用。',
        ],
        'second' => [
            'list' => "§#a9b1d6§l{name}\n§8休息中。",
            'join' => "§#a9b1d6{name} 休息中。\n§7如果这是你的服务器，请登录面板。",
        ],
    ],
    'waking' => "§a来得正好，{player}！{name} 正在为你启动。\n§7请一分钟后再加入。",
];
