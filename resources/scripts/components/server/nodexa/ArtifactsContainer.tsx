import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faMicrochip } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import { Btn, Muted, Notice, Page, PageHeader, RowCard, SectionCard } from '@/components/server/v3ui';
import { ArtifactOverview, getArtifacts, installArtifact } from '@/api/server/nodexa';
import { FlashNotice, Tag, useFlash, useServerUuid } from './shared';
import { ServerContext } from '@/state/server';

export default () => {
    const uuid = useServerUuid();
    const status = ServerContext.useStoreState((state) => state.status.value);
    const [data, setData] = useState<ArtifactOverview | null>(null);
    const { flash, busy, run } = useFlash();

    useEffect(() => {
        run('load', () => getArtifacts(uuid)).then((d) => d && setData(d));
    }, [uuid]);

    const install = (channel: string, build: string) => {
        if (!window.confirm(`Skift til FXServer ${build}? Det tager et par minutter.`)) return;
        run(
            `install-${channel}`,
            () => installArtifact(uuid, channel),
            (r) => r.message
        ).then((d) => d && setData(d));
    };

    const offline = status === 'offline';

    return (
        <ServerContentBlock title={'FXServer'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faMicrochip} />}
                    title={'FXServer-version'}
                    subtitle={'Opdater serverens FiveM-artifact til den anbefalede eller nyeste version fra Cfx.re.'}
                >
                    {data?.current && <Tag $tone={data.outdated ? 'warn' : 'good'}>Build {data.current}</Tag>}
                </PageHeader>
                <FlashNotice flash={flash} />
                {!offline && <Notice $tone={'warn'}>Stop serveren, før du skifter version.</Notice>}
                {!data ? (
                    busy === 'load' ? (
                        <Spinner centered />
                    ) : null
                ) : (
                    <SectionCard icon={<FontAwesomeIcon icon={faMicrochip} />} title={'Versioner'}>
                        <div style={{ display: 'grid', gap: 10 }}>
                            {Object.entries(data.builds).map(([channel, b]) => (
                                <RowCard key={channel}>
                                    <div>
                                        <strong>{b.label}</strong> <Tag>Build {b.build}</Tag>{' '}
                                        {data.current === b.build && <Tag $tone={'good'}>I brug</Tag>}
                                    </div>
                                    <Can action={['file.create', 'file.delete']}>
                                        <Btn
                                            $variant={channel === 'recommended' ? 'primary' : undefined}
                                            disabled={!!busy || !offline || data.current === b.build}
                                            onClick={() => install(channel, b.build)}
                                        >
                                            {busy === `install-${channel}` ? 'Installerer…' : 'Brug denne'}
                                        </Btn>
                                    </Can>
                                </RowCard>
                            ))}
                            <Muted style={{ margin: 0 }}>
                                Den gamle version beholdes, indtil den nye er pakket ud. Gå tilbage ved at vælge en
                                anden version.
                            </Muted>
                        </div>
                    </SectionCard>
                )}
            </Page>
        </ServerContentBlock>
    );
};
