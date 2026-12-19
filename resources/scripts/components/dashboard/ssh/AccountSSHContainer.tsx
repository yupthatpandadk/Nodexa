import React, { useEffect } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faKey, faPlus, faTerminal } from '@fortawesome/free-solid-svg-icons';
import { format } from 'date-fns';
import { da } from 'date-fns/locale';
import FlashMessageRender from '@/components/FlashMessageRender';
import PageContentBlock from '@/components/elements/PageContentBlock';
import Spinner from '@/components/elements/Spinner';
import { useSSHKeys } from '@/api/account/ssh-keys';
import { useFlashKey } from '@/plugins/useFlash';
import CreateSSHKeyForm from '@/components/dashboard/ssh/CreateSSHKeyForm';
import DeleteSSHKeyButton from '@/components/dashboard/ssh/DeleteSSHKeyButton';
import { AccountColumns } from '@/components/dashboard/AccountApiContainer';
import { Card, Empty, IconBadge, MetaItem, Page, PageHeader, RowCard, SectionCard } from '@/components/server/v3ui';

export default () => {
    const { clearAndAddHttpError } = useFlashKey('account');
    const { data, isValidating, error } = useSSHKeys({
        revalidateOnMount: true,
        revalidateOnFocus: false,
    });

    useEffect(() => {
        clearAndAddHttpError(error);
    }, [error]);

    return (
        <PageContentBlock title={'SSH-nøgler'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faTerminal} />}
                    title={'SSH-nøgler'}
                    subtitle={'Log ind på dine servere via SFTP med en nøgle i stedet for adgangskode.'}
                />
                <FlashMessageRender byKey={'account'} />
                <AccountColumns>
                    <SectionCard
                        icon={<FontAwesomeIcon icon={faPlus} />}
                        title={'Tilføj SSH-nøgle'}
                        subtitle={'Indsæt den offentlige del af nøglen.'}
                    >
                        <CreateSSHKeyForm />
                    </SectionCard>
                    <div style={{ display: 'grid', gap: 10 }}>
                        {!data ? (
                            <Card>
                                <Empty>
                                    {isValidating ? <Spinner size={'small'} /> : 'Kunne ikke hente nøglerne.'}
                                </Empty>
                            </Card>
                        ) : !data.length ? (
                            <Card>
                                <Empty>
                                    <IconBadge $tone={'mute'} $size={48}>
                                        <FontAwesomeIcon icon={faKey} />
                                    </IconBadge>
                                    Du har ingen SSH-nøgler endnu.
                                </Empty>
                            </Card>
                        ) : (
                            data.map((key) => (
                                <RowCard key={key.fingerprint}>
                                    <IconBadge>
                                        <FontAwesomeIcon icon={faKey} />
                                    </IconBadge>
                                    <div className={'grow'}>
                                        <span className={'title'}>{key.name}</span>
                                        <span
                                            className={'sub'}
                                            style={{ fontFamily: 'ui-monospace, SFMono-Regular, Menlo, monospace' }}
                                        >
                                            SHA256:{key.fingerprint}
                                        </span>
                                    </div>
                                    <MetaItem label={'Tilføjet'}>
                                        {format(key.createdAt, 'd. MMM yyyy HH:mm', { locale: da })}
                                    </MetaItem>
                                    <DeleteSSHKeyButton name={key.name} fingerprint={key.fingerprint} />
                                </RowCard>
                            ))
                        )}
                    </div>
                </AccountColumns>
            </Page>
        </PageContentBlock>
    );
};
