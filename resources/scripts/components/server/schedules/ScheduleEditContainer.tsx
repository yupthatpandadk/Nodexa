import React, { useCallback, useEffect, useState } from 'react';
import { useHistory, useParams } from 'react-router-dom';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCalendarAlt, faPencilAlt, faTasks } from '@fortawesome/free-solid-svg-icons';
import { format } from 'date-fns';
import { da } from 'date-fns/locale';
import isEqual from 'react-fast-compare';
import getServerSchedule from '@/api/server/schedules/getServerSchedule';
import Spinner from '@/components/elements/Spinner';
import FlashMessageRender from '@/components/FlashMessageRender';
import EditScheduleModal from '@/components/server/schedules/EditScheduleModal';
import NewTaskButton from '@/components/server/schedules/NewTaskButton';
import DeleteScheduleButton from '@/components/server/schedules/DeleteScheduleButton';
import ScheduleTaskRow from '@/components/server/schedules/ScheduleTaskRow';
import ScheduleCronRow from '@/components/server/schedules/ScheduleCronRow';
import RunScheduleButton from '@/components/server/schedules/RunScheduleButton';
import Can from '@/components/elements/Can';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import useFlash from '@/plugins/useFlash';
import { ServerContext } from '@/state/server';
import {
    Btn,
    Card,
    CardHead,
    Empty,
    IconBadge,
    MetaItem,
    Page,
    PageHeader,
    Pill,
    SectionCard,
} from '@/components/server/v3ui';

interface Params {
    id: string;
}

const when = (date: Date | null) => (date ? format(date, "d. MMM 'kl.' HH:mm", { locale: da }) : '–');

export default () => {
    const history = useHistory();
    const { id: scheduleId } = useParams<Params>();

    const id = ServerContext.useStoreState((state) => state.server.data!.id);
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);

    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const [isLoading, setIsLoading] = useState(true);
    const [showEditModal, setShowEditModal] = useState(false);

    const schedule = ServerContext.useStoreState(
        (st) => st.schedules.data.find((s) => s.id === Number(scheduleId)),
        isEqual
    );
    const appendSchedule = ServerContext.useStoreActions((actions) => actions.schedules.appendSchedule);

    useEffect(() => {
        if (schedule?.id === Number(scheduleId)) {
            setIsLoading(false);
            return;
        }

        clearFlashes('schedules');
        getServerSchedule(uuid, Number(scheduleId))
            .then((schedule) => appendSchedule(schedule))
            .catch((error) => {
                console.error(error);
                clearAndAddHttpError({ error, key: 'schedules' });
            })
            .then(() => setIsLoading(false));
    }, [scheduleId]);

    const toggleEditModal = useCallback(() => {
        setShowEditModal((s) => !s);
    }, []);

    if (!schedule || isLoading) {
        return (
            <ServerContentBlock title={'Planlægning'}>
                <FlashMessageRender byKey={'schedules'} />
                <Spinner size={'large'} centered />
            </ServerContentBlock>
        );
    }

    const tasks = [...schedule.tasks].sort((a, b) => a.sequenceId - b.sequenceId);

    return (
        <ServerContentBlock title={schedule.name}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faCalendarAlt} />}
                    title={schedule.name}
                    subtitle={
                        schedule.isProcessing ? (
                            <Pill $tone={'warn'} $pulse>
                                Kører nu
                            </Pill>
                        ) : schedule.isActive ? (
                            <Pill $tone={'good'}>Aktiv</Pill>
                        ) : (
                            <Pill $tone={'mute'}>Slået fra</Pill>
                        )
                    }
                >
                    <Can action={'schedule.update'}>
                        {tasks.length > 0 && <RunScheduleButton schedule={schedule} />}
                        <Btn type={'button'} onClick={toggleEditModal}>
                            <FontAwesomeIcon icon={faPencilAlt} /> Redigér
                        </Btn>
                    </Can>
                </PageHeader>
                <FlashMessageRender byKey={'schedules'} />
                <SectionCard icon={<FontAwesomeIcon icon={faCalendarAlt} />} title={'Hvornår'}>
                    <div style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: '16px 28px' }}>
                        <ScheduleCronRow cron={schedule.cron} />
                        <div style={{ display: 'flex', gap: 28 }}>
                            <MetaItem label={'Sidst kørt'}>{when(schedule.lastRunAt)}</MetaItem>
                            <MetaItem label={'Næste kørsel'}>
                                {schedule.isActive ? when(schedule.nextRunAt) : '–'}
                            </MetaItem>
                        </div>
                    </div>
                </SectionCard>
                <Card>
                    <CardHead>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                            <IconBadge $size={36}>
                                <FontAwesomeIcon icon={faTasks} />
                            </IconBadge>
                            <div>
                                <h2>Opgaver</h2>
                                <small>Køres i rækkefølge, når planlægningen starter.</small>
                            </div>
                        </div>
                        <Can action={'schedule.update'}>
                            <NewTaskButton schedule={schedule} />
                        </Can>
                    </CardHead>
                    {tasks.length > 0 ? (
                        tasks.map((task) => (
                            <ScheduleTaskRow key={`${schedule.id}_${task.id}`} task={task} schedule={schedule} />
                        ))
                    ) : (
                        <Empty>
                            <IconBadge $tone={'mute'} $size={48}>
                                <FontAwesomeIcon icon={faTasks} />
                            </IconBadge>
                            Planlægningen har ingen opgaver endnu. Tilføj en, fx en genstart eller en backup.
                        </Empty>
                    )}
                </Card>
                <EditScheduleModal visible={showEditModal} schedule={schedule} onModalDismissed={toggleEditModal} />
                <Can action={'schedule.delete'}>
                    <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
                        <DeleteScheduleButton
                            scheduleId={schedule.id}
                            onDeleted={() => history.push(`/server/${id}/schedules`)}
                        />
                    </div>
                </Can>
            </Page>
        </ServerContentBlock>
    );
};
