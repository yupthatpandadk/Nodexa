import React, { memo, useCallback, useState } from 'react';
import isEqual from 'react-fast-compare';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faNetworkWired, faStar } from '@fortawesome/free-solid-svg-icons';
import { Btn, c, IconBadge, Pill, TextInput } from '@/components/server/v3ui';
import InputSpinner from '@/components/elements/InputSpinner';
import Can from '@/components/elements/Can';
import { Allocation } from '@/api/server/getServer';
import styled from 'styled-components/macro';
import { debounce } from 'debounce';
import setServerAllocationNotes from '@/api/server/network/setServerAllocationNotes';
import { useFlashKey } from '@/plugins/useFlash';
import { ServerContext } from '@/state/server';
import CopyOnClick from '@/components/elements/CopyOnClick';
import DeleteAllocationButton from '@/components/server/network/DeleteAllocationButton';
import setPrimaryServerAllocation from '@/api/server/network/setPrimaryServerAllocation';
import getServerAllocations from '@/api/swr/getServerAllocations';
import { ip } from '@/lib/formatters';

const Row = styled.div<{ $primary: boolean }>`
    display: grid;
    gap: 12px;
    padding: 14px 16px;
    border-radius: 14px;
    border: 1px solid ${({ $primary }) => ($primary ? `color-mix(in srgb, ${c.accent} 45%, ${c.border})` : c.border)};
    background: ${c.card};

    @media (min-width: 900px) {
        grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr);
        align-items: center;
    }

    & .top {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    & .addr {
        flex: 1;
        min-width: 0;
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 15px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    & .ip {
        color: ${c.text};
    }

    & .port {
        color: ${c.accent};
        font-weight: 600;
    }

    & .actions {
        display: flex;
        gap: 8px;
    }

    & .internal {
        grid-column: 1 / -1;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px 10px;
        font-size: 13px;
        color: ${c.muted};
    }

    & .internal code {
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        color: ${c.text};
    }
`;

interface Props {
    allocation: Allocation;
}

const AllocationRow = ({ allocation }: Props) => {
    const [loading, setLoading] = useState(false);
    const { clearFlashes, clearAndAddHttpError } = useFlashKey('server:network');
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const { mutate } = getServerAllocations();

    const onNotesChanged = useCallback((id: number, notes: string) => {
        mutate((data) => data?.map((a) => (a.id === id ? { ...a, notes } : a)), false);
    }, []);

    const setAllocationNotes = debounce((notes: string) => {
        setLoading(true);
        clearFlashes();

        setServerAllocationNotes(uuid, allocation.id, notes)
            .then(() => onNotesChanged(allocation.id, notes))
            .catch((error) => clearAndAddHttpError(error))
            .then(() => setLoading(false));
    }, 750);

    const setPrimaryAllocation = () => {
        clearFlashes();
        mutate((data) => data?.map((a) => ({ ...a, isDefault: a.id === allocation.id })), false);

        setPrimaryServerAllocation(uuid, allocation.id).catch((error) => {
            clearAndAddHttpError(error);
            mutate();
        });
    };

    const address = allocation.alias || ip(allocation.ip);

    return (
        <Row $primary={allocation.isDefault}>
            <div className={'top'}>
                <IconBadge $tone={allocation.isDefault ? 'accent' : 'mute'}>
                    <FontAwesomeIcon icon={allocation.isDefault ? faStar : faNetworkWired} />
                </IconBadge>
                <CopyOnClick text={`${address}:${allocation.port}`}>
                    <div className={'addr'} title={'Kopiér adresse'}>
                        <span className={'ip'}>{address}</span>
                        <span className={'port'}>:{allocation.port}</span>
                    </div>
                </CopyOnClick>
                {allocation.isDefault ? (
                    <Pill $tone={'accent'}>Primær</Pill>
                ) : (
                    <div className={'actions'}>
                        <Can action={'allocation.update'}>
                            <Btn $variant={'soft'} style={{ height: 34 }} onClick={setPrimaryAllocation}>
                                Gør primær
                            </Btn>
                        </Can>
                        <Can action={'allocation.delete'}>
                            <DeleteAllocationButton allocation={allocation.id} />
                        </Can>
                    </div>
                )}
            </div>
            <InputSpinner visible={loading}>
                <TextInput
                    placeholder={'Note, fx "Lavalink" eller "Web"'}
                    defaultValue={allocation.notes || undefined}
                    onChange={(e) => setAllocationNotes(e.currentTarget.value)}
                    aria-label={'Note'}
                />
            </InputSpinner>
            {allocation.internalAddress && (
                <div className={'internal'}>
                    <span>Intern adresse til BungeeCord/Velocity på samme node:</span>
                    <CopyOnClick text={allocation.internalAddress}>
                        <code title={'Kopiér intern adresse'}>{allocation.internalAddress}</code>
                    </CopyOnClick>
                </div>
            )}
        </Row>
    );
};

export default memo(AllocationRow, isEqual);
