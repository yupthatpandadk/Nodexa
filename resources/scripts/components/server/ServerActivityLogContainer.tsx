import React, { useEffect, useState } from 'react';
import { useActivityLogs } from '@/api/server/activity';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import { useFlashKey } from '@/plugins/useFlash';
import FlashMessageRender from '@/components/FlashMessageRender';
import Spinner from '@/components/elements/Spinner';
import ActivityLogEntry from '@/components/elements/activity/ActivityLogEntry';
import PaginationFooter from '@/components/elements/table/PaginationFooter';
import { ActivityLogFilters } from '@/api/account/activity';
import { Link } from 'react-router-dom';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faHistory, faTimes } from '@fortawesome/free-solid-svg-icons';
import { Btn, Card, Empty, IconBadge, Page, Pill } from '@/components/server/v3ui';
import { PageHeader } from '@/components/server/v3ui';
import useLocationHash from '@/plugins/useLocationHash';

export default () => {
    const { hash } = useLocationHash();
    const { clearAndAddHttpError } = useFlashKey('server:activity');
    const [filters, setFilters] = useState<ActivityLogFilters>({ page: 1, sorts: { timestamp: -1 } });

    const { data, isValidating, error } = useActivityLogs(filters, {
        revalidateOnMount: true,
        revalidateOnFocus: false,
    });

    useEffect(() => {
        setFilters((value) => ({ ...value, filters: { ip: hash.ip, event: hash.event } }));
    }, [hash]);

    useEffect(() => {
        clearAndAddHttpError(error);
    }, [error]);

    const filtered = !!(filters.filters?.event || filters.filters?.ip);

    return (
        <ServerContentBlock title={'Aktivitet'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faHistory} />}
                    title={'Aktivitet'}
                    subtitle={'Alt, der er sket på serveren, og hvem der gjorde det.'}
                >
                    {filtered && (
                        <Link to={'#'} style={{ textDecoration: 'none' }} onClick={() => setFilters((value) => ({ ...value, filters: {} }))}>
                            <Btn $variant={'soft'} type={'button'}>
                                <FontAwesomeIcon icon={faTimes} /> Ryd filter
                            </Btn>
                        </Link>
                    )}
                </PageHeader>
                {filtered && (
                    <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8 }}>
                        {filters.filters?.event && <Pill $tone={'accent'}>Type: {filters.filters.event}</Pill>}
                        {filters.filters?.ip && <Pill $tone={'accent'}>IP: {filters.filters.ip}</Pill>}
                    </div>
                )}
                <FlashMessageRender byKey={'server:activity'} />
                {!data && isValidating ? (
                    <Spinner centered />
                ) : !data?.items.length ? (
                    <Card>
                        <Empty>
                            <IconBadge $tone={'mute'} $size={48}>
                                <FontAwesomeIcon icon={faHistory} />
                            </IconBadge>
                            Der er ingen aktivitet endnu.
                        </Empty>
                    </Card>
                ) : (
                    <Card>
                        {data?.items.map((activity) => (
                            <ActivityLogEntry key={activity.id} activity={activity}>
                                <span />
                            </ActivityLogEntry>
                        ))}
                    </Card>
                )}
                {data && (
                    <PaginationFooter
                        pagination={data.pagination}
                        onPageSelect={(page) => setFilters((value) => ({ ...value, page }))}
                    />
                )}
            </Page>
        </ServerContentBlock>
    );
};
