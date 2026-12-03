import React, { useEffect, useState } from 'react';
import Spinner from '@/components/elements/Spinner';
import { useFlashKey } from '@/plugins/useFlash';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import { ServerContext } from '@/state/server';
import AllocationRow from '@/components/server/network/AllocationRow';
import createServerAllocation from '@/api/server/network/createServerAllocation';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faNetworkWired, faPlus } from '@fortawesome/free-solid-svg-icons';
import { Btn, Meter, Page, PageHeader } from '@/components/server/v3ui';
import Can from '@/components/elements/Can';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import getServerAllocations from '@/api/swr/getServerAllocations';
import isEqual from 'react-fast-compare';
import { useDeepCompareEffect } from '@/plugins/useDeepCompareEffect';

const NetworkContainer = () => {
    const [loading, setLoading] = useState(false);
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const allocationLimit = ServerContext.useStoreState((state) => state.server.data!.featureLimits.allocations);
    const allocations = ServerContext.useStoreState((state) => state.server.data!.allocations, isEqual);
    const setServerFromState = ServerContext.useStoreActions((actions) => actions.server.setServerFromState);

    const { clearFlashes, clearAndAddHttpError } = useFlashKey('server:network');
    const { data, error, mutate } = getServerAllocations();

    useEffect(() => {
        mutate(allocations);
    }, []);

    useEffect(() => {
        clearAndAddHttpError(error);
    }, [error]);

    useDeepCompareEffect(() => {
        if (!data) return;

        setServerFromState((state) => ({ ...state, allocations: data }));
    }, [data]);

    const onCreateAllocation = () => {
        clearFlashes();

        setLoading(true);
        createServerAllocation(uuid)
            .then((allocation) => {
                setServerFromState((s) => ({ ...s, allocations: s.allocations.concat(allocation) }));
                return mutate(data?.concat(allocation), false);
            })
            .catch((error) => clearAndAddHttpError(error))
            .then(() => setLoading(false));
    };

    const canCreate = !!data && allocationLimit > 0 && allocationLimit > data.length;

    return (
        <ServerContentBlock showFlashKey={'server:network'} title={'Netværk'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faNetworkWired} />}
                    title={'Netværk'}
                    subtitle={
                        allocationLimit > 0 && data
                            ? `${data.length} af ${allocationLimit} porte brugt. Den primære port er den, serveren starter på.`
                            : 'Porte, som serveren kan bruge.'
                    }
                >
                    {canCreate && (
                        <Can action={'allocation.create'}>
                            <Btn $variant={'primary'} onClick={onCreateAllocation} disabled={loading}>
                                <FontAwesomeIcon icon={faPlus} /> Tilføj port
                            </Btn>
                        </Can>
                    )}
                </PageHeader>
                {allocationLimit > 0 && data && (
                    <Meter $value={(data.length / allocationLimit) * 100} style={{ margin: '-4px 4px 0' }} />
                )}
                <SpinnerOverlay visible={loading} />
                {!data ? (
                    <Spinner size={'large'} centered />
                ) : (
                    <div style={{ display: 'grid', gap: 10 }}>
                        {[...data]
                            .sort((a, b) => Number(b.isDefault) - Number(a.isDefault))
                            .map((allocation) => (
                                <AllocationRow key={`${allocation.ip}:${allocation.port}`} allocation={allocation} />
                            ))}
                    </div>
                )}
            </Page>
        </ServerContentBlock>
    );
};

export default NetworkContainer;
