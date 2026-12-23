import React, { useEffect, useState } from 'react';
import styled, { keyframes } from 'styled-components/macro';
import { Link, useLocation } from 'react-router-dom';
import http from '@/api/http';
import { rawDataToServerBackup } from '@/api/transformers';
import { ServerContext } from '@/state/server';
import { bytesToString } from '@/lib/formatters';
import { c } from '@/components/server/v3ui';

/**
 * Backups run on the node, so the customer can leave the Backups page while one
 * is made. Backups started here are remembered (in this browser) and followed
 * from every page of the server: a small "Backup i gang" pill, then a message
 * when it is done or failed.
 */
const KEY = 'nx-pending-backups';

export interface PendingBackup {
    server: string;
    uuid: string;
    name: string;
    at: number;
}

const read = (): PendingBackup[] => {
    try {
        const list = JSON.parse(window.localStorage.getItem(KEY) || '[]');
        // Forget anything older than 12 hours.
        return Array.isArray(list) ? list.filter((b) => Date.now() - b.at < 12 * 3600 * 1000) : [];
    } catch {
        return [];
    }
};

const write = (list: PendingBackup[]) => {
    try {
        window.localStorage.setItem(KEY, JSON.stringify(list));
    } catch {
        // Private mode: only followed while the page stays open.
    }
    window.dispatchEvent(new Event(KEY));
};

export const trackBackup = (server: string, uuid: string, name: string) =>
    write([...read().filter((b) => b.uuid !== uuid), { server, uuid, name, at: Date.now() }]);

const untrack = (uuid: string) => write(read().filter((b) => b.uuid !== uuid));

const pulse = keyframes`
    0%, 100% { opacity: 1; }
    50% { opacity: .35; }
`;

const Box = styled.div`
    position: fixed;
    left: 50%;
    bottom: 16px;
    transform: translateX(-50%);
    z-index: 60;
    display: grid;
    gap: 8px;
    width: max-content;
    max-width: min(360px, calc(100vw - 32px));
`;

const Toast = styled(Link)<{ $tone: 'run' | 'good' | 'bad' }>`
    display: flex;
    gap: 10px;
    align-items: center;
    padding: 10px 14px;
    border-radius: 12px;
    background: ${c.card};
    border: 1px solid
        ${({ $tone }) => ($tone === 'good' ? 'rgba(34,197,94,.45)' : $tone === 'bad' ? 'rgba(239,68,68,.5)' : c.border)};
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.45);
    color: ${c.text};
    font-size: 13px;
    text-decoration: none;
    small {
        display: block;
        color: ${c.muted};
        font-size: 12px;
    }
    .dot {
        width: 9px;
        height: 9px;
        flex: none;
        border-radius: 50%;
        background: ${({ $tone }) => ($tone === 'good' ? '#22c55e' : $tone === 'bad' ? '#ef4444' : '#f59e0b')};
        animation: ${({ $tone }) => ($tone === 'run' ? pulse : 'none')} 1.4s ease-in-out infinite;
    }
`;

interface Done {
    uuid: string;
    name: string;
    ok: boolean;
    bytes: number;
}

export default () => {
    const server = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const id = ServerContext.useStoreState((state) => state.server.data!.id);
    const location = useLocation();
    const [pending, setPending] = useState<PendingBackup[]>(() => read().filter((b) => b.server === server));
    const [done, setDone] = useState<Done[]>([]);
    const onBackupsPage = /\/backups\/?$/.test(location.pathname);

    useEffect(() => {
        const sync = () => setPending(read().filter((b) => b.server === server));
        sync();
        window.addEventListener(KEY, sync);
        window.addEventListener('storage', sync);
        return () => {
            window.removeEventListener(KEY, sync);
            window.removeEventListener('storage', sync);
        };
    }, [server]);

    const finish = (b: PendingBackup, ok: boolean, bytes: number) => {
        untrack(b.uuid);
        setDone((list) => [...list.filter((d) => d.uuid !== b.uuid), { uuid: b.uuid, name: b.name, ok, bytes }]);
        window.setTimeout(() => setDone((list) => list.filter((d) => d.uuid !== b.uuid)), ok ? 8000 : 15000);
    };

    const check = () =>
        pending.forEach((b) =>
            http
                .get(`/api/client/servers/${server}/backups/${b.uuid}`)
                .then(({ data }) => {
                    const backup = rawDataToServerBackup(data);
                    if (backup.completedAt) finish(b, backup.isSuccessful, backup.bytes);
                })
                .catch((error) => {
                    // Deleted in the meantime.
                    if (error?.response?.status === 404) untrack(b.uuid);
                })
        );

    useEffect(() => {
        if (!pending.length) return;
        check();
        const timer = window.setInterval(check, 5000);
        return () => window.clearInterval(timer);
    }, [pending.map((b) => b.uuid).join(','), server]);

    const shown = onBackupsPage ? [] : pending;
    const shownDone = onBackupsPage ? [] : done;
    if (!shown.length && !shownDone.length) return null;

    const link = `/server/${id}/backups`;

    return (
        <Box aria-live={'polite'}>
            {shown.map((b) => (
                <Toast key={b.uuid} to={link} $tone={'run'}>
                    <span className={'dot'} />
                    <span>
                        Backup i gang: <strong>{b.name}</strong>
                        <small>Du kan roligt lave andet imens.</small>
                    </span>
                </Toast>
            ))}
            {shownDone.map((d) => (
                <Toast key={d.uuid} to={link} $tone={d.ok ? 'good' : 'bad'}>
                    <span className={'dot'} />
                    <span>
                        {d.ok ? 'Backup færdig' : 'Backup fejlede'}: <strong>{d.name}</strong>
                        <small>
                            {d.ok ? `${bytesToString(d.bytes)} · Se dine backups` : 'Tryk for at se dine backups'}
                        </small>
                    </span>
                </Toast>
            ))}
        </Box>
    );
};
