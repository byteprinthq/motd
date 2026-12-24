import { Button, CopyOnClick, PanelLink } from '@pterodactyl/sdk';
import type { Setup } from './api';
import { useWords } from './words';

/** What the owner of the panel does on the machine, step by step. The panel cannot do it: that file belongs to root there. */
export function Steps({ setup, busy, again }: { setup: Setup; busy: boolean; again: () => void }) {
    const { t, dir } = useWords();
    const copy = (text: string) => (
        <CopyOnClick text={text}>
            <button type='button' className='motdx-copy motdx-code' aria-label={`${t('copy')} ${text}`}>
                <bdi dir='ltr'>{text}</bdi>
                <span>{t('copy')}</span>
            </button>
        </CopyOnClick>
    );
    const full = setup.word === 'no_port';
    const name = `\u2068${setup.node}\u2069`;
    return (
        <div className='motdx-setup' dir={dir}>
            <h2 className='motdx-title'>{t(full ? 'setup.full' : 'setup.none', { node: name })}</h2>
            <p className='motdx-help'>{t('setup.about')}</p>
            {setup.page ? (
                <ol>
                    <li>
                        <p>{t('setup.page', { title: setup.page.title, ports: setup.page.ports, node: name })}</p>
                        <p>
                            <PanelLink className='motdx-link' destination={{ extension: 'node', screen: 'nodes' }}>
                                {t('open', { name: setup.page.title })}
                            </PanelLink>
                        </p>
                    </li>
                    <li>
                        <p>{t('setup.command')}</p>
                    </li>
                    <li>
                        <p>{t('setup.firewall_named')}</p>
                    </li>
                </ol>
            ) : (
                <ol>
                    <li>
                        <p>{t('setup.file')}</p>
                        {copy(setup.file)}
                    </li>
                    <li>
                        <p>{full ? t('setup.larger', { now: `\u2066${setup.now}\u2069` }) : t('setup.line')}</p>
                        {copy(setup.line)}
                        <p className='motdx-help'>{t('setup.range')}</p>
                    </li>
                    <li>
                        <p>{t('setup.firewall')}</p>
                    </li>
                    <li>
                        <p>{t('setup.restart')}</p>
                        {copy(setup.restart)}
                    </li>
                </ol>
            )}
            <Button.Text type='button' disabled={busy} onClick={again}>
                {t('setup.look')}
            </Button.Text>
        </div>
    );
}
