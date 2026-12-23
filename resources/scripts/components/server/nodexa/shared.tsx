import React, { useCallback, useState } from 'react';
import styled from 'styled-components/macro';
import { httpErrorToHuman } from '@/api/http';
import { ServerContext } from '@/state/server';
import { c, inputStyles, Notice } from '@/components/server/v3ui';

/** Shared bits for the Addon Manager pages in the server panel. */

export const Select = styled.select`
    ${inputStyles};
    appearance: auto;
`;

export const Grid = styled.div<{ $min?: number }>`
    display: grid;
    gap: 12px;
    grid-template-columns: repeat(auto-fill, minmax(${({ $min }) => $min || 240}px, 1fr));
`;

export const Row = styled.div`
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: flex-end;
`;

export const Mono = styled.code`
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 13px;
    color: ${c.text};
    overflow-wrap: anywhere;
`;

export const Tag = styled.span<{ $tone?: 'good' | 'warn' | 'bad' | 'mute' }>`
    display: inline-flex;
    align-items: center;
    height: 22px;
    padding: 0 9px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 700;
    white-space: nowrap;
    color: ${({ $tone }) =>
        $tone === 'good' ? '#86efac' : $tone === 'warn' ? '#fcd34d' : $tone === 'bad' ? '#fca5a5' : c.muted};
    background: ${({ $tone }) =>
        $tone === 'good'
            ? 'rgba(34,197,94,.12)'
            : $tone === 'warn'
            ? 'rgba(245,158,11,.12)'
            : $tone === 'bad'
            ? 'rgba(239,68,68,.12)'
            : 'rgba(255,255,255,.06)'};
`;

export type Flash = { tone: 'good' | 'bad' | 'warn'; text: string } | null;

/** One message line at a time, plus a runner that sets it from a promise. */
export const useFlash = () => {
    const [flash, setFlash] = useState<Flash>(null);
    const [busy, setBusy] = useState<string | null>(null);

    const run = useCallback(
        async <T,>(key: string, fn: () => Promise<T>, ok?: (result: T) => string | null): Promise<T | undefined> => {
            setBusy(key);
            setFlash(null);
            try {
                const result = await fn();
                const text = ok ? ok(result) : null;
                if (text) setFlash({ tone: 'good', text });
                return result;
            } catch (error) {
                setFlash({ tone: 'bad', text: httpErrorToHuman(error) });
                return undefined;
            } finally {
                setBusy(null);
            }
        },
        []
    );

    return { flash, setFlash, busy, run };
};

export const FlashNotice = ({ flash }: { flash: Flash }) =>
    flash ? (
        <Notice $tone={flash.tone} role={flash.tone === 'bad' ? 'alert' : 'status'}>
            {flash.text}
        </Notice>
    ) : null;

export const useServerUuid = () => ServerContext.useStoreState((state) => state.server.data!.uuid);
export const useServerRunning = () => ServerContext.useStoreState((state) => state.status.value === 'running');

/** A checkbox with its label, for the addon forms. */
export const Check = ({
    checked,
    onChange,
    children,
    disabled,
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
    children: React.ReactNode;
    disabled?: boolean;
}) => (
    <label
        style={{
            display: 'flex',
            gap: 8,
            alignItems: 'center',
            minHeight: 32,
            cursor: disabled ? 'default' : 'pointer',
            opacity: disabled ? 0.6 : 1,
        }}
    >
        <input
            type={'checkbox'}
            checked={checked}
            disabled={disabled}
            onChange={(e) => onChange(e.currentTarget.checked)}
        />
        {children}
    </label>
);
