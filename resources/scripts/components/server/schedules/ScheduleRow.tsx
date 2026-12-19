import React from 'react';
import { Schedule } from '@/api/server/schedules/getServerSchedules';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCalendarAlt } from '@fortawesome/free-solid-svg-icons';
import { format } from 'date-fns';
import { da } from 'date-fns/locale';
import ScheduleCronRow from '@/components/server/schedules/ScheduleCronRow';
import { IconBadge, Pill } from '@/components/server/v3ui';

export default ({ schedule }: { schedule: Schedule }) => (
    <>
        <IconBadge $tone={schedule.isActive ? 'accent' : 'mute'}>
            <FontAwesomeIcon icon={faCalendarAlt} />
        </IconBadge>
        <div className={'grow'}>
            <span className={'title'}>{schedule.name}</span>
            <span className={'sub'}>
                Sidst kørt:{' '}
                {schedule.lastRunAt ? format(schedule.lastRunAt, "d. MMM 'kl.' HH:mm", { locale: da }) : 'aldrig'}
                {schedule.nextRunAt
                    ? ` · Næste: ${format(schedule.nextRunAt, "d. MMM 'kl.' HH:mm", { locale: da })}`
                    : ''}
            </span>
        </div>
        <ScheduleCronRow cron={schedule.cron} />
        <Pill
            $tone={schedule.isProcessing ? 'warn' : schedule.isActive ? 'good' : 'mute'}
            $pulse={schedule.isProcessing}
        >
            {schedule.isProcessing ? 'Kører nu' : schedule.isActive ? 'Aktiv' : 'Slået fra'}
        </Pill>
    </>
);
