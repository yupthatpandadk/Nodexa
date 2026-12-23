import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faShoppingBag } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import { Btn, Empty, Muted, Page, PageHeader, RowCard, SectionCard } from '@/components/server/v3ui';
import { getScripts, installScript, removeScript, StoreScript } from '@/api/server/nodexa';
import { FlashNotice, Mono, Tag, useFlash, useServerUuid } from './shared';

export default () => {
    const uuid = useServerUuid();
    const [scripts, setScripts] = useState<StoreScript[] | null>(null);
    const { flash, busy, run } = useFlash();

    useEffect(() => {
        run('load', () => getScripts(uuid)).then((s) => s && setScripts(s));
    }, [uuid]);

    const install = (s: StoreScript) =>
        run(
            `install-${s.id}`,
            () => installScript(uuid, s.id),
            (r) => r.message
        ).then((r) => r && setScripts(r.scripts));

    const remove = (s: StoreScript) => {
        if (!window.confirm(`Fjern ${s.name} fra serveren? Filerne i mappen slettes.`)) return;
        run(
            `remove-${s.id}`,
            () => removeScript(uuid, s.id),
            () => `${s.name} er fjernet.`
        ).then((r) => r && setScripts(r));
    };

    const owned = (scripts || []).filter((s) => s.owned);
    const forSale = (scripts || []).filter((s) => !s.owned);

    const card = (s: StoreScript) => (
        <RowCard key={s.id}>
            <div style={{ minWidth: 0 }}>
                <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                    <strong>{s.name}</strong>
                    <Tag>v{s.version}</Tag>
                    {s.free && <Tag $tone={'good'}>Gratis</Tag>}
                    {s.installed && (
                        <Tag $tone={s.update ? 'warn' : 'good'}>
                            {s.update ? `Installeret v${s.installed}` : 'Installeret'}
                        </Tag>
                    )}
                </div>
                {s.description && <Muted style={{ margin: '4px 0 0', whiteSpace: 'pre-line' }}>{s.description}</Muted>}
                {s.installed && (
                    <Muted style={{ margin: '4px 0 0' }}>
                        Mappe: <Mono>resources/[scripts]/{s.slug}</Mono>
                    </Muted>
                )}
            </div>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', justifyContent: 'flex-end' }}>
                {s.owned ? (
                    <Can action={['file.create', 'file.update']}>
                        <Btn $variant={'primary'} disabled={!!busy} onClick={() => install(s)}>
                            {busy === `install-${s.id}`
                                ? 'Installerer…'
                                : s.update
                                ? 'Opdater'
                                : s.installed
                                ? 'Geninstaller'
                                : 'Installer'}
                        </Btn>
                        {s.installed && (
                            <Btn $variant={'danger'} disabled={!!busy} onClick={() => remove(s)}>
                                Fjern
                            </Btn>
                        )}
                    </Can>
                ) : s.buy_url ? (
                    <a href={s.buy_url} target={'_blank'} rel={'noopener noreferrer'}>
                        <Btn as={'span'} $variant={'primary'}>
                            Køb
                        </Btn>
                    </a>
                ) : (
                    <Tag>Kontakt os for at købe</Tag>
                )}
            </div>
        </RowCard>
    );

    return (
        <ServerContentBlock title={'Scripts'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faShoppingBag} />}
                    title={'Script Store'}
                    subtitle={
                        'Vores egne FiveM-scripts. Installer dem, du har købt, direkte på serveren, og få opdateringer her.'
                    }
                />
                <FlashNotice flash={flash} />
                {scripts === null ? (
                    <Spinner centered />
                ) : (
                    <>
                        <SectionCard icon={<FontAwesomeIcon icon={faShoppingBag} />} title={'Dine scripts'}>
                            {owned.length ? (
                                <div style={{ display: 'grid', gap: 10 }}>{owned.map(card)}</div>
                            ) : (
                                <Empty>Du har ingen scripts endnu.</Empty>
                            )}
                        </SectionCard>
                        {forSale.length > 0 && (
                            <SectionCard icon={<FontAwesomeIcon icon={faShoppingBag} />} title={'Kan købes'}>
                                <div style={{ display: 'grid', gap: 10 }}>{forSale.map(card)}</div>
                            </SectionCard>
                        )}
                    </>
                )}
            </Page>
        </ServerContentBlock>
    );
};
