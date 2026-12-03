import React, { useEffect, useState } from 'react';
import { ServerContext } from '@/state/server';
import { Actions, useStoreActions, useStoreState } from 'easy-peasy';
import { ApplicationStore } from '@/state';
import Spinner from '@/components/elements/Spinner';
import AddSubuserButton from '@/components/server/users/AddSubuserButton';
import UserRow from '@/components/server/users/UserRow';
import FlashMessageRender from '@/components/FlashMessageRender';
import getServerSubusers from '@/api/server/users/getServerSubusers';
import { httpErrorToHuman } from '@/api/http';
import Can from '@/components/elements/Can';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faUsers } from '@fortawesome/free-solid-svg-icons';
import { Card, Empty, IconBadge, Page, PageHeader } from '@/components/server/v3ui';

export default () => {
    const [loading, setLoading] = useState(true);

    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const subusers = ServerContext.useStoreState((state) => state.subusers.data);
    const setSubusers = ServerContext.useStoreActions((actions) => actions.subusers.setSubusers);

    const permissions = useStoreState((state: ApplicationStore) => state.permissions.data);
    const getPermissions = useStoreActions((actions: Actions<ApplicationStore>) => actions.permissions.getPermissions);
    const { addError, clearFlashes } = useStoreActions((actions: Actions<ApplicationStore>) => actions.flashes);

    useEffect(() => {
        clearFlashes('users');
        getServerSubusers(uuid)
            .then((subusers) => {
                setSubusers(subusers);
                setLoading(false);
            })
            .catch((error) => {
                console.error(error);
                addError({ key: 'users', message: httpErrorToHuman(error) });
            });
    }, []);

    useEffect(() => {
        getPermissions().catch((error) => {
            addError({ key: 'users', message: httpErrorToHuman(error) });
            console.error(error);
        });
    }, []);

    if (!subusers.length && (loading || !Object.keys(permissions).length)) {
        return <Spinner size={'large'} centered />;
    }

    return (
        <ServerContentBlock title={'Brugere'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faUsers} />}
                    title={'Brugere'}
                    subtitle={'Giv venner eller kollegaer adgang til netop denne server med de rettigheder, du vælger.'}
                >
                    <Can action={'user.create'}>
                        <AddSubuserButton />
                    </Can>
                </PageHeader>
                <FlashMessageRender byKey={'users'} />
                {!subusers.length ? (
                    <Card>
                        <Empty>
                            <IconBadge $tone={'mute'} $size={48}>
                                <FontAwesomeIcon icon={faUsers} />
                            </IconBadge>
                            Der er ingen andre brugere på serveren endnu.
                        </Empty>
                    </Card>
                ) : (
                    <div style={{ display: 'grid', gap: 10 }}>
                        {subusers.map((subuser) => (
                            <UserRow key={subuser.uuid} subuser={subuser} />
                        ))}
                    </div>
                )}
            </Page>
        </ServerContentBlock>
    );
};
