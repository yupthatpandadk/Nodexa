import React, { useEffect, useRef, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArrowRight, faServer } from '@fortawesome/free-solid-svg-icons';
import { Link } from 'react-router-dom';
import { Server } from '@/api/server/getServer';
import getServerResourceUsage, { ServerStats } from '@/api/server/getServerResourceUsage';
import { bytesToString, ip, mbToBytes } from '@/lib/formatters';
import styled from 'styled-components/macro';

/*
 * Nodexa V3 server card. Live usage is polled every 30 seconds, exactly as
 * before; only the presentation changed.
 */

const Card = styled(Link)`
    display: flex;
    flex-direction: column;
    gap: 14px;
    height: 100%;
    box-sizing: border-box;
    padding: 18px;
    border-radius: 16px;
    border: 1px solid var(--nodexa-panel-border, #23232a);
    background: linear-gradient(
        180deg,
        color-mix(in srgb, var(--nodexa-panel-card, #111114) 90%, white 3%),
        var(--nodexa-panel-card, #111114)
    );
    color: #fafafa;
    text-decoration: none;
    transition: border-color 0.15s ease, transform 0.15s ease;
    &:hover {
        border-color: color-mix(in srgb, var(--nodexa-panel-accent, #f97316) 55%, transparent);
        transform: translateY(-1px);
    }
    &:hover .open {
        color: var(--nodexa-panel-accent, #f97316);
    }
`;

const Head = styled.div`
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
`;

const Badge = styled.span`
    width: 42px;
    height: 42px;
    flex: none;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    color: var(--nodexa-panel-accent, #f97316);
    background: color-mix(in srgb, var(--nodexa-panel-accent, #f97316) 16%, var(--nodexa-panel-card, #111114));
`;

const Title = styled.div`
    flex: 1;
    min-width: 0;
    & strong {
        display: block;
        font-size: 16px;
        font-weight: 600;
        overflow-wrap: anywhere;
    }
    & small {
        display: -webkit-box;
        -webkit-line-clamp: 1;
        -webkit-box-orient: vertical;
        overflow: hidden;
        margin-top: 2px;
        font-size: 12px;
        color: #a1a1aa;
    }
`;

const Pill = styled.span<{ $tone: 'good' | 'warn' | 'bad' | 'idle' }>`
    flex: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 9px;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
    color: ${({ $tone }) => ({ good: '#4ade80', warn: '#facc15', bad: '#f87171', idle: '#a1a1aa' }[$tone])};
    background: ${({ $tone }) =>
        ({
            good: 'rgba(74,222,128,.12)',
            warn: 'rgba(250,204,21,.12)',
            bad: 'rgba(248,113,113,.12)',
            idle: 'rgba(161,161,170,.12)',
        }[$tone])};
    &::before {
        content: '';
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: currentColor;
    }
`;

const Address = styled.div`
    padding: 9px 11px;
    border-radius: 10px;
    background: var(--nodexa-panel-bg, #09090b);
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 12.5px;
    color: #d4d4d8;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
`;

const Meters = styled.div`
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
`;

const Meter = styled.div<{ $pct: number; $alarm: boolean }>`
    & .row {
        display: flex;
        gap: 6px;
        font-size: 11px;
        color: #a1a1aa;
    }
    & .row b {
        margin-left: auto;
        color: ${({ $alarm }) => ($alarm ? '#f87171' : '#e4e4e7')};
        font-weight: 600;
        white-space: nowrap;
    }
    & .track {
        height: 5px;
        margin-top: 6px;
        border-radius: 3px;
        background: #23232a;
        overflow: hidden;
    }
    & .fill {
        height: 5px;
        width: ${({ $pct }) => Math.max(0, Math.min(100, $pct))}%;
        border-radius: 3px;
        background: ${({ $alarm }) => ($alarm ? '#f87171' : 'var(--nodexa-panel-accent, #f97316)')};
        transition: width 0.3s ease;
    }
`;

const Foot = styled.div`
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: auto;
    padding-top: 12px;
    border-top: 1px solid var(--nodexa-panel-border, #23232a);
    font-size: 12px;
    color: #a1a1aa;
    & .open {
        margin-left: auto;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 13px;
        font-weight: 600;
        color: #e4e4e7;
        transition: color 0.15s ease;
    }
`;

const Note = styled.p`
    margin: 0;
    font-size: 13px;
    color: #a1a1aa;
`;

type Timer = ReturnType<typeof setInterval>;

const pct = (used: number, limitMb: number) => (limitMb > 0 ? (used / mbToBytes(limitMb)) * 100 : 0);

