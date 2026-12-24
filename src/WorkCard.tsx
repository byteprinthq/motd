import { useId, useState } from 'react';
import { Button, Card, Input, Switch, toast } from '@pterodactyl/sdk';
import { useSend } from './send';
import { api, type Page, type Work } from './api';
import { soon, When } from './When';
import { useWords } from './words';
import { LONGEST } from './writing';

/** To the minute; the panel writes the same time in another way. */
const minute = (time: string | null) => (time ? Math.floor(new Date(time).getTime() / 60_000) : 0);

export function WorkCard({ server, page, fresh }: { server: string; page: Page; fresh: (page: Page) => void }) {
    const { t, problem } = useWords();
    const id = useId();
    const [draft, setDraft] = useState<Work>(page.work);
    const save = useSend({
        mutationFn: (work: Work) => api.work(server, work),
        onSuccess: (next) => {
            setDraft(next.work);
            fresh(next);
            if (!next.problem) toast.success(t('saved'));
        },
        onError: (error) => toast.error(problem(error)),
    });
    const closed = !page.can.change || !page.may.includes('work') || save.isPending;
    const changed = draft.reason !== page.work.reason || minute(draft.until) !== minute(page.work.until);
    // A time that is over, or a reason that is too long, is not sent and not left out silently either.
    const past = draft.until !== null && new Date(draft.until) <= new Date();
    const size = [...draft.reason].length;
    const send = (work: Work) => !(work.on && past) && size <= LONGEST.reason && save.mutate({ ...work, until: past ? null : work.until });

    return (
        <Card className='motdx-card'>
            <Switch checked={save.isPending ? (save.variables?.on ?? false) : page.work.on} disabled={closed} label={t('work.title')} description={t('work.about')} controlPosition='end' onChange={(on) => send({ ...draft, on })} />
            <form className='motdx-two motdx-works' onSubmit={(event) => { event.preventDefault(); send({ ...draft, on: page.work.on }); }}>
                <div>
                    <label className='motdx-name' htmlFor={`${id}-reason`}>{t('work.reason')}</label>
                    <Input id={`${id}-reason`} dir='auto' placeholder={t('work.reason_hint')} value={draft.reason} disabled={closed} aria-invalid={size > LONGEST.reason} aria-describedby={`${id}-reason-help`} onChange={(event) => setDraft({ ...draft, reason: event.currentTarget.value })} />
                    <p id={`${id}-reason-help`} className='motdx-help motdx-wrong'>{size > LONGEST.reason && t('fault.long', { most: LONGEST.reason, now: size })}</p>
                </div>
                <div>
                    <span className='motdx-name'>{t('work.until')}</span>
                    {draft.until === null ? (
                        <Button.Text type='button' className='motdx-tall' disabled={closed} onClick={() => setDraft({ ...draft, until: soon() })}>
                            {t('date.set')}
                        </Button.Text>
                    ) : (
                        <>
                            <When id={`${id}-until`} value={draft.until} disabled={closed} onChange={(until) => setDraft({ ...draft, until })} />
                            <p className={past ? 'motdx-help motdx-wrong' : 'motdx-help'}>{past ? t('date.past') : t('work.until_about', { zone: Intl.DateTimeFormat().resolvedOptions().timeZone.replaceAll('_', ' ') })}</p>
                            {!closed && (
                                <button type='button' className='motdx-link' onClick={() => setDraft({ ...draft, until: null })}>
                                    {t('date.clear')}
                                </button>
                            )}
                        </>
                    )}
                </div>
                {changed && !closed && (
                    <div className='motdx-buttons'>
                        <Button type='submit'>{t('save')}</Button>
                    </div>
                )}
            </form>
        </Card>
    );
}
