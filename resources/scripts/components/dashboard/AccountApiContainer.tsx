import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCode, faKey, faPlus, faTrashAlt } from '@fortawesome/free-solid-svg-icons';
import { format } from 'date-fns';
import { da } from 'date-fns/locale';
import CreateApiKeyForm from '@/components/dashboard/forms/CreateApiKeyForm';
import getApiKeys, { ApiKey } from '@/api/account/getApiKeys';
import deleteApiKey from '@/api/account/deleteApiKey';
import FlashMessageRender from '@/components/FlashMessageRender';
import PageContentBlock from '@/components/elements/PageContentBlock';
import Spinner from '@/components/elements/Spinner';
import { Dialog } from '@/components/elements/dialog';
import { useFlashKey } from '@/plugins/useFlash';
import Code from '@/components/elements/Code';
import {
    Btn,
    Card,
    Empty,
    IconBadge,
    MetaItem,
    Page,
    PageHeader,
    RowCard,
    SectionCard,
} from '@/components/server/v3ui';
import styled from 'styled-components/macro';

export const AccountColumns = styled.div`
    display: grid;
    gap: 14px;
    align-items: start;

    @media (min-width: 1024px) {
        grid-template-columns: minmax(0, 380px) minmax(0, 1fr);
    }
`;

const formatDate = (date: Date) => format(date, 'd. MMM yyyy HH:mm', { locale: da });

export default () => {
    const [deleteIdentifier, setDeleteIdentifier] = useState('');
    const [keys, setKeys] = useState<ApiKey[]>([]);
    const [loading, setLoading] = useState(true);
    const { clearAndAddHttpError } = useFlashKey('account');

    useEffect(() => {
        getApiKeys()
            .then((keys) => setKeys(keys))
            .catch((error) => clearAndAddHttpError(error))
            .then(() => setLoading(false));
    }, []);

    const doDeletion = (identifier: string) => {
        clearAndAddHttpError();
        deleteApiKey(identifier)
            .then(() => setKeys((s) => s.filter((key) => key.identifier !== identifier)))
            .catch((error) => clearAndAddHttpError(error))
            .then(() => setDeleteIdentifier(''));
    };

    return (
        <PageContentBlock title={'API-nøgler'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faCode} />}
                    title={'API-nøgler'}
                    subtitle={'Giv scripts og værktøjer adgang til din konto via Nodexas API.'}
                />
                <FlashMessageRender byKey={'account'} />
                <Dialog.Confirm
                    title={'Slet API-nøgle?'}
                    confirm={'Slet nøgle'}
                    open={!!deleteIdentifier}
                    onClose={() => setDeleteIdentifier('')}
                    onConfirmed={() => doDeletion(deleteIdentifier)}
                >
                    Alt, der bruger nøglen <Code>{deleteIdentifier}</Code>, mister adgangen med det samme.
                </Dialog.Confirm>
                <AccountColumns>
                    <SectionCard
                        icon={<FontAwesomeIcon icon={faPlus} />}
                        title={'Ny API-nøgle'}
                        subtitle={'Nøglen vises kun én gang.'}
                    >
                        <CreateApiKeyForm onKeyCreated={(key) => setKeys((s) => [...s, key])} />
                    </SectionCard>
                    <div style={{ display: 'grid', gap: 10 }}>
                        {loading ? (
                            <Card>
                                <Empty>
                                    <Spinner size={'small'} />
                                </Empty>
                            </Card>
                        ) : keys.length === 0 ? (
                            <Card>
                                <Empty>
                                    <IconBadge $tone={'mute'} $size={48}>
                                        <FontAwesomeIcon icon={faKey} />
                                    </IconBadge>
                                    Du har ingen API-nøgler endnu.
                                </Empty>
                            </Card>
                        ) : (
                            keys.map((key) => (
                                <RowCard key={key.identifier}>
                                    <IconBadge>
                                        <FontAwesomeIcon icon={faKey} />
                                    </IconBadge>
                                    <div className={'grow'}>
                                        <span className={'title'}>{key.description}</span>
                                        <span
                                            className={'sub'}
                                            style={{ fontFamily: 'ui-monospace, SFMono-Regular, Menlo, monospace' }}
                                        >
                                            {key.identifier}
                                        </span>
                                    </div>
                                    <div style={{ display: 'flex', gap: 22 }}>
                                        <MetaItem label={'Oprettet'}>
                                            {key.createdAt ? formatDate(key.createdAt) : '–'}
                                        </MetaItem>
                                        <MetaItem label={'Sidst brugt'}>
                                            {key.lastUsedAt ? formatDate(key.lastUsedAt) : 'Aldrig'}
                                        </MetaItem>
                                    </div>
                                    <Btn
                                        $icon
                                        $variant={'danger'}
                                        aria-label={`Slet ${key.description}`}
                                        title={'Slet nøgle'}
                                        onClick={() => setDeleteIdentifier(key.identifier)}
                                    >
                                        <FontAwesomeIcon icon={faTrashAlt} />
                                    </Btn>
                                </RowCard>
                            ))
                        )}
                    </div>
                </AccountColumns>
            </Page>
        </PageContentBlock>
    );
};
