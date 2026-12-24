import { useId, useRef, useState } from 'react';
import { Button, Input, Select, Switch, TextArea, toast } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useSend } from './send';
import { api, LANGUAGES, STATES, wakes, type Look, type Page, type State } from './api';
import { Coloured, Preview } from './Preview';
import { Writer } from './Writer';
import { faults, type Fault } from './faults';
import { fill, isLong, plain, tidy } from './writing';
import { useWords } from './words';

interface Props {
    server: string;
    page: Page;
    state: State;
    look: Look;
    go: (state: State) => void;
    change: (part: Partial<Look>) => void;
    /** Pictures are saved at once: the answer brings the page of the server along. */
    fresh: (page: Page, state: State | 'all') => void;
}

/** What people read in each state, and beside it how it looks. */
export function Texts({ server, page, state, look, go, change, fresh }: Props) {
    const { t } = useWords();
    const { usual } = page.texts[state];
    const mine = page.language in LANGUAGES ? page.language : page.language === 'zh' ? 'zh-Hans' : 'en';
    const [language, setLanguage] = useState(mine);
    // The game does not say what a player reads, so the texts can be taken in any of them.
    const other = useQuery({ queryKey: ['motd', 'ready', language], queryFn: () => api.ready(server, language), enabled: language !== mine, staleTime: Infinity });
    const ready = (language !== mine && other.data?.[state]) || page.texts[state].ready;
    const wrong = faults(look);
    const say = (fault?: Fault) => (fault ? t(...fault) : null);
    const may = (part: Page['may'][number]) => page.can.change && page.may.includes(part);
    const write = (key: 'list' | 'join') => (value: string) => keep(key, value === tidy(usual[key]) || value === usual[key] ? null : value);
    // The default text invites nobody.
    const keep = (key: 'list' | 'join', value: string | null) => change({ [key]: value, ...(key === 'list' && value === null ? { invites: false } : {}) });
    const list = look.list ?? usual.list;
    const join = look.join ?? usual.join;
    const back = (key: 'list' | 'join') =>
        look[key] === null ? (
            <p>{t('usual')}</p>
        ) : (
            may('texts') && (
                <button type='button' className='motdx-link' onClick={() => keep(key, null)}>
                    {t('to_usual')}
                </button>
            )
        );

    return (
        <section className='motdx-states'>
            <div className='motdx-tabs' role='tablist' aria-label={t('states')}>
                {STATES.map((one) => (
                    <button
                        key={one}
                        id={`motdx-tab-${one}`}
                        type='button'
                        role='tab'
                        aria-selected={one === state}
                        aria-controls='motdx-state'
                        tabIndex={one === state ? 0 : -1}
                        className='motdx-tab'
                        onClick={() => go(one)}
                        onKeyDown={(event) => {
                            const rtl = getComputedStyle(event.currentTarget).direction === 'rtl' ? -1 : 1;
                            const step = event.key === 'ArrowRight' ? rtl : event.key === 'ArrowLeft' ? -rtl : 0;
                            if (!step) return;
                            event.preventDefault();
                            const next = STATES[(STATES.indexOf(one) + step + STATES.length) % STATES.length]!;
                            go(next);
                            document.getElementById(`motdx-tab-${next}`)?.focus();
                        }}
                    >
                        {t(`state.${one}`)}
                        {page.now === one && <span className='motdx-now'>{t('now')}</span>}
                    </button>
                ))}
            </div>
            <div id='motdx-state' role='tabpanel' aria-labelledby={`motdx-tab-${state}`} className='motdx-state'>
                <Preview page={page} state={state} look={look} />
                <div className='motdx-editor'>
                    {may('texts') && (
                        <div className='motdx-ready'>
                            <h3 className='motdx-sub'>{t('ready')}</h3>
                            <div className='motdx-short'>
                                <label className='motdx-name' htmlFor='motdx-language'>
                                    {t('ready_language')}
                                </label>
                                <Select id='motdx-language' value={language} options={Object.entries(LANGUAGES).map(([value, label]) => ({ value, label }))} onChange={(value) => setLanguage(String(value))} />
                            </div>
                            <ul>
                                {ready.filter((one) => !one.invites || page.plan.wake).map((one, n) => {
                                    const text = fill(one.list, page.values);
                                    const taken = tidy(list) === tidy(one.list) && tidy(join) === tidy(one.join);
                                    return (
                                        <li key={n}>
                                            <button type='button' aria-pressed={taken} aria-label={t('take', { text: plain(text) })} onClick={() => change({ list: one.list === usual.list ? null : one.list, invites: one.invites, join: one.join === usual.join ? null : one.join })}>
                                                <Coloured text={text} most={2} usual='#aaaaaa' />
                                            </button>
                                            {one.invites && (page.closed || page.wake.who === 'whitelist') && (
                                                <p className='motdx-help'>
                                                    {page.closed ? `${t(`closed.${page.closed}`)} ${t('case.list')}` : t('invites_some')}{' '}
                                                    {!wakes(page) && page.plan.wake && (
                                                        <button type='button' className='motdx-link' onClick={toWaking}>
                                                            {t('invites_link')}
                                                        </button>
                                                    )}
                                                </p>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        </div>
                    )}
                    <Writer
                        id='motdx-list'
                        label={t('list')}
                        rows={2}
                        value={list}
                        disabled={!may('texts')}
                        values={['name', 'next_start', 'reason']}
                        wrong={say(wrong.list)}
                        help={
                            <>
                                {back('list')}
                                {isLong(fill(list, page.values)) && <p>{t('long')}</p>}
                            </>
                        }
                        change={write('list')}
                    />
                    {state === 'off' && look.list !== null && (page.plan.wake || look.invites) && <Switch checked={look.invites} disabled={!may('texts')} label={t('invites')} description={t('invites_about')} controlPosition='end' onChange={(invites) => change({ invites })} />}
                    <Writer id='motdx-join' label={t('join')} rows={3} value={join} disabled={!may('texts')} wrong={say(wrong.join)} help={back('join')} change={write('join')} />
                    {may('texts') && (
                        <div className='motdx-help'>
                            <p>{t('parts')}</p>
                            <p>{page.others.automation ? t('next_known_rule', { name: page.others.automation }) : t('next_known')}</p>
                        </div>
                    )}
                    <More server={server} page={page} state={state} look={look} may={may} change={change} fresh={fresh} />
                </div>
            </div>
        </section>
    );
}

function toWaking() {
    const title = document.getElementById('motdx-wake');
    title?.scrollIntoView({ block: 'center' });
    title?.focus({ preventScroll: true });
}

function More({ server, page, state, look, may, change, fresh }: Omit<Props, 'go'> & { may: (part: Page['may'][number]) => boolean }) {
    const { t, problem } = useWords();
    const wrong = faults(look);
    const id = useId();
    const pick = useRef<HTMLInputElement>(null);
    const target = useRef<State | 'all'>(state);
    const send = useSend({
        mutationFn: (file: File) => api.picture(server, target.current, file),
        onSuccess: (next) => {
            fresh(next, target.current);
            toast.success(t('saved'));
        },
        onError: (error) => toast.error(problem(error)),
    });
    const choose = (what: State | 'all') => {
        target.current = what;
        pick.current?.click();
    };
    const number = (key: 'online' | 'max', part: 'numbers') => (
        <div>
            <label className='motdx-name' htmlFor={`${id}-${key}`}>
                {t(key)}
            </label>
            <Input id={`${id}-${key}`} inputMode='numeric' autoComplete='off' value={look[key]} disabled={!may(part)} aria-invalid={!!wrong[key]} aria-describedby={`${id}-${key}-help`} onChange={(event) => change({ [key]: event.currentTarget.value })} />
            <p id={`${id}-${key}-help`} className='motdx-help motdx-wrong'>
                {wrong[key] && t(...wrong[key])}
            </p>
        </div>
    );

    return (
        <details className='motdx-more'>
            <summary>{t('more')}</summary>
            <div className='motdx-more-in'>
                <div>
                    <label className='motdx-name' htmlFor={`${id}-icon`}>
                        {t('icon')}
                    </label>
                    <Select
                        id={`${id}-icon`}
                        value={look.icon}
                        disabled={!may('icon')}
                        options={(['server', 'own', 'none'] as const).filter((value) => value !== 'own' || page.plan.icon || page.states[state].icon === 'own' || look.icon === 'own').map((value) => ({ value, label: t(`icon_${value}`) }))}
                        onChange={(value) => (value === 'own' && !page.pictures[state] ? choose(state) : change({ icon: value as Look['icon'] }))}
                    />
                    {look.icon === 'server' && !page.pictures.server && <p className='motdx-help'>{t('icon_missing')}</p>}
                    {may('icon') && page.plan.icon && (
                        <>
                            <input ref={pick} type='file' accept='image/png,image/jpeg,image/webp,image/gif' hidden onChange={(event) => { const file = event.currentTarget.files?.[0]; event.currentTarget.value = ''; if (file) file.size > 4 * 1024 * 1024 ? toast.error(t('stops.file_size')) : send.mutate(file); }} />
                            <div className='motdx-buttons'>
                                <Button.Text disabled={send.isPending} onClick={() => choose(state)}>
                                    {t('icon_choose')}
                                </Button.Text>
                                <button type='button' className='motdx-link' disabled={send.isPending} onClick={() => choose('all')}>
                                    {t('icon_all')}
                                </button>
                            </div>
                            <p className='motdx-help'>{t('icon_about')}</p>
                        </>
                    )}
                </div>
                <div className='motdx-two'>
                    {number('online', 'numbers')}
                    {number('max', 'numbers')}
                </div>
                <div>
                    <label className='motdx-name' htmlFor={`${id}-version`}>
                        {t('version')}
                    </label>
                    <Input id={`${id}-version`} dir='auto' value={look.version} disabled={!may('version')} aria-describedby={`${id}-version-help`} onChange={(event) => change({ version: event.currentTarget.value })} />
                    <p id={`${id}-version-help`} className={wrong.version ? 'motdx-help motdx-wrong' : 'motdx-help'}>
                        {wrong.version ? t(...wrong.version) : t('version_about')}
                    </p>
                </div>
                <div>
                    <label className='motdx-name' htmlFor={`${id}-hover`}>
                        {t('hover')}
                    </label>
                    <TextArea id={`${id}-hover`} dir='auto' rows={3} value={look.hover.join('\n')} disabled={!may('hover')} aria-describedby={`${id}-hover-help`} onChange={(event) => change({ hover: event.currentTarget.value === '' ? [] : event.currentTarget.value.replace(/\r/g, '').split('\n') })} />
                    <p id={`${id}-hover-help`} className={wrong.hover ? 'motdx-help motdx-wrong' : 'motdx-help'}>
                        {wrong.hover ? t(...wrong.hover) : t('hover_about')}
                    </p>
                </div>
            </div>
        </details>
    );
}
