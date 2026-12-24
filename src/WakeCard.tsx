import { useState } from 'react';
import { Button, Card, PanelLink, Select, Switch, toast } from '@pterodactyl/sdk';
import { useSend } from './send';
import { api, type Page, type Wake } from './api';
import { Coloured } from './Preview';
import { Writer } from './Writer';
import { fill, lines, LONGEST, tidy } from './writing';
import { minutes, useWords } from './words';

const TIMES = [5, 10, 15, 20, 30, 45, 60, 90, 120, 240];

export function WakeCard({ server, identifier, page, fresh }: { server: string; identifier: string; page: Page; fresh: (page: Page) => void }) {
    const { t, locale, problem } = useWords();
    const from = ({ who, say, sleep, minutes }: Wake): Wake => ({ who, say, sleep, minutes });
    const [draft, setDraft] = useState(() => from(page.wake));
    const change = (part: Partial<Wake>) => setDraft((now) => ({ ...now, ...part }));
    const save = useSend({
        mutationFn: () => api.wake(server, { ...draft, sleep: draft.sleep && draft.who !== 'nobody' }),
        onSuccess: (next) => {
            setDraft(from(next.wake));
            fresh(next);
            if (!next.problem || next.setup) toast.success(t('saved'));
        },
        onError: (error) => toast.error(problem(error)),
    });
    const { limits } = page;
    const mayWake = page.can.wake && page.may.includes('wake');
    const maySleep = page.can.wake && page.can.stop && page.may.includes('sleep');
    const say = draft.say ?? page.wake.usual;
    const size = [...say].length;
    const wrong = lines(say) > 5 ? t('five_lines') : size > LONGEST.join ? t('fault.long', { most: LONGEST.join, now: size }) : null;
    const changed = JSON.stringify(draft) !== JSON.stringify(from(page.wake));
    const times = [...new Set([...TIMES.filter((time) => time >= limits.shortest), limits.shortest, draft.minutes])].sort((a, b) => a - b);
    const choices = (['nobody', 'whitelist', 'everybody'] as const).filter((one) => one !== 'everybody' || limits.everybody || page.wake.who === 'everybody');

    return (
        <Card className='motdx-card'>
            <div>
                <h2 id='motdx-wake' tabIndex={-1} className='motdx-title'>{t('wake.title')}</h2>
                <p className='motdx-help'>{t('wake.about')}</p>
                {!mayWake && <p className='motdx-help'>{page.can.wake ? t('some_locked', { parts: t('part.wake') }) : t('wake.only_look')}</p>}
                {!page.on && <p className='motdx-help'>{t('wake.needs')}</p>}
            </div>
            <div className='motdx-help'>
                <p>{t('wake.cost')}</p>
                <p>{t('wake.limits', { pause: minutes(limits.pause, locale), daily: limits.daily, address: limits.address })}</p>
            </div>
            <div className='motdx-who' role='radiogroup' aria-label={t('wake.who')}>
                {choices.map((one) => (
                    <label key={one} className='motdx-choice' data-on={draft.who === one || undefined} data-off={!mayWake || undefined}>
                        <input type='radio' name='motdx-who' checked={draft.who === one} disabled={!mayWake} onChange={() => change({ who: one })} />
                        <span>
                            {t(`wake.${one}`)}
                            <span className='motdx-help'>{t(one === 'whitelist' ? 'wake.unproven' : `wake.${one}_about`)}</span>
                        </span>
                    </label>
                ))}
            </div>
            {draft.who !== 'nobody' && (
                <div className='motdx-rise'>
                    <Writer
                        id='motdx-say'
                        label={t('wake.say')}
                        rows={3}
                        value={say}
                        disabled={!mayWake}
                        values={['name', 'player']}
                        wrong={wrong}
                        help={
                            draft.say === null ? (
                                <p>{t('usual')}</p>
                            ) : (
                                mayWake && (
                                    <button type='button' className='motdx-link' onClick={() => change({ say: null })}>
                                        {t('to_usual')}
                                    </button>
                                )
                            )
                        }
                        change={(value) => change({ say: value === page.wake.usual || value === tidy(page.wake.usual) ? null : value })}
                    />
                    <div className='motdx-game motdx-joining'>
                        <div>
                            <Coloured text={fill(say, { ...page.values, player: 'Alex' })} most={5} usual='#ffffff' />
                        </div>
                    </div>
                    {page.others.automation ? (
                        <p className='motdx-help'>
                            {t('wake.automation', { name: page.others.automation })}{' '}
                            <PanelLink className='motdx-link' destination={{ extension: 'automation', screen: 'main', params: { id: identifier } }}>
                                {t('open', { name: page.others.automation })}
                            </PanelLink>
                            {page.wake.sleep && <span className='motdx-paused'>{t('wake.paused', { time: minutes(page.wake.minutes, locale), name: page.others.automation })}</span>}
                        </p>
                    ) : (
                        <>
                            <Switch checked={draft.sleep} disabled={!maySleep} label={t('wake.sleep')} description={t('wake.sleep_about')} controlPosition='end' onChange={(sleep) => change({ sleep })} />
                            {page.can.wake && !page.can.stop && <p className='motdx-help'>{t('wake.no_stop')}</p>}
                            {draft.sleep && page.silent && <p className='motdx-help motdx-wrong'>{t('wake.silent')}</p>}
                            {draft.sleep && (
                                <div className='motdx-short'>
                                    <label className='motdx-name' htmlFor='motdx-minutes'>
                                        {t('wake.after')}
                                    </label>
                                    <Select id='motdx-minutes' value={draft.minutes} disabled={!maySleep} options={times.map((time) => ({ value: time, label: minutes(time, locale) }))} onChange={(value) => change({ minutes: Number(value) })} />
                                </div>
                            )}
                        </>
                    )}
                </div>
            )}
            {changed && page.can.wake && (
                <div className='motdx-buttons motdx-rise'>
                    <Button disabled={save.isPending || !!wrong} onClick={() => save.mutate()}>
                        {t('save')}
                    </Button>
                    <Button.Text disabled={save.isPending} onClick={() => setDraft(from(page.wake))}>
                        {t('discard')}
                    </Button.Text>
                </div>
            )}
        </Card>
    );
}
