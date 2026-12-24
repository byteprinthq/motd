import { Select } from '@pterodactyl/sdk';
import { useWords } from './words';

const two = (value: number) => String(value).padStart(2, '0');
const dayOf = (at: Date) => `${at.getFullYear()}-${two(at.getMonth() + 1)}-${two(at.getDate())}`;
const timeOf = (at: Date) => `${two(at.getHours())}:${two(at.getMinutes())}`;
const QUARTERS = Array.from({ length: 96 }, (_, n) => `${two(Math.floor(n / 4))}:${two((n % 4) * 15)}`);

/** The next full hour, an hour from now at least. */
export const soon = () => {
    const at = new Date(Date.now() + 2 * 3_600_000);
    at.setMinutes(0, 0, 0);
    return at.toISOString();
};

/**
 * A time within a year from now, in the zone of this device. Not the field of the browser: that one speaks the language of the
 * browser, not of the panel.
 */
export function When({ id, value, disabled, onChange }: { id: string; value: string; disabled: boolean; onChange: (value: string) => void }) {
    const { t, locale } = useWords();
    const now = new Date(value);
    const today = new Date();
    const [day, time] = [dayOf(now), timeOf(now)];
    const month = day.slice(0, 7);
    const months = Array.from({ length: 12 }, (_, n) => new Date(today.getFullYear(), today.getMonth() + n, 1));
    if (!months.some((one) => dayOf(one).startsWith(month))) months.unshift(new Date(now.getFullYear(), now.getMonth(), 1));
    const length = (of: string) => new Date(Number(of.slice(0, 4)), Number(of.slice(5, 7)), 0).getDate();
    const days = Array.from({ length: length(month) }, (_, n) => `${month}-${two(n + 1)}`).filter((one) => one >= dayOf(today) || one === day);
    const set = (nextDay: string, nextTime: string) => onChange(new Date(`${nextDay}T${nextTime}`).toISOString());

    return (
        <div className='motdx-when' role='group' aria-label={t('work.until')}>
            <div className='motdx-day'>
                <Select id={id} aria-label={t('date.day')} value={day} disabled={disabled} options={days.map((one) => ({ value: one, label: String(Number(one.slice(8))) }))} onChange={(next) => set(String(next), time)} />
            </div>
            <div className='motdx-month'>
                <Select
                    id={`${id}-month`}
                    aria-label={t('date.month')}
                    value={month}
                    disabled={disabled}
                    options={months.map((one) => ({ value: dayOf(one).slice(0, 7), label: new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(one) }))}
                    onChange={(next) => {
                        const to = `${next}-${two(Math.min(Number(day.slice(8)), length(String(next))))}`;
                        set(to < dayOf(today) ? dayOf(today) : to, time);
                    }}
                />
            </div>
            <div className='motdx-clock'>
                <Select id={`${id}-time`} aria-label={t('date.time')} value={time} disabled={disabled} options={[...new Set([...QUARTERS, time])].sort().map((one) => ({ value: one, label: one }))} onChange={(next) => set(day, String(next))} />
            </div>
        </div>
    );
}
