import React, { useEffect, useState } from 'react';
import getServerSchedules from '@/api/server/schedules/getServerSchedules';
import { ServerContext } from '@/state/server';
import Spinner from '@/components/elements/Spinner';
import { useHistory, useRouteMatch } from 'react-router-dom';
import FlashMessageRender from '@/components/FlashMessageRender';
import ScheduleRow from '@/components/server/schedules/ScheduleRow';
import { httpErrorToHuman } from '@/api/http';
import EditScheduleModal from '@/components/server/schedules/EditScheduleModal';
import Can from '@/components/elements/Can';
import useFlash from '@/plugins/useFlash';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCalendarAlt, faPlus } from '@fortawesome/free-solid-svg-icons';
import { Btn, Card, Empty, IconBadge, Page, PageHeader, RowCard } from '@/components/server/v3ui';
import ServerContentBlock from '@/components/elements/ServerContentBlock';

export default () => {
    const match = useRouteMatch();
    const history = useHistory();

    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const { clearFlashes, addError } = useFlash();
    const [loading, setLoading] = useState(true);
    const [visible, setVisible] = useState(false);

    const schedules = ServerContext.useStoreState((state) => state.schedules.data);
    const setSchedules = ServerContext.useStoreActions((actions) => actions.schedules.setSchedules);

    useEffect(() => {
        clearFlashes('schedules');
        getServerSchedules(uuid)
            .then((schedules) => setSchedules(schedules))
            .catch((error) => {
                addError({ message: httpErrorToHuman(error), key: 'schedules' });
                console.error(error);
            })
            .then(() => setLoading(false));
    }, []);

    return (
        <ServerContentBlock title={'Planlægning'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faCalendarAlt} />}
                    title={'Planlægning'}
                    subtitle={'Kør opgaver automatisk, fx genstart hver nat eller en backup hver uge.'}
                >
                    <Can action={'schedule.create'}>
                        <Btn $variant={'primary'} type={'button'} onClick={() => setVisible(true)}>
                            <FontAwesomeIcon icon={faPlus} /> Ny planlægning
                        </Btn>
                    </Can>
                </PageHeader>
                <FlashMessageRender byKey={'schedules'} />
                <Can action={'schedule.create'}>
                    <EditScheduleModal visible={visible} onModalDismissed={() => setVisible(false)} />
                </Can>
                {!schedules.length && loading ? (
                    <Spinner size={'large'} centered />
                ) : schedules.length === 0 ? (
                    <Card>
                        <Empty>
                            <IconBadge $tone={'mute'} $size={48}>
                                <FontAwesomeIcon icon={faCalendarAlt} />
                            </IconBadge>
                            Der er ingen planlagte opgaver endnu.
                        </Empty>
                    </Card>
                ) : (
                    <div style={{ display: 'grid', gap: 10 }}>
                        {schedules.map((schedule) => (
                            <RowCard
                                as={'a'}
                                $clickable
                                key={schedule.id}
                                href={`${match.url}/${schedule.id}`}
                                onClick={(e: any) => {
                                    e.preventDefault();
                                    history.push(`${match.url}/${schedule.id}`);
                                }}
                            >
                                <ScheduleRow schedule={schedule} />
                            </RowCard>
                        ))}
                    </div>
                )}
            </Page>
        </ServerContentBlock>
    );
};
