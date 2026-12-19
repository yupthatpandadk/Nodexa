import React from 'react';
import { Link } from 'react-router-dom';
import Tooltip from '@/components/elements/tooltip/Tooltip';
import Translate from '@/components/elements/Translate';
import { format, formatDistanceToNowStrict } from 'date-fns';
import { ActivityLog } from '@definitions/user';
import ActivityLogMetaButton from '@/components/elements/activity/ActivityLogMetaButton';
import { FolderOpenIcon, TerminalIcon } from '@heroicons/react/solid';
import { da } from 'date-fns/locale';
import style from './style.module.css';
import Avatar from '@/components/Avatar';
import useLocationHash from '@/plugins/useLocationHash';
import { getObjectKeys, isObject } from '@/lib/objects';

interface Props {
    activity: ActivityLog;
    children?: React.ReactNode;
}

export function wrapProperties(value: unknown): any {
    if (value === null || typeof value === 'string' || typeof value === 'number') {
        return `<strong>${String(value)}</strong>`;
    }

    if (isObject(value)) {
        return getObjectKeys(value).reduce((obj, key) => {
            if (key === 'count' || (typeof key === 'string' && key.endsWith('_count'))) {
                return { ...obj, [key]: value[key] };
            }
            return { ...obj, [key]: wrapProperties(value[key]) };
        }, {} as Record<string, unknown>);
    }

    if (Array.isArray(value)) {
        return value.map(wrapProperties);
    }

    return value;
}

export default ({ activity, children }: Props) => {
    const { pathTo } = useLocationHash();
    const actor = activity.relationships.actor;
    const properties = wrapProperties(activity.properties);

    return (
        <div className={style.entry}>
            <div className={style.avatar}>
                <Avatar name={actor?.uuid || 'system'} />
            </div>
            <div className={'flex-1 min-w-0'}>
                <p className={style.description}>
                    <Translate ns={'activity'} values={properties} i18nKey={activity.event.replace(':', '.')} />
                </p>
                <div className={style.meta}>
                    <Tooltip placement={'top'} content={actor?.email || 'System'}>
                        <span className={style.actor}>{actor?.username || 'System'}</span>
                    </Tooltip>
                    <span className={style.dot} />
                    <Tooltip
                        placement={'top'}
                        content={format(activity.timestamp, 'd. MMMM yyyy HH:mm:ss', { locale: da })}
                    >
                        <span>{formatDistanceToNowStrict(activity.timestamp, { addSuffix: true, locale: da })}</span>
                    </Tooltip>
                    {activity.ip && (
                        <>
                            <span className={style.dot} />
                            <Link to={`#${pathTo({ ip: activity.ip })}`} className={style.link}>
                                {activity.ip}
                            </Link>
                        </>
                    )}
                    <span className={style.dot} />
                    <Link
                        to={`#${pathTo({ event: activity.event })}`}
                        className={style.event}
                        title={'Vis kun denne type'}
                    >
                        {activity.event}
                    </Link>
                    <span className={style.icons}>
                        {activity.isApi && (
                            <Tooltip placement={'top'} content={'Via API-nøgle'}>
                                <TerminalIcon />
                            </Tooltip>
                        )}
                        {activity.event.startsWith('server:sftp.') && (
                            <Tooltip placement={'top'} content={'Via SFTP'}>
                                <FolderOpenIcon />
                            </Tooltip>
                        )}
                        {children}
                    </span>
                </div>
            </div>
            {activity.hasAdditionalMetadata && <ActivityLogMetaButton meta={activity.properties} />}
        </div>
    );
};
