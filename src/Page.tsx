import { useState } from 'react';
import { Alert, Button, Card, PageHeading, PanelLink, Select, ServerContentBlock, Spinner, toast, useCurrentServerRequired, useNavigationBlocker } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useSend } from './send';
import { api, PARTS, STATES, type Draft, type Look, type Page as Data, type State } from './api';
import { DoorCard } from './DoorCard';
import { Steps } from './Setup';
import { Texts } from './Texts';
import { WakeCard } from './WakeCard';
import { WorkCard } from './WorkCard';
import { faults } from './faults';
import { useWords } from './words';

export default function Page() {
    const { uuid, identifier } = useCurrentServerRequired().attributes;
    const { t, silent, dir, problem } = useWords();
    const { data, error, refetch } = useQuery({ queryKey: ['motd', uuid], queryFn: () => api.page(uuid), refetchOnWindowFocus: false });

    // No words yet: nothing is drawn rather than the names of the words.
    if (silent)
        return (
            <ServerContentBlock title=''>
                <Spinner centered />
            </ServerContentBlock>
        );

    return (
        <ServerContentBlock title={t('title')}>
            <div className='motdx-page' dir={dir}>
                <PageHeading title={t('title')} description={t('about')} />
                {data ? (
                    data.wants || data.on ? (
                        <Sheet key={uuid} server={uuid} identifier={identifier} page={data} />
                    ) : (
                        <Card className='motdx-card'>
                            <p>{t('not_here')}</p>
                        </Card>
                    )
                ) : error ? (
                    <Card className='motdx-card'>
                        <p>{problem(error)}</p>
                        <div className='motdx-buttons'>
                            <Button onClick={() => void refetch()}>{t('again')}</Button>
                        </div>
                    </Card>
                ) : (
                    <Spinner centered />
                )}
            </div>
        </ServerContentBlock>
    );
}

const draftOf = ({ zone, real, states }: Data): Draft => ({ zone, real, states });
const numbers = (draft: Draft): Draft => ({ ...draft, states: Object.fromEntries(STATES.map((one) => [one, { ...draft.states[one], online: Number(draft.states[one].online), max: Number(draft.states[one].max) }])) as Draft['states'] });
const zones = (chosen: string) => [...new Set([chosen, 'UTC', ...Intl.supportedValuesOf('timeZone')])];

function Sheet({ server, identifier, page }: { server: string; identifier: string; page: Data }) {
    const { t, locale, problem } = useWords();
    const client = useQueryClient();
    const [draft, setDraft] = useState(() => draftOf(page));
    const { data: { now, closed, mute } = page } = useQuery({ queryKey: ['motd', server, 'now'], queryFn: () => api.now(server), refetchInterval: 10_000 });
    const [state, setState] = useState<State>(() => STATES.find((one) => one === page.now) ?? (page.work.on ? 'work' : 'off'));
    const fresh = (next: Data) => {
        client.setQueryData(['motd', server], next);
        client.setQueryData(['motd', server, 'now'], { now: next.now, closed: next.closed, mute: next.mute });
    };
    const change = (part: Partial<Look>) => setDraft((old) => ({ ...old, states: { ...old.states, [state]: { ...old.states[state], ...part } } }));
    const save = useSend({
        mutationFn: () => api.texts(server, numbers(draft)),
        onSuccess: (next) => {
            setDraft(draftOf(next));
            fresh(next);
            // Saved, but the node does not have it: the page says so above.
            if (!next.problem || next.setup) toast.success(t('saved'));
        },
        onError: (error) => toast.error(problem(error)),
    });
    const again = useSend({ mutationFn: () => api.turn(server, true), onSuccess: fresh, onError: (error) => toast.error(problem(error)) });
    const look = useSend({ mutationFn: () => api.page(server), onSuccess: fresh, onError: (error) => toast.error(problem(error)) });
    const changed = JSON.stringify(draft) !== JSON.stringify(draftOf(page));
    useNavigationBlocker(changed, { message: t('leave') });
    const wrong = STATES.find((one) => Object.keys(faults(draft.states[one])).length > 0);
    const locked = PARTS.filter((one) => one !== 'real' && !page.may.includes(one));
    const live = { ...page, now, closed, mute };

    return (
        <>
            {!page.can.change && !page.can.wake && <p className='motdx-help'>{t('only_look')}</p>}
            {page.can.change && locked.length > 0 && <p className='motdx-help'>{t('some_locked', { parts: new Intl.ListFormat(locale, { type: 'conjunction' }).format(locked.map((one) => t(`part.${one}`))) })}</p>}
            {page.setup && (
                <Card className='motdx-card'>
                    <Steps setup={page.setup} busy={look.isPending} again={() => look.mutate()} />
                </Card>
            )}
            {page.problem && !page.setup && (
                <Alert type='warning'>
                    <div className='motdx-buttons' role='status'>
                        <span>{page.problem}</span>
                        {page.on && !page.address && page.can.change && (
                            <Button.Text disabled={again.isPending} onClick={() => again.mutate()}>
                                {t('again')}
                            </Button.Text>
                        )}
                    </div>
                </Alert>
            )}
            {mute ? (
                <Alert type='warning'>
                    <p role='status'>{t(`mute.${page.real ? 'real' : 'plain'}`, { setting: t('door.real') })}</p>
                </Alert>
            ) : (
                (now === 'running' || now === 'unknown') && <p className='motdx-help'>{t(`now_${now}`)}</p>
            )}
            {page.others.config && (
                <p className='motdx-help'>
                    {t('running', { name: page.others.config })}{' '}
                    <PanelLink className='motdx-link' destination={{ extension: 'config', screen: 'main', params: { id: identifier } }}>
                        {t('open', { name: page.others.config })}
                    </PanelLink>
                </p>
            )}
            <DoorCard server={server} page={page} real={draft.real} setReal={(real) => setDraft({ ...draft, real })} fresh={fresh} />
            <Texts
                server={server}
                page={live}
                state={state}
                look={draft.states[state]}
                go={setState}
                change={change}
                fresh={(next, target) => {
                    fresh(next);
                    // The new picture is chosen already; texts that are not saved yet stay as they are.
                    setDraft((old) => ({ ...old, states: Object.fromEntries(STATES.map((one) => [one, target === 'all' || target === one ? { ...old.states[one], icon: 'own' } : old.states[one]])) as Draft['states'] }));
                }}
            />
            <div className='motdx-short'>
                <label className='motdx-name' htmlFor='motdx-zone'>
                    {t('zone')}
                </label>
                <Select id='motdx-zone' value={draft.zone} disabled={!page.can.change} options={zones(draft.zone).map((zone) => ({ value: zone, label: zone.replaceAll('_', ' ') }))} onChange={(zone) => setDraft({ ...draft, zone: String(zone) })} />
            </div>
            <WorkCard server={server} page={page} fresh={fresh} />
            {page.plan.wake && <WakeCard server={server} identifier={identifier} page={page} fresh={fresh} />}
            {changed && (
                <div className='motdx-bar' role='region' aria-label={t('unsaved')}>
                    <p>{t('unsaved')}</p>
                    <div className='motdx-buttons'>
                        <Button.Text disabled={save.isPending} onClick={() => setDraft(draftOf(page))}>
                            {t('discard')}
                        </Button.Text>
                        <Button disabled={save.isPending} onClick={() => (wrong ? (setState(wrong), toast.error(t('fault.first', { state: t(`state.${wrong}`) }))) : save.mutate())}>
                            {t('save')}
                        </Button>
                    </div>
                </div>
            )}
        </>
    );
}
