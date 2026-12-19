import React, { useState } from 'react';
import { Schedule, Task } from '@/api/server/schedules/getServerSchedules';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCode, faFileArchive, faPencilAlt, faToggleOn, faTrashAlt } from '@fortawesome/free-solid-svg-icons';
import deleteScheduleTask from '@/api/server/schedules/deleteScheduleTask';
import { httpErrorToHuman } from '@/api/http';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import TaskDetailsModal from '@/components/server/schedules/TaskDetailsModal';
import Can from '@/components/elements/Can';
import useFlash from '@/plugins/useFlash';
import { ServerContext } from '@/state/server';
import ConfirmationModal from '@/components/elements/ConfirmationModal';
import styled from 'styled-components/macro';
import { Btn, IconBadge, Pill, c } from '@/components/server/v3ui';

interface Props {
    schedule: Schedule;
    task: Task;
}

const getActionDetails = (action: string): [string, any] => {
    switch (action) {
        case 'command':
            return ['Send kommando', faCode];
        case 'power':
            return ['Start, stop eller genstart', faToggleOn];
        case 'backup':
            return ['Lav backup', faFileArchive];
        default:
            return ['Ukendt handling', faCode];
    }
};

const POWER: Record<string, string> = {
    start: 'Start serveren',
    restart: 'Genstart serveren',
    stop: 'Stop serveren',
    kill: 'Tving serveren til at stoppe',
};

const Row = styled.div`
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px 16px;
    padding: 14px 18px;
    border-top: 1px solid ${c.border};

    &:first-child {
        border-top: 0;
    }

    & .grow {
        flex: 1;
        min-width: 200px;
    }

    & .step {
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: ${c.dim};
    }

    & .title {
        display: block;
        margin-top: 1px;
        font-size: 14px;
        font-weight: 600;
        color: ${c.text};
    }

    & code {
        display: inline-block;
        max-width: 100%;
        margin-top: 6px;
        padding: 4px 8px;
        border-radius: 7px;
        border: 1px solid ${c.border};
        background: ${c.bg};
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-size: 12px;
        color: ${c.muted};
        white-space: pre-wrap;
        word-break: break-all;
    }

    & .actions {
        display: flex;
        gap: 6px;
        margin-left: auto;
    }
`;

export default ({ schedule, task }: Props) => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const { clearFlashes, addError } = useFlash();
    const [visible, setVisible] = useState(false);
    const [isLoading, setIsLoading] = useState(false);
    const [isEditing, setIsEditing] = useState(false);
    const appendSchedule = ServerContext.useStoreActions((actions) => actions.schedules.appendSchedule);

    const onConfirmDeletion = () => {
        setIsLoading(true);
        clearFlashes('schedules');
        deleteScheduleTask(uuid, schedule.id, task.id)
            .then(() =>
                appendSchedule({
                    ...schedule,
                    tasks: schedule.tasks.filter((t) => t.id !== task.id),
                })
            )
            .catch((error) => {
                console.error(error);
                setIsLoading(false);
                addError({ message: httpErrorToHuman(error), key: 'schedules' });
            });
    };

    const [title, icon] = getActionDetails(task.action);

    const payload = task.action === 'power' ? POWER[task.payload] || task.payload : task.payload;

    return (
        <Row>
            <SpinnerOverlay visible={isLoading} fixed size={'large'} />
            <TaskDetailsModal
                schedule={schedule}
                task={task}
                visible={isEditing}
                onModalDismissed={() => setIsEditing(false)}
            />
            <ConfirmationModal
                title={'Slet opgave?'}
                buttonText={'Slet opgave'}
                onConfirmed={onConfirmDeletion}
                visible={visible}
                onModalDismissed={() => setVisible(false)}
            >
                Opgaven fjernes fra planlægningen. Det kan ikke fortrydes.
            </ConfirmationModal>
            <IconBadge>
                <FontAwesomeIcon icon={icon} />
            </IconBadge>
            <div className={'grow'}>
                <span className={'step'}>Trin {task.sequenceId}</span>
                <span className={'title'}>{title}</span>
                {task.action === 'backup' && !task.payload ? null : payload ? (
                    <code title={task.action === 'backup' ? 'Filer der ikke kommer med' : undefined}>{payload}</code>
                ) : null}
            </div>
            {task.sequenceId > 1 && task.timeOffset > 0 && <Pill $tone={'mute'}>{task.timeOffset} sek. efter</Pill>}
            {task.continueOnFailure && <Pill $tone={'warn'}>Fortsætter ved fejl</Pill>}
            <Can action={'schedule.update'}>
                <div className={'actions'}>
                    <Btn
                        $icon
                        type={'button'}
                        aria-label={'Redigér opgave'}
                        title={'Redigér'}
                        onClick={() => setIsEditing(true)}
                    >
                        <FontAwesomeIcon icon={faPencilAlt} />
                    </Btn>
                    <Btn
                        $icon
                        $variant={'danger'}
                        type={'button'}
                        aria-label={'Slet opgave'}
                        title={'Slet'}
                        onClick={() => setVisible(true)}
                    >
                        <FontAwesomeIcon icon={faTrashAlt} />
                    </Btn>
                </div>
            </Can>
        </Row>
    );
};
