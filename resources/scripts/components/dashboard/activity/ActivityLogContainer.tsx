import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faHistory, faTimes } from '@fortawesome/free-solid-svg-icons';
import { DesktopComputerIcon } from '@heroicons/react/solid';
import { ActivityLogFilters, useActivityLogs } from '@/api/account/activity';
import { useFlashKey } from '@/plugins/useFlash';
import PageContentBlock from '@/components/elements/PageContentBlock';
import FlashMessageRender from '@/components/FlashMessageRender';
import PaginationFooter from '@/components/elements/table/PaginationFooter';
import Spinner from '@/components/elements/Spinner';
import ActivityLogEntry from '@/components/elements/activity/ActivityLogEntry';
import Tooltip from '@/components/elements/tooltip/Tooltip';
import useLocationHash from '@/plugins/useLocationHash';
import { useHistory } from 'react-router-dom';
import { Btn, Card, Empty, IconBadge, Page, PageHeader } from '@/components/server/v3ui';

export default () => {
    const { hash } = useLocationHash();
    const history = useHistory();
    const { clearAndAddHttpError } = useFlashKey('account');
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
        <PageContentBlock title={'Aktivitetslog'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faHistory} />}
                    title={'Aktivitetslog'}
                    subtitle={
                        filtered
                            ? `Viser kun ${filters.filters?.event ? `"${filters.filters.event}"` : ''}${
                                  filters.filters?.event && filters.filters?.ip ? ' fra ' : ''
                              }${filters.filters?.ip ? `IP ${filters.filters.ip}` : ''}.`
                            : 'Logins og ændringer på din konto, og hvorfra de skete.'
                    }
                >
                    {filtered && (
                        <Btn
                            type={'button'}
                            onClick={() => {
                                history.replace({ ...history.location, hash: '' });
                                setFilters((value) => ({ ...value, page: 1, filters: {} }));
                            }}
                        >
                            <FontAwesomeIcon icon={faTimes} /> Ryd filter
                        </Btn>
                    )}
                </PageHeader>
                <FlashMessageRender byKey={'account'} />
                {!data && isValidating ? (
                    <Spinner centered />
                ) : !data?.items.length ? (
                    <Card>
                        <Empty>
                            <IconBadge $tone={'mute'} $size={48}>
                                <FontAwesomeIcon icon={faHistory} />
                            </IconBadge>
                            {filtered ? 'Ingen aktivitet matcher filteret.' : 'Der er ingen aktivitet endnu.'}
                        </Empty>
                    </Card>
                ) : (
                    <Card>
                        {data.items.map((activity) => (
                            <ActivityLogEntry key={activity.id} activity={activity}>
                                {typeof activity.properties.useragent === 'string' && (
                                    <Tooltip content={activity.properties.useragent} placement={'top'}>
                                        <span>
                                            <DesktopComputerIcon />
                                        </span>
                                    </Tooltip>
                                )}
                            </ActivityLogEntry>
                        ))}
                    </Card>
                )}
                {data && data.pagination.totalPages > 1 && (
                    <PaginationFooter
                        pagination={data.pagination}
                        onPageSelect={(page) => setFilters((value) => ({ ...value, page }))}
                    />
                )}
            </Page>
        </PageContentBlock>
    );
};
