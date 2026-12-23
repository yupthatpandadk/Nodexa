import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faMobileAlt } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import { Btn, Field, Muted, Page, PageHeader, SectionCard } from '@/components/server/v3ui';
import { configureGeyser, getGeyser, GeyserStatus, installGeyser } from '@/api/server/nodexa';
import { FlashNotice, Mono, Row, Select, Tag, useFlash, useServerUuid } from './shared';
import { ServerContext } from '@/state/server';

export default () => {
    const uuid = useServerUuid();
    const allocations = ServerContext.useStoreState((state) => state.server.data!.allocations);
    const primary = allocations.find((a) => a.isDefault);
    const [data, setData] = useState<GeyserStatus | null>(null);
    const [platform, setPlatform] = useState('spigot');
    const [floodgate, setFloodgate] = useState(true);
    const { flash, busy, run } = useFlash();

    const load = () =>
        run('load', () => getGeyser(uuid)).then((d) => {
            if (d) {
                setData(d);
                if (d.installed) setPlatform(d.installed);
            }
        });

    useEffect(() => {
        load();
    }, [uuid]);

    const install = () =>
        run(
            'install',
            () => installGeyser(uuid, platform, floodgate),
            (r) => r.message
        ).then((d) => d && setData(d));

    const configure = () =>
        run(
            'configure',
            () => configureGeyser(uuid, platform),
            (m) => m
        );

    const state = data?.status[platform];
    const address = primary ? `${primary.alias || primary.ip}` : '';

    return (
        <ServerContentBlock title={'Geyser'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faMobileAlt} />}
                    title={'Geyser + Floodgate'}
                    subtitle={'Lad Bedrock-spillere på mobil, Xbox, PlayStation og Switch spille på din Java-server.'}
                >
                    {data?.installed && <Tag $tone={'good'}>Installeret</Tag>}
                </PageHeader>
                <FlashNotice flash={flash} />
                {!data ? (
                    busy === 'load' ? (
                        <Spinner centered />
                    ) : null
                ) : (
                    <>
                        <SectionCard icon={<FontAwesomeIcon icon={faMobileAlt} />} title={'1. Installer'}>
                            <div style={{ display: 'grid', gap: 12 }}>
                                <Row>
                                    <Field style={{ flex: '1 1 240px' }}>
                                        <span>Servertype</span>
                                        <Select value={platform} onChange={(e) => setPlatform(e.currentTarget.value)}>
                                            {Object.entries(data.platforms).map(([k, label]) => (
                                                <option key={k} value={k}>
                                                    {label}
                                                </option>
                                            ))}
                                        </Select>
                                    </Field>
                                    <label
                                        style={{
                                            display: 'flex',
                                            gap: 8,
                                            alignItems: 'center',
                                            minHeight: 40,
                                            cursor: 'pointer',
                                        }}
                                    >
                                        <input
                                            type={'checkbox'}
                                            checked={floodgate}
                                            onChange={(e) => setFloodgate(e.currentTarget.checked)}
                                        />
                                        Med Floodgate
                                    </label>
                                    <Can action={'file.create'}>
                                        <Btn $variant={'primary'} disabled={!!busy} onClick={install}>
                                            {busy === 'install'
                                                ? 'Installerer…'
                                                : state?.geyser
                                                ? 'Opdater'
                                                : 'Installer'}
                                        </Btn>
                                    </Can>
                                </Row>
                                <Muted>
                                    Floodgate lader Bedrock-spillere logge ind uden en Java-konto.
                                    {platform === 'fabric' && ' Fabric kræver også Fabric API i /mods.'}
                                    {(platform === 'velocity' || platform === 'bungeecord') &&
                                        ' Installer Floodgate på backend-serverne også, og kopier key.pem fra proxyen.'}
                                </Muted>
                            </div>
                        </SectionCard>
                        <SectionCard
                            icon={<FontAwesomeIcon icon={faMobileAlt} />}
                            title={'2. Start serveren én gang, og sæt porten'}
                        >
                            <div style={{ display: 'grid', gap: 12 }}>
                                <Muted>
                                    Geyser laver sin config ved første start. Klik derefter her, så Bedrock bruger
                                    serverens egen port (UDP), og genstart.
                                </Muted>
                                <Can action={'file.update'}>
                                    <div>
                                        <Btn disabled={!!busy || !state?.geyser} onClick={configure}>
                                            {busy === 'configure' ? 'Retter…' : 'Brug serverens port'}
                                        </Btn>
                                    </div>
                                </Can>
                            </div>
                        </SectionCard>
                        {primary && (
                            <SectionCard
                                icon={<FontAwesomeIcon icon={faMobileAlt} />}
                                title={'3. Bedrock-spillere forbinder til'}
                            >
                                <Row>
                                    <Muted>
                                        Server: <Mono>{address}</Mono>
                                    </Muted>
                                    <Muted>
                                        Port: <Mono>{primary.port}</Mono>
                                    </Muted>
                                </Row>
                            </SectionCard>
                        )}
                    </>
                )}
            </Page>
        </ServerContentBlock>
    );
};
