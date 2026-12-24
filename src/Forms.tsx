import { Label, Select, Switch, type FormExtension } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { api } from './api';
import { Steps } from './Setup';
import { useWords } from './words';

/** On the page of an egg. */
export const EggUse: FormExtension<{ use: string | null }, 'admin.egg'> = ({ field }) => {
    const { t } = useWords();
    const one = field('use');
    return (
        <div className='motdx-field'>
            <Label htmlFor={one.id}>{t('egg')}</Label>
            <Select id={one.id} value={one.value ?? 'auto'} options={(['auto', 'yes', 'no'] as const).map((value) => ({ value, label: t(`egg_${value}`) }))} hasError={!!one.error} aria-describedby={`${one.id}-help`} onChange={(value) => one.setValue(value === 'auto' ? null : String(value))} />
            <p id={`${one.id}-help`} className={one.error ? 'input-help error' : 'input-help'}>
                {one.error ?? t('egg_about')}
            </p>
        </div>
    );
};

/** On the page of a node. */
export const NodeOff: FormExtension<{ off: boolean | null }, 'admin.node'> = ({ field, resource }) => {
    const { t } = useWords();
    const one = field('off');
    return (
        <div className='motdx-field'>
            <Switch id={one.id} checked={!!one.value} label={t('node_off')} description={one.error ?? t('node_off_about')} onChange={(off) => one.setValue(off || null)} />
            {resource && !one.value && <Here node={resource.attributes.id} />}
        </div>
    );
};

/** Are there ports for this on the machine? The owner finds out here, and not from the first person whose server gets none. */
function Here({ node }: { node: number }) {
    const { t } = useWords();
    const { data, isFetching, refetch } = useQuery({ queryKey: ['motd', 'node', node], queryFn: () => api.node(node), staleTime: 0 });
    if (!data || data.why) return null;
    return (
        <>
            {data.all !== null && <p className='motdx-help'>{t('setup.used', { range: `\u2066${data.now}\u2069`, used: data.used, all: data.all })}</p>}
            {data.setup && <Steps setup={data.setup} busy={isFetching} again={() => void refetch()} />}
        </>
    );
}
