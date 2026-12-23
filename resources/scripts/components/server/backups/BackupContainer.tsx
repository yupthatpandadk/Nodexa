import React, { useContext, useEffect, useState } from 'react';
import Spinner from '@/components/elements/Spinner';
import useFlash from '@/plugins/useFlash';
import Can from '@/components/elements/Can';
import { AutoBackupCard } from '@/components/server/nodexa/AutoBackupContainer';
import CreateBackupButton from '@/components/server/backups/CreateBackupButton';
import FlashMessageRender from '@/components/FlashMessageRender';
import BackupRow from '@/components/server/backups/BackupRow';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArchive } from '@fortawesome/free-solid-svg-icons';
import { Card, Empty, IconBadge, Meter, Page, PageHeader } from '@/components/server/v3ui';
import getServerBackups, { Context as ServerBackupContext } from '@/api/swr/getServerBackups';
import { ServerContext } from '@/state/server';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Pagination from '@/components/elements/Pagination';

const BackupContainer = () => {
    const { page, setPage } = useContext(ServerBackupContext);
    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const { data: backups, error, isValidating, mutate } = getServerBackups();
    const dailyBackups = ServerContext.useStoreState((state) => !!state.server.data?.addons?.['daily-backups']);
    const pending = !!backups?.items.some((b) => b.completedAt === null);

    // The node also sends a websocket event when a backup is done, but that can be
    // missed (socket reconnecting, page opened later). Check every few seconds while
    // a backup is running, so it never stays on "Backuppen laves nu…".
    useEffect(() => {
        if (!pending) return;
        const timer = window.setInterval(() => mutate(), 4000);

        return () => window.clearInterval(timer);
    }, [pending]);

    const backupLimit = ServerContext.useStoreState((state) => state.server.data!.featureLimits.backups);

    useEffect(() => {
        if (!error) {
            clearFlashes('backups');

            return;
        }

        clearAndAddHttpError({ error, key: 'backups' });
    }, [error]);

    if (!backups || (error && isValidating)) {
        return <Spinner size={'large'} centered />;
    }

    const canCreate = backupLimit > 0 && backupLimit > backups.backupCount;

    return (
        <ServerContentBlock title={'Backups'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faArchive} />}
                    title={'Backups'}
                    subtitle={
                        backupLimit > 0
                            ? `${backups.backupCount} af ${backupLimit} backups brugt`
                            : 'Din pakke indeholder ikke backups.'
                    }
                >
                    <Can action={'backup.create'}>{canCreate && <CreateBackupButton />}</Can>
                </PageHeader>
                {backupLimit > 0 && (
                    <Meter $value={(backups.backupCount / backupLimit) * 100} style={{ margin: '-4px 4px 0' }} />
                )}
                <FlashMessageRender byKey={'backups'} />
                <Pagination data={backups} onPageSelect={setPage}>
                    {({ items }) =>
                        !items.length ? (
                            !backupLimit ? null : (
                                <Card>
                                    <Empty>
                                        <IconBadge $tone={'mute'} $size={48}>
                                            <FontAwesomeIcon icon={faArchive} />
                                        </IconBadge>
                                        {page > 1
                                            ? 'Der er ikke flere backups. Gå en side tilbage.'
                                            : 'Der er ingen backups endnu. Lav en, før du laver store ændringer.'}
                                    </Empty>
                                </Card>
                            )
                        ) : (
                            <div style={{ display: 'grid', gap: 10 }}>
                                {items.map((backup) => (
                                    <BackupRow key={backup.uuid} backup={backup} />
                                ))}
                            </div>
                        )
                    }
                </Pagination>
                {dailyBackups && backupLimit > 0 && (
                    <Can action={'schedule.read'}>
                        <AutoBackupCard />
                    </Can>
                )}
            </Page>
        </ServerContentBlock>
    );
};

export default () => {
    const [page, setPage] = useState<number>(1);
    return (
        <ServerBackupContext.Provider value={{ page, setPage }}>
            <BackupContainer />
        </ServerBackupContext.Provider>
    );
};
