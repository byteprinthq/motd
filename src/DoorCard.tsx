import { useState } from 'react';
import { Button, Card, CopyOnClick, Dialog, Switch, toast } from '@pterodactyl/sdk';
import { useSend } from './send';
import { api, type Page } from './api';
import { useWords } from './words';

/** The switch, and the address people need for it. */
export function DoorCard({ server, page, real, setReal, fresh }: { server: string; page: Page; real: boolean; setReal: (real: boolean) => void; fresh: (page: Page) => void }) {
    const { t, dir, problem } = useWords();
    const [asks, setAsks] = useState(false);
    const turn = useSend({
        mutationFn: (on: boolean) => api.turn(server, on),
        onSuccess: (next) => {
            setAsks(false);
            fresh(next);
        },
        // Switching off has a dialog: the sentence stands there.
        onError: (error, on) => on && toast.error(problem(error)),
    });
    const { address, direct } = page;
    const whole = address ? `${address.host}:${address.port}` : '';
    const old = direct ? `${direct.host}:${direct.port}` : '';
    const isName = address !== null && !/^[\d.]+$|:/.test(address.host);

    return (
        <Card className='motdx-card'>
            <Switch
                checked={turn.isPending ? turn.variables : page.on}
                disabled={turn.isPending || !page.can.change || (!page.on && page.problem !== null)}
                label={t('door.title')}
                description={t(page.on ? 'door.about' : 'door.off')}
                controlPosition='end'
                onChange={(on) => (on ? turn.mutate(true) : (turn.reset(), setAsks(true)))}
            />
            {address && (
                <div className='motdx-address'>
                    <p className='motdx-name'>{t('door.address')}</p>
                    <CopyOnClick text={whole}>
                        <button type='button' className='motdx-copy' aria-label={`${t('copy')} ${whole}`}>
                            <bdi dir='ltr'>{whole}</bdi>
                            <span>{t('copy')}</span>
                        </button>
                    </CopyOnClick>
                    {old && <p className='motdx-help'>{t('door.old', { address: `\u2066${old}\u2069` })}</p>}
                    <details className='motdx-more'>
                        <summary>{t('door.more')}</summary>
                        <div className='motdx-more-in'>
                            <div>
                                <p className='motdx-help'>{t('door.srv')}</p>
                                <pre className='motdx-record' dir='ltr'>{`_minecraft._tcp.play.example.com  SRV  0 5 ${address.port} ${isName ? address.host : address.node}`}</pre>
                            </div>
                            <p className='motdx-help'>{t('door.bans')}</p>
                            <Switch checked={real} disabled={!page.can.change || !page.may.includes('real')} label={t('door.real')} description={t('door.real_about')} controlPosition='end' onChange={setReal} />
                            {page.can.change && !page.may.includes('real') && <p className='motdx-help'>{t('some_locked', { parts: t('part.real') })}</p>}
                        </div>
                    </details>
                </div>
            )}
            <Dialog open={asks} onClose={() => !turn.isPending && setAsks(false)} title={<span className='motdx-heading' dir={dir}>{t('door.stop_title')}</span>}>
                <p className='motdx-dialog' dir={dir}>
                    {t('door.stop', { address: `\u2066${whole}\u2069` })}
                </p>
                {turn.isError && !turn.variables && (
                    <p className='motdx-dialog motdx-wrong' role='alert' dir={dir}>
                        {problem(turn.error)}
                    </p>
                )}
                <Dialog.Footer>
                    <div className='motdx-foot' dir={dir}>
                        <Button.Text disabled={turn.isPending} onClick={() => setAsks(false)}>
                            {t('cancel')}
                        </Button.Text>
                        <Button.Danger disabled={turn.isPending} onClick={() => turn.mutate(false)}>
                            {t('door.stop_yes')}
                        </Button.Danger>
                    </div>
                </Dialog.Footer>
            </Dialog>
        </Card>
    );
}
