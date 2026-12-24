<?php

declare(strict_types=1);

namespace ServerList;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Pterodactyl\Models\Schedule;
use Throwable;

/** When the server starts next, as far as somebody planned it. */
final class Next
{
    public static function start(Sheet $sheet): ?CarbonImmutable
    {
        $work = $sheet->work();
        if ($work['on']) {
            $until = $work['until'] === null ? null : CarbonImmutable::parse($work['until']);

            return $until?->isFuture() ? $until : null;
        }
        $times = array_filter([self::ofSchedules($sheet), self::ofRules($sheet)]);

        return $times === [] ? null : min($times);
    }

    private static function ofSchedules(Sheet $sheet): ?CarbonImmutable
    {
        $time = Schedule::query()->where('server_id', $sheet->server->id)->where('is_active', true)->where('only_when_online', false)->where('next_run_at', '>', now())
            ->whereHas('tasks', fn (Builder $tasks) => $tasks->where('action', 'power')->whereIn('payload', ['start', 'restart']))->min('next_run_at');

        return $time === null ? null : CarbonImmutable::parse($time);
    }

    /** Rules of the extension Automation that start at a time. Its restart leaves a server that is off alone, so it promises nothing. */
    private static function ofRules(Sheet $sheet): ?CarbonImmutable
    {
        if (! Owner::has('automation') || ! class_exists(\Automation\Rule::class)) {
            return null;
        }
        try {
            foreach (\Automation\Rule::query()->where('server_id', $sheet->server->id)->where('on', true)->where('kind', 'time')->where('next_at', '>', now())->orderBy('next_at')->get() as $rule) {
                if (self::starts($rule->steps)) {
                    return CarbonImmutable::parse($rule->next_at);
                }
            }
        } catch (Throwable) {
            // Another version of that extension. Then there is no time from there.
        }

        return null;
    }

    /** @param list<array<string, mixed>> $steps */
    public static function starts(array $steps): bool
    {
        return in_array('start', array_column($steps, 'type'), true);
    }
}
