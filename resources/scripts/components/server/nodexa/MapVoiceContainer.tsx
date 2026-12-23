import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faMapMarkedAlt } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import { Btn, Muted, Notice, Page, PageHeader, SectionCard } from '@/components/server/v3ui';
import { configureMapVoice, getMapVoice, installMapVoice, MapVoiceStatus } from '@/api/server/nodexa';
import { Check, FlashNotice, Mono, Row, Tag, useFlash, useServerUuid } from './shared';

export default () => {
    const uuid = useServerUuid();
    const [data, setData] = useState<MapVoiceStatus | null>(null);
    const [map, setMap] = useState(true);
    const [voice, setVoice] = useState(true);
    const [accept, setAccept] = useState(false);
    const { flash, busy, run } = useFlash();

    useEffect(() => {
        run('load', () => getMapVoice(uuid)).then((d) => d && setData(d));
    }, [uuid]);

    const install = () =>
        run(
            'install',
            () => installMapVoice(uuid, [...(map ? ['bluemap'] : []), ...(voice ? ['voicechat'] : [])]),
            (r) => r.message
        ).then((d) => d && setData(d));

    const configure = () =>
        run(
            'configure',
            () => configureMapVoice(uuid, accept),
            (r) => r.message
        ).then((d) => d && setData(d));

    const any = data && (data.installed.bluemap || data.installed.voicechat);

    return (
        <ServerContentBlock title={'Kort og voice'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faMapMarkedAlt} />}
                    title={'Live kort og voice chat'}
                    subtitle={'BlueMap viser verden i 3D i browseren. Simple Voice Chat giver nærheds-tale i spillet.'}
                >
                    {data?.platform && <Tag>{data.platform === 'fabric' ? 'Fabric' : 'Paper/Spigot'}</Tag>}
                </PageHeader>
                <FlashNotice flash={flash} />
                {!data ? (
                    busy === 'load' ? (
                        <Spinner centered />
                    ) : null
                ) : data.error ? (
                    <Notice $tone={'warn'}>{data.error}</Notice>
                ) : (
                    <>
                        <SectionCard icon={<FontAwesomeIcon icon={faMapMarkedAlt} />} title={'1. Installer'}>
                            <div style={{ display: 'grid', gap: 10 }}>
                                <Check checked={map} onChange={setMap}>
                                    BlueMap (live kort){' '}
                                    {data.installed.bluemap && <Tag $tone={'good'}>Installeret</Tag>}
                                </Check>
                                <Check checked={voice} onChange={setVoice}>
                                    Simple Voice Chat{' '}
                                    {data.installed.voicechat && <Tag $tone={'good'}>Installeret</Tag>}
                                </Check>
                                <Muted style={{ margin: 0 }}>
                                    BlueMap får sin egen port ({data.free_ports} ledig{data.free_ports === 1 ? '' : 'e'}
                                    ). Voice chat bruger serverens port over UDP. Spillerne skal selv installere Simple
                                    Voice Chat-moddet for at tale. Minecraft {data.version || 'nyeste'}.
                                </Muted>
                                <Can action={['file.create', 'allocation.create']}>
                                    <div>
                                        <Btn
                                            $variant={'primary'}
                                            disabled={!!busy || (!map && !voice)}
                                            onClick={install}
                                        >
                                            {busy === 'install'
                                                ? 'Installerer…'
                                                : any
                                                ? 'Installer / opdater'
                                                : 'Installer'}
                                        </Btn>
                                    </div>
                                </Can>
                            </div>
                        </SectionCard>
                        <SectionCard
                            icon={<FontAwesomeIcon icon={faMapMarkedAlt} />}
                            title={'2. Start serveren én gang, og sæt portene op'}
                        >
                            <div style={{ display: 'grid', gap: 10 }}>
                                {data.installed.bluemap && (
                                    <Check checked={accept} onChange={setAccept}>
                                        BlueMap må hente Minecrafts teksturer fra Mojang (kræves for at tegne kortet)
                                    </Check>
                                )}
                                <Can action={'file.update'}>
                                    <div>
                                        <Btn disabled={!!busy || !any} onClick={configure}>
                                            {busy === 'configure' ? 'Retter…' : 'Sæt porte op'}
                                        </Btn>
                                    </div>
                                </Can>
                            </div>
                        </SectionCard>
                        {(data.map_url || data.voice_port) && (
                            <SectionCard icon={<FontAwesomeIcon icon={faMapMarkedAlt} />} title={'Adresser'}>
                                <Row>
                                    {data.map_url && (
                                        <Muted style={{ margin: 0 }}>
                                            Kort:{' '}
                                            <a href={data.map_url} target={'_blank'} rel={'noopener noreferrer'}>
                                                <Mono>{data.map_url}</Mono>
                                            </a>
                                        </Muted>
                                    )}
                                    {data.voice_port && (
                                        <Muted style={{ margin: 0 }}>
                                            Voice: <Mono>UDP {data.voice_port}</Mono>
                                        </Muted>
                                    )}
                                    {!data.configured && <Tag $tone={'warn'}>Ikke sat op endnu</Tag>}
                                </Row>
                            </SectionCard>
                        )}
                    </>
                )}
            </Page>
        </ServerContentBlock>
    );
};
