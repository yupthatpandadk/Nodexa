import React, { memo, useState } from 'react';
import { ServerContext } from '@/state/server';
import { LogShareButton } from '@/components/server/nodexa/LogShareButton';
import Can from '@/components/elements/Can';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import isEqual from 'react-fast-compare';
import Spinner from '@/components/elements/Spinner';
import Features from '@feature/Features';
import Console from '@/components/server/console/Console';
import StatGraphs from '@/components/server/console/StatGraphs';
import PowerButtons from '@/components/server/console/PowerButtons';
import ServerDetailsBlock from '@/components/server/console/ServerDetailsBlock';
import styled from 'styled-components/macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faExclamationTriangle, faServer } from '@fortawesome/free-solid-svg-icons';
import { c, Card, CardHead, IconBadge, Notice, Page, Pill } from '@/components/server/v3ui';
import PlayerListContainer from '@/components/server/minecraft/PlayerListContainer';
import FiveMDashboard from '@/components/server/fivem/FiveMDashboard';

export type PowerAction = 'start' | 'stop' | 'restart' | 'kill';

const Hero = styled.div`
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding: 18px;
    border-radius: 16px;
    border: 1px solid ${c.border};
    background: radial-gradient(120% 140% at 0% 0%, color-mix(in srgb, ${c.accent} 14%, transparent), transparent 55%),
        ${c.card};

    @media (min-width: 768px) {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        padding: 20px 22px;
    }

    & .who {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
    }

    & .title {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px 10px;
    }

    & h1 {
        margin: 0;
        font-size: 22px;
        font-weight: 700;
        letter-spacing: -0.02em;
        color: ${c.text};
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    & p {
        margin: 4px 0 0;
        font-size: 13px;
        color: ${c.muted};
        display: -webkit-box;
        -webkit-line-clamp: 1;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    & .power {
        display: flex;
        gap: 8px;
        width: 100%;
    }

    @media (min-width: 768px) {
        & .power {
            width: auto;
            min-width: 340px;
        }
    }
`;

const Graphs = styled.div`
    display: grid;
    gap: 14px;
    grid-template-columns: minmax(0, 1fr);

    @media (min-width: 900px) {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
`;

const ServerConsoleContainer = () => {
    const name = ServerContext.useStoreState((state) => state.server.data!.name);
    const description = ServerContext.useStoreState((state) => state.server.data!.description);
    const status = ServerContext.useStoreState((state) => state.status.value);
    const isInstalling = ServerContext.useStoreState((state) => state.server.isInstalling);
    const isTransferring = ServerContext.useStoreState((state) => state.server.data!.isTransferring);
    const eggFeatures = ServerContext.useStoreState((state) => state.server.data!.eggFeatures, isEqual);
    const isNodeUnderMaintenance = ServerContext.useStoreState((state) => state.server.data!.isNodeUnderMaintenance);
    const playerListEnabled = ServerContext.useStoreState((state) => state.server.data!.playerListEnabled);
    const isFiveM = ServerContext.useStoreState((state) => state.server.data!.isFiveMServer);
    const connected = ServerContext.useStoreState((state) => state.socket.connected);
    const logShareEnabled = ServerContext.useStoreState((state) => !!state.server.data?.addons?.['log-share']);
    const [logResult, setLogResult] = useState<React.ReactNode>(null);

    const statusLabel =
        status === 'running'
            ? 'Online'
            : status === 'offline'
            ? 'Offline'
            : status === 'starting'
            ? 'Starter'
            : status === 'stopping'
            ? 'Stopper'
            : 'Forbinder';
    const statusTone = status === 'running' ? 'good' : status === 'offline' ? 'bad' : 'warn';

    if (isFiveM) {
        return <FiveMDashboard />;
    }

    return (
        <ServerContentBlock title={'Konsol'}>
            <Page>
                {(isNodeUnderMaintenance || isInstalling || isTransferring) && (
                    <Notice $tone={'warn'}>
                        <FontAwesomeIcon icon={faExclamationTriangle} style={{ marginTop: 2 }} />
                        <span>
                            {isNodeUnderMaintenance
                                ? 'Noden, serveren kører på, er under vedligeholdelse. Handlinger er ikke tilgængelige lige nu.'
                                : isInstalling
                                ? 'Serveren installeres. De fleste handlinger er ikke tilgængelige, før installationen er færdig.'
                                : 'Serveren flyttes til en anden node. Handlinger er ikke tilgængelige lige nu.'}
                        </span>
                    </Notice>
                )}

                <Hero>
                    <div className={'who'}>
                        <IconBadge $size={48}>
                            <FontAwesomeIcon icon={faServer} />
                        </IconBadge>
                        <div style={{ minWidth: 0 }}>
                            <div className={'title'}>
                                <h1>{name}</h1>
                                <Pill $tone={statusTone} $pulse={status !== 'running' && status !== 'offline'}>
                                    {statusLabel}
                                </Pill>
                            </div>
                            <p>{description || 'Styr serveren, følg konsollen og hold øje med ressourcerne.'}</p>
                        </div>
                    </div>
                    <Can action={['control.start', 'control.stop', 'control.restart']} matchAny>
                        <PowerButtons className={'power'} />
                    </Can>
                </Hero>

                <Card>
                    <CardHead>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
                            <h2>Konsol</h2>
                            <Pill $tone={connected ? 'good' : 'mute'} $pulse={connected}>
                                {connected ? 'Live' : 'Forbinder'}
                            </Pill>
                        </div>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 16 }}>
                            <small>Realtidsoutput fra serveren</small>
                            {logShareEnabled && (
                                <Can action={'file.read-content'}>
                                    <LogShareButton onResult={setLogResult} />
                                </Can>
                            )}
                        </div>
                    </CardHead>
                    {logResult && <div style={{ padding: '12px 16px 0' }}>{logResult}</div>}
                    <Spinner.Suspense>
                        <Console />
                    </Spinner.Suspense>
                </Card>

                {playerListEnabled && (
                    <Spinner.Suspense>
                        <PlayerListContainer />
                    </Spinner.Suspense>
                )}

                <ServerDetailsBlock />

                <Graphs>
                    <Spinner.Suspense>
                        <StatGraphs />
                    </Spinner.Suspense>
                </Graphs>
                <Features enabled={eggFeatures} />
            </Page>
        </ServerContentBlock>
    );
};

export default memo(ServerConsoleContainer, isEqual);
