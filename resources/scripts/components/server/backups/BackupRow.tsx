import React from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArchive, faEllipsisH, faExclamationTriangle, faLock } from '@fortawesome/free-solid-svg-icons';
import { da } from 'date-fns/locale';
import { IconBadge, MetaItem, Pill, RowCard } from '@/components/server/v3ui';
import { format, formatDistanceToNow } from 'date-fns';
import Spinner from '@/components/elements/Spinner';
import { bytesToString } from '@/lib/formatters';
import Can from '@/components/elements/Can';
import useWebsocketEvent from '@/plugins/useWebsocketEvent';
import BackupContextMenu from '@/components/server/backups/BackupContextMenu';
import getServerBackups from '@/api/swr/getServerBackups';
import { ServerBackup } from '@/api/server/types';
import { SocketEvent } from '@/components/server/events';

interface Props {
    backup: ServerBackup;
    className?: string;
}

export default ({ backup, className }: Props) => {
    const { mutate } = getServerBackups();

    useWebsocketEvent(`${SocketEvent.BACKUP_COMPLETED}:${backup.uuid}` as SocketEvent, (data) => {
        try {
            const parsed = JSON.parse(data);

            mutate(
                (data) =>
                    data && {
                        ...data,
                        items: data.items.map((b) =>
                            b.uuid !== backup.uuid
                                ? b
                                : {
                                      ...b,
                                      isSuccessful: parsed.is_successful !== false,
                                      checksum: (parsed.checksum_type || '') + ':' + (parsed.checksum || ''),
                                      bytes: parsed.file_size || 0,
                                      completedAt: new Date(),
                                  }
                        ),
                    },
                false
            );
            // Fetch the stored values too (size, checksum, lock).
            mutate();
        } catch (e) {
            console.warn(e);
        }
    });

    const done = backup.completedAt !== null;
    const failed = done && !backup.isSuccessful;

    return (
        <RowCard className={className}>
            <IconBadge $tone={failed ? 'bad' : backup.isLocked ? 'warn' : done ? 'accent' : 'mute'}>
                {done ? (
                    <FontAwesomeIcon icon={failed ? faExclamationTriangle : backup.isLocked ? faLock : faArchive} />
                ) : (
                    <Spinner size={'small'} />
                )}
            </IconBadge>
            <div className={'grow'}>
                <span className={'title'}>{backup.name}</span>
                <span className={'sub'} style={{ fontFamily: 'ui-monospace, SFMono-Regular, Menlo, monospace' }}>
                    {done ? backup.checksum || '–' : 'Backuppen laves nu…'}
                </span>
            </div>
            {failed ? (
                <Pill $tone={'bad'}>Fejlede</Pill>
            ) : !done ? (
                <Pill $tone={'warn'} $pulse>
                    I gang
                </Pill>
            ) : backup.isLocked ? (
                <Pill $tone={'warn'}>Låst</Pill>
            ) : null}
            <div style={{ display: 'flex', gap: 22 }}>
                {done && backup.isSuccessful && <MetaItem label={'Størrelse'}>{bytesToString(backup.bytes)}</MetaItem>}
                <MetaItem label={'Oprettet'}>
                    <span title={format(backup.createdAt, 'd. MMMM yyyy HH:mm:ss', { locale: da })}>
                        {formatDistanceToNow(backup.createdAt, { addSuffix: true, locale: da })}
                    </span>
                </MetaItem>
            </div>
            <Can action={['backup.download', 'backup.restore', 'backup.delete']} matchAny>
                <div style={{ marginLeft: 'auto' }}>
                    {!done ? (
                        <div style={{ width: 38, visibility: 'hidden' }}>
                            <FontAwesomeIcon icon={faEllipsisH} />
                        </div>
                    ) : (
                        <BackupContextMenu backup={backup} />
                    )}
                </div>
            </Can>
        </RowCard>
    );
};