export default ({ server, className }: { server: Server; className?: string }) => {
    const interval = useRef<Timer>(null) as React.MutableRefObject<Timer>;
    const [isSuspended, setIsSuspended] = useState(server.status === 'suspended');
    const [stats, setStats] = useState<ServerStats | null>(null);

    const getStats = () =>
        getServerResourceUsage(server.uuid)
            .then((data) => setStats(data))
            .catch((error) => console.error(error));

    useEffect(() => {
        setIsSuspended(stats?.isSuspended || server.status === 'suspended');
    }, [stats?.isSuspended, server.status]);

    useEffect(() => {
        // Don't waste a HTTP request if there is nothing important to show.
        if (isSuspended || server.isNodeUnderMaintenance) return;

        getStats().then(() => {
            interval.current = setInterval(() => getStats(), 30000);
        });

        return () => {
            interval.current && clearInterval(interval.current);
        };
    }, [isSuspended, server.isNodeUnderMaintenance]);

    const address = server.allocations
        .filter((alloc) => alloc.isDefault)
        .map((a) => `${a.alias || ip(a.ip)}:${a.port}`)[0];

    let tone: 'good' | 'warn' | 'bad' | 'idle' = 'idle';
    let label = 'Henter…';
    if (isSuspended) {
        tone = 'bad';
        label = 'Suspenderet';
    } else if (server.isNodeUnderMaintenance) {
        tone = 'warn';
        label = 'Vedligehold';
    } else if (server.isTransferring) {
        tone = 'warn';
        label = 'Flyttes';
    } else if (server.status === 'installing') {
        tone = 'warn';
        label = 'Installeres';
    } else if (server.status === 'restoring_backup') {
        tone = 'warn';
        label = 'Gendanner backup';
    } else if (server.status === 'install_failed' || server.status === 'reinstall_failed') {
        tone = 'bad';
        label = 'Installation fejlede';
    } else if (stats) {
        switch (stats.status) {
            case 'running':
                tone = 'good';
                label = 'Online';
                break;
            case 'starting':
                tone = 'warn';
                label = 'Starter';
                break;
            case 'stopping':
                tone = 'warn';
                label = 'Stopper';
                break;
            default:
                tone = 'idle';
                label = 'Stoppet';
        }
    }

    const memoryLimit = server.limits.memory !== 0 ? bytesToString(mbToBytes(server.limits.memory)) : '∞';
    const diskLimit = server.limits.disk !== 0 ? bytesToString(mbToBytes(server.limits.disk)) : '∞';
    const showMeters = !!stats && !isSuspended && !server.isNodeUnderMaintenance;

    const cpuPct =
        server.limits.cpu > 0 && stats
            ? (stats.cpuUsagePercent / server.limits.cpu) * 100
            : stats?.cpuUsagePercent || 0;
    const memPct = stats ? pct(stats.memoryUsageInBytes, server.limits.memory) : 0;
    const diskPct = stats ? pct(stats.diskUsageInBytes, server.limits.disk) : 0;

    return (
        <Card to={`/server/${server.id}`} className={className}>
            <Head>
                <Badge>
                    <FontAwesomeIcon icon={faServer} />
                </Badge>
                <Title>
                    <strong>{server.name}</strong>
                    <small>{server.description || `Node ${server.node}`}</small>
                </Title>
                <Pill $tone={tone}>{label}</Pill>
            </Head>
            {address && <Address title={address}>{address}</Address>}
            {showMeters ? (
                <Meters>
                    <Meter $pct={cpuPct} $alarm={server.limits.cpu > 0 && cpuPct >= 90}>
                        <div className={'row'}>
                            CPU <b>{stats!.cpuUsagePercent.toFixed(0)} %</b>
                        </div>
                        <div className={'track'}>
                            <div className={'fill'} />
                        </div>
                    </Meter>
                    <Meter $pct={memPct} $alarm={memPct >= 90}>
                        <div className={'row'}>
                            RAM <b>{bytesToString(stats!.memoryUsageInBytes)}</b>
                        </div>
                        <div className={'track'}>
                            <div className={'fill'} />
                        </div>
                    </Meter>
                    <Meter $pct={diskPct} $alarm={diskPct >= 90}>
                        <div className={'row'}>
                            Disk <b>{bytesToString(stats!.diskUsageInBytes)}</b>
                        </div>
                        <div className={'track'}>
                            <div className={'fill'} />
                        </div>
                    </Meter>
                </Meters>
            ) : (
                <Note>
                    {isSuspended
                        ? 'Serveren er suspenderet. Kontakt support eller betal en åben faktura.'
                        : server.isNodeUnderMaintenance
                        ? 'Noden er under vedligehold.'
                        : 'Henter forbrug…'}
                </Note>
            )}
            <Foot>
                <span>
                    {memoryLimit} RAM · {diskLimit} disk
                </span>
                <span className={'open'}>
                    Åbn <FontAwesomeIcon icon={faArrowRight} />
                </span>
            </Foot>
        </Card>
    );
};
