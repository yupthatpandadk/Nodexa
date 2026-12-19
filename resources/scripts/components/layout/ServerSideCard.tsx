import React from 'react';
import styled from 'styled-components/macro';
import { ServerContext } from '@/state/server';

const Card = styled.div`
    margin: 10px 0 4px;
    padding: 14px;
    border-radius: 14px;
    border: 1px solid var(--nodexa-panel-border, #23232a);
    background: radial-gradient(
            120% 90% at 100% 0%,
            color-mix(in srgb, var(--nodexa-panel-accent, #f97316) 14%, transparent),
            transparent 60%
        ),
        var(--nodexa-panel-card, #111114);

    & strong {
        display: block;
        font-size: 15px;
        font-weight: 600;
        color: #fafafa;
        overflow-wrap: anywhere;
    }
    & small {
        display: block;
        margin-top: 2px;
        font-size: 12px;
        color: #a1a1aa;
    }
    & code {
        display: block;
        margin-top: 10px;
        padding: 7px 9px;
        border-radius: 8px;
        background: var(--nodexa-panel-bg, #09090b);
        font-size: 12px;
        color: #d4d4d8;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
`;

const Pill = styled.span<{ $color: string; $bg: string }>`
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 10px;
    padding: 3px 9px;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 600;
    color: ${({ $color }) => $color};
    background: ${({ $bg }) => $bg};
    &::before {
        content: '';
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: currentColor;
    }
`;

const states: Record<string, { label: string; color: string; bg: string }> = {
    running: { label: 'Online', color: '#4ade80', bg: 'rgba(74, 222, 128, 0.12)' },
    starting: { label: 'Starter', color: '#facc15', bg: 'rgba(250, 204, 21, 0.12)' },
    stopping: { label: 'Stopper', color: '#facc15', bg: 'rgba(250, 204, 21, 0.12)' },
    offline: { label: 'Stoppet', color: '#a1a1aa', bg: 'rgba(161, 161, 170, 0.12)' },
};

export default () => {
    const name = ServerContext.useStoreState((state) => state.server.data?.name);
    const node = ServerContext.useStoreState((state) => state.server.data?.node);
    const allocation = ServerContext.useStoreState(
        (state) =>
            state.server.data?.allocations.filter((a) => a.isDefault).map((a) => `${a.alias || a.ip}:${a.port}`)[0]
    );
    const status = ServerContext.useStoreState((state) => state.status.value);
    const state = states[status || 'offline'] || states.offline;

    return (
        <Card>
            <strong>{name}</strong>
            {node && <small>Node {node}</small>}
            <Pill $color={state.color} $bg={state.bg}>
                {status ? state.label : 'Forbinder…'}
            </Pill>
            {allocation && <code title={allocation}>{allocation}</code>}
        </Card>
    );
};
