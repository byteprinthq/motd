<?php

declare(strict_types=1);

namespace ServerList;

use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Throwable;

/** The picture beside a server: 64 by 64, PNG, 16 KB at most, because the whole answer has a limit in the game. */
final class Picture
{
    private const int SIDE = 64;

    private const int BYTES = 16 * 1024;

    private const int WIDEST = 3000;

    private const string FILE = 'server-icon.png';

    /** Of any picture, cut from the middle and drawn anew, so that nothing else of the file is left. */
    public static function of(string $bytes): string
    {
        $facts = @getimagesizefromstring($bytes);
        if ($facts === false || ! in_array($facts[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
            throw new Refused('picture');
        }
        [$wide, $high] = $facts;
        if ($wide < 1 || $high < 1 || $wide > self::WIDEST || $high > self::WIDEST) {
            throw new Refused('picture_size');
        }
        $from = @imagecreatefromstring($bytes);
        if ($from === false) {
            throw new Refused('picture');
        }
        imagepalettetotruecolor($from);
        $side = min($wide, $high);
        $to = imagecreatetruecolor(self::SIDE, self::SIDE);
        imagealphablending($to, false);
        imagesavealpha($to, true);
        imagefill($to, 0, 0, (int) imagecolorallocatealpha($to, 0, 0, 0, 127));
        imagecopyresampled($to, $from, 0, 0, intdiv($wide - $side, 2), intdiv($high - $side, 2), self::SIDE, self::SIDE, $side, $side);
        $made = self::png($to);
        if (strlen($made) > self::BYTES) {
            // 256 colours: a photo then takes less than 6 KB.
            imagetruecolortopalette($to, false, 255);
            $made = self::png($to);
        }

        return base64_encode($made);
    }

    /** The icon the running server shows, or null. Only asked for when it is there: a question for a missing file is an error on the node. */
    public static function ofServer(Server $server): ?string
    {
        try {
            $files = Daemon::server($server)->files();
            $there = array_filter($files->getDirectory('/'), static fn (array $one): bool => ($one['name'] ?? '') === self::FILE && ($one['file'] ?? false));

            return $there === [] ? null : self::of($files->getContent(self::FILE, 1024 * 1024));
        } catch (Throwable $trouble) {
            // A node that does not answer is not asked again by the schedule for a while.
            Door::silent($server, $trouble);

            return null;
        }
    }

    private static function png(\GdImage $picture): string
    {
        ob_start();
        imagepng($picture, null, 9);

        return (string) ob_get_clean();
    }
}
