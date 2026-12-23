import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faDatabase } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import { Btn, Muted, Notice, Page, PageHeader, SectionCard } from '@/components/server/v3ui';
import { FiveMDatabaseStatus, getFiveMDatabase, setupFiveMDatabase } from '@/api/server/nodexa';
import { Check, FlashNotice, Mono, Row, Tag, useFlash, useServerUuid } from './shared';

export default () => {
    const uuid = useServerUuid();
    const [data, setData] = useState<FiveMDatabaseStatus | null>(null);
    const [oxmysql, setOxmysql] = useState(true);
    const { flash, busy, run } = useFlash();

    useEffect(() => {
        run('load', () => getFiveMDatabase(uuid)).then((d) => d && setData(d));
    }, [uuid]);

    const setup = () =>
        run(
            'setup',
            () => setupFiveMDatabase(uuid, oxmysql),
            (r) => r.message
        ).then((d) => d && setData(d));

    return (
        <ServerContentBlock title={'FiveM-database'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faDatabase} />}
                    title={'Database til FiveM'}
                    subtitle={
                        'Opret en MySQL-database, skriv forbindelsen i server.cfg, og installer oxmysql. Klar til ESX og QBCore.'
                    }
                >
                    {data?.configured && data.database && <Tag $tone={'good'}>Sat op</Tag>}
                </PageHeader>
                <FlashNotice flash={flash} />
                {!data ? (
                    busy === 'load' ? (
                        <Spinner centered />
                    ) : null
                ) : (
                    <SectionCard icon={<FontAwesomeIcon icon={faDatabase} />} title={'Status'}>
                        <div style={{ display: 'grid', gap: 12 }}>
                            <Row>
                                <Tag $tone={data.database ? 'good' : 'mute'}>
                                    {data.database ? `Database: ${data.database.name}` : 'Ingen database'}
                                </Tag>
                                <Tag $tone={data.configured ? 'good' : 'mute'}>
                                    {data.configured ? 'Forbindelse i server.cfg' : 'Ingen forbindelse i server.cfg'}
                                </Tag>
                                <Tag $tone={data.oxmysql ? 'good' : 'mute'}>
                                    {data.oxmysql ? 'oxmysql startes' : 'oxmysql mangler'}
                                </Tag>
                                <Tag>
                                    {data.used} af {data.limit} databaser brugt
                                </Tag>
                            </Row>
                            {data.database && (
                                <Muted style={{ margin: 0 }}>
                                    Host: <Mono>{data.database.host}</Mono>. Adgangskoden står under Databaser.
                                </Muted>
                            )}
                            {data.mysql_async && (
                                <Notice $tone={'warn'}>
                                    server.cfg starter også mysql-async. De fleste nye scripts bruger oxmysql; fjern
                                    mysql-async, hvis dine scripts ikke kræver det.
                                </Notice>
                            )}
                            {!data.can_create && (
                                <Notice $tone={'warn'}>
                                    {data.limit === 0
                                        ? 'Din pakke har ingen databaser. Opgrader, eller kontakt support.'
                                        : 'Du har brugt alle dine databaser. Slet en under Databaser, eller opgrader.'}
                                </Notice>
                            )}
                            <Check checked={oxmysql} onChange={setOxmysql}>
                                Installer oxmysql og start den før de andre resources
                            </Check>
                            <Can action={['database.create', 'database.view_password', 'file.update']}>
                                <div>
                                    <Btn $variant={'primary'} disabled={!!busy || !data.can_create} onClick={setup}>
                                        {busy === 'setup'
                                            ? 'Sætter op…'
                                            : data.configured && data.database
                                            ? 'Sæt op igen'
                                            : 'Sæt database op'}
                                    </Btn>
                                </div>
                            </Can>
                        </div>
                    </SectionCard>
                )}
            </Page>
        </ServerContentBlock>
    );
};
