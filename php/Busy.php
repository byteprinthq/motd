<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Server;

/** Is something else done to this server right now? Then it is neither stopped nor started from here. */
final class Busy
{
    /** Extensions that work on the files of a server or stop and start it, their table, and how it names the server. Each has a column "status". */
    private const array WORK = [
        'worlds' => ['worldx_jobs', 'server_id'], 'versions' => ['versions_changes', 'server_id'], 'rusttools' => ['rusttools_wipes', 'server_id'],
        'market' => ['market_changes', 'server_id'], 'importer' => ['impo_imports', 'server_id'], 'backups-plus' => ['bakplus_runs', 'uuid'],
    ];

    /** Longer than this nothing takes; the row was left behind. */
    private const int HOURS = 24;

    public static function with(Server $server): bool
    {
        $since = now()->subHours(self::HOURS);

        return Backup::query()->where('server_id', $server->id)->whereNull('completed_at')->where('created_at', '>', $since)->exists()
            || Schedule::query()->where('server_id', $server->id)->where('is_processing', true)->where('updated_at', '>', $since)->exists()
            || self::extension($server);
    }

    private static function extension(Server $server): bool
    {
        foreach (self::WORK as [$table, $by]) {
            if (Schema::hasTable($table) && DB::table($table)->where($by, $by === 'uuid' ? $server->uuid : $server->id)->whereIn('status', ['running', 'waiting'])->where('updated_at', '>', now()->subHours(self::HOURS))->exists()) {
                return true;
            }
        }

        return false;
    }
}
