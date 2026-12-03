import React, { useEffect, useState } from 'react';
import getServerDatabases from '@/api/server/databases/getServerDatabases';
import { ServerContext } from '@/state/server';
import { httpErrorToHuman } from '@/api/http';
import FlashMessageRender from '@/components/FlashMessageRender';
import DatabaseRow from '@/components/server/databases/DatabaseRow';
import Spinner from '@/components/elements/Spinner';
import CreateDatabaseButton from '@/components/server/databases/CreateDatabaseButton';
import Can from '@/components/elements/Can';
import useFlash from '@/plugins/useFlash';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faDatabase } from '@fortawesome/free-solid-svg-icons';
import { Card, CardHead, Empty, IconBadge, Meter, Muted, Page } from '@/components/server/v3ui';
import Fade from '@/components/elements/Fade';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import { useDeepMemoize } from '@/plugins/useDeepMemoize';
import DatabaseBrowser from '@/components/server/databases/DatabaseBrowser';

export default () => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const databaseLimit = ServerContext.useStoreState((state) => state.server.data!.featureLimits.databases);

    const { addError, clearFlashes } = useFlash();
    const [loading, setLoading] = useState(true);
    const [selectedDatabase, setSelectedDatabase] = useState<any | null>(null);

    const databases = useDeepMemoize(ServerContext.useStoreState((state) => state.databases.data));
    const setDatabases = ServerContext.useStoreActions((state) => state.databases.setDatabases);

    useEffect(() => {
        setLoading(!databases.length);
        clearFlashes('databases');

        getServerDatabases(uuid)
            .then((databases) => setDatabases(databases))
            .catch((error) => {
                console.error(error);
                addError({ key: 'databases', message: httpErrorToHuman(error) });
            })
            .then(() => setLoading(false));
    }, []);

    if (selectedDatabase) {
        return (
            <ServerContentBlock title={'Database Manager'}>
                <DatabaseBrowser database={selectedDatabase} onBack={() => setSelectedDatabase(null)} />
            </ServerContentBlock>
        );
    }

    return (
        <ServerContentBlock title={'Databaser'}>
            <Page>
                <FlashMessageRender byKey={'databases'} />
                <Card>
                    <CardHead style={{ padding: '16px 18px', flexWrap: 'wrap' }}>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                            <IconBadge $size={42}>
                                <FontAwesomeIcon icon={faDatabase} />
                            </IconBadge>
                            <div>
                                <h2 style={{ fontSize: 18 }}>Databaser</h2>
                                <Muted style={{ fontSize: 12 }}>
                                    {databaseLimit > 0
                                        ? `${databases.length} af ${databaseLimit} databaser brugt`
                                        : 'Der kan ikke oprettes databaser på denne server.'}
                                </Muted>
                            </div>
                        </div>
                        <Can action={'database.create'}>
                            {databaseLimit > 0 && databaseLimit !== databases.length && <CreateDatabaseButton />}
                        </Can>
                    </CardHead>
                    {databaseLimit > 0 && (
                        <div style={{ padding: '0 18px 16px' }}>
                            <Meter $value={(databases.length / databaseLimit) * 100} />
                        </div>
                    )}
                </Card>
                {!databases.length && loading ? (
                    <Spinner size={'large'} centered />
                ) : (
                    <Fade timeout={150}>
                        <div style={{ display: 'grid', gap: 10 }}>
                            {databases.length > 0 ? (
                                databases.map((database) => (
                                    <DatabaseRow
                                        key={database.id}
                                        database={database}
                                        onManage={() => setSelectedDatabase(database)}
                                    />
                                ))
                            ) : (
                                <Card>
                                    <Empty>
                                        <IconBadge $tone={'mute'} $size={48}>
                                            <FontAwesomeIcon icon={faDatabase} />
                                        </IconBadge>
                                        {databaseLimit > 0
                                            ? 'Du har ingen databaser endnu. Opret en med knappen ovenfor.'
                                            : 'Din pakke indeholder ikke databaser.'}
                                    </Empty>
                                </Card>
                            )}
                        </div>
                    </Fade>
                )}
            </Page>
        </ServerContentBlock>
    );
};
