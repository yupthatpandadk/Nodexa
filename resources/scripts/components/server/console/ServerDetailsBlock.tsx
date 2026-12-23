import React, { useEffect, useMemo, useState } from 'react';
import {
    faClock,
    faCloudDownloadAlt,
    faCloudUploadAlt,
    faHdd,
    faMemory,
    faMicrochip,
    faWifi,
    faNetworkWired,
} from '@fortawesome/free-solid-svg-icons';
import { bytesToString, ip, mbToBytes } from '@/lib/formatters';
import { ServerContext } from '@/state/server';
import { SocketEvent, SocketRequest } from '@/components/server/events';
import UptimeDuration from '@/components/server/UptimeDuration';
import StatBlock from '@/components/server/console/StatBlock';
import useWebsocketEvent from '@/plugins/useWebsocketEvent';
import styled from 'styled-components/macro';
import { c, Tone } from '@/components/server/v3ui';

type Stats = Record<'memory' | 'cpu' | 'disk' | 'uptime' | 'rx' | 'tx', number>;

const usageOf = (value: number, max: number | null): number | null => (!max ? null : (value / max) * 100);

const toneOf = (usage: number | null): Tone =>
    usage === null ? 'accent' : usage > 90 ? 'bad' : usage > 75 ? 'warn' : 'accent';

const Limit = ({ limit, children }: { limit: string | null; children: React.ReactNode }) => (
    <>
        {children}
        <small>/ {limit || <>&infin;</>}</small>
    </>
);

const Grid = styled.div`
    display: grid;
    gap: 10px;
    grid-template-columns: repeat(2, minmax(0, 1fr));

    @media (min-width: 768px) {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    @media (min-width: 1280px) {
        grid-template-columns: repeat(4, minmax(0, 1fr));

        & > :first-child {
            grid-column: span 2 !important;
        }
    }

    & > :first-child {
        grid-column: span 2;
    }

    @media (min-width: 768px) {
        & > :first-child {
            grid-column: span 1;
        }
    }
`;

const Off = () => <span style={{ color: c.dim }}>Offline</span>;

const ServerDetailsBlock = ({ className }: { className?: string }) => {
    const [stats, setStats] = useState<Stats>({ memory: 0, cpu: 0, disk: 0, uptime: 0, tx: 0, rx: 0 });

    const status = ServerContext.useStoreState((state) => state.status.value);
    const connected = ServerContext.useStoreState((state) => state.socket.connected);
    const instance = ServerContext.useStoreState((state) => state.socket.instance);
    const limits = ServerContext.useStoreState((state) => state.server.data!.limits);

    const textLimits = useMemo(
        () => ({
            cpu: limits?.cpu ? `${limits.cpu}%` : null,
            memory: limits?.memory ? bytesToString(mbToBytes(limits.memory)) : null,
            disk: limits?.disk ? bytesToString(mbToBytes(limits.disk)) : null,
        }),
        [limits]
    );

    const allocation = ServerContext.useStoreState((state) => {
        const match = state.server.data!.allocations.find((allocation) => allocation.isDefault);

        return !match ? 'n/a' : `${match.alias || ip(match.ip)}:${match.port}`;
    });

    // For BungeeCord/Velocity and other servers on the same node. Null when the
    // admin has hidden internal IPs.
    const internal = ServerContext.useStoreState(
        (state) => state.server.data!.allocations.find((allocation) => allocation.isDefault)?.internalAddress || null
    );
    // A port bound straight to a public IP has no separate internal address:
    // other servers on the node use the public one.
    const internalVisible = ServerContext.useStoreState(
        (state) => !!state.server.data!.allocations.find((allocation) => allocation.isDefault)?.internalVisible
    );

    useEffect(() => {
        if (!connected || !instance) {
            return;
        }

        instance.send(SocketRequest.SEND_STATS);
    }, [instance, connected]);

    useWebsocketEvent(SocketEvent.STATS, (data) => {
        let stats: any = {};
        try {
            stats = JSON.parse(data);
        } catch (e) {
            return;
        }

        setStats({
            memory: stats.memory_bytes,
            cpu: stats.cpu_absolute,
            disk: stats.disk_bytes,
            tx: stats.network.tx_bytes,
            rx: stats.network.rx_bytes,
            uptime: stats.uptime || 0,
        });
    });

    const offline = status === 'offline' || status === null;
    const cpuUsage = offline ? null : usageOf(stats.cpu, limits.cpu);
    const memUsage = offline ? null : usageOf(stats.memory / 1024 / 1024, limits.memory);
    const diskUsage = usageOf(stats.disk / 1024 / 1024, limits.disk);
    const stateLabel =
        status === 'running'
            ? 'Kører'
            : status === 'starting'
            ? 'Starter'
            : status === 'stopping'
            ? 'Stopper'
            : 'Stoppet';

    return (
        <Grid className={className}>
            <StatBlock icon={faWifi} title={'Adresse'} copyOnClick={allocation}>
                {allocation}
            </StatBlock>
            {(internal || (internalVisible && allocation !== 'n/a')) && (
                <StatBlock icon={faNetworkWired} title={'Intern adresse'} copyOnClick={internal || allocation}>
                    {internal || (
                        <>
                            {allocation}
                            <small> samme som offentlig</small>
                        </>
                    )}
                </StatBlock>
            )}
            <StatBlock
                icon={faClock}
                title={'Oppetid'}
                tone={status === 'running' ? 'good' : offline ? 'mute' : 'warn'}
            >
                {status === 'running' && stats.uptime > 0 ? (
                    <UptimeDuration uptime={stats.uptime / 1000} />
                ) : (
                    stateLabel
                )}
            </StatBlock>
            <StatBlock icon={faMicrochip} title={'CPU'} tone={toneOf(cpuUsage)} usage={cpuUsage}>
                {offline ? <Off /> : <Limit limit={textLimits.cpu}>{stats.cpu.toFixed(1)}%</Limit>}
            </StatBlock>
            <StatBlock icon={faMemory} title={'Hukommelse'} tone={toneOf(memUsage)} usage={memUsage}>
                {offline ? <Off /> : <Limit limit={textLimits.memory}>{bytesToString(stats.memory)}</Limit>}
            </StatBlock>
            <StatBlock icon={faHdd} title={'Disk'} tone={toneOf(diskUsage)} usage={diskUsage}>
                <Limit limit={textLimits.disk}>{bytesToString(stats.disk)}</Limit>
            </StatBlock>
            <StatBlock icon={faCloudDownloadAlt} title={'Netværk ind'}>
                {offline ? <Off /> : bytesToString(stats.rx)}
            </StatBlock>
            <StatBlock icon={faCloudUploadAlt} title={'Netværk ud'}>
                {offline ? <Off /> : bytesToString(stats.tx)}
            </StatBlock>
        </Grid>
    );
};

export default ServerDetailsBlock;
