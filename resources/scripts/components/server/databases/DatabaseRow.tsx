import React, { useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faCheck,
    faCopy,
    faDatabase,
    faEye,
    faEyeSlash,
    faPlug,
    faTable,
    faTrashAlt,
} from '@fortawesome/free-solid-svg-icons';
import Modal from '@/components/elements/Modal';
import { Form, Formik, FormikHelpers } from 'formik';
import Field from '@/components/elements/Field';
import { object, string } from 'yup';
import FlashMessageRender from '@/components/FlashMessageRender';
import { ServerContext } from '@/state/server';
import deleteServerDatabase from '@/api/server/databases/deleteServerDatabase';
import { httpErrorToHuman } from '@/api/http';
import RotatePasswordButton from '@/components/server/databases/RotatePasswordButton';
import Can from '@/components/elements/Can';
import { ServerDatabase } from '@/api/server/databases/getServerDatabases';
import useFlash from '@/plugins/useFlash';
import tw from 'twin.macro';
import CopyOnClick from '@/components/elements/CopyOnClick';
import copy from 'copy-to-clipboard';
import styled from 'styled-components/macro';
import { Btn, c, IconBadge, inputStyles, Muted } from '@/components/server/v3ui';

const Row = styled.div`
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 16px 18px;
    border-radius: 16px;
    border: 1px solid ${c.border};
    background: linear-gradient(180deg, color-mix(in srgb, #ffffff 3%, ${c.card}), ${c.card});
    transition: border-color 0.15s ease;

    &:hover {
        border-color: color-mix(in srgb, ${c.accent} 40%, ${c.border});
    }

    @media (min-width: 1024px) {
        flex-direction: row;
        align-items: center;
    }

    & .who {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
        flex: 1;
    }

    & strong {
        display: block;
        font-size: 16px;
        font-weight: 600;
        color: ${c.text};
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    & .sub {
        display: block;
        margin-top: 2px;
        font-size: 12px;
        color: ${c.dim};
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    & .meta {
        display: none;
        gap: 28px;
    }

    @media (min-width: 1280px) {
        & .meta {
            display: flex;
        }

        & .sub {
            display: none;
        }
    }

    & .actions {
        display: flex;
        gap: 8px;
    }

    & .actions > :first-child {
        flex: 1;
    }

    @media (min-width: 1024px) {
        & .actions > :first-child {
            flex: none;
        }
    }
`;

const Meta = ({ label, value }: { label: string; value: string }) => (
    <div style={{ minWidth: 0 }}>
        <div
            style={{ fontSize: 11, fontWeight: 600, letterSpacing: '.06em', textTransform: 'uppercase', color: c.dim }}
        >
            {label}
        </div>
        <div style={{ marginTop: 3, fontSize: 13, color: c.text, whiteSpace: 'nowrap' }}>{value}</div>
    </div>
);

const DialogHead = styled.div`
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 18px;

    & h3 {
        margin: 0;
        font-size: 18px;
        font-weight: 700;
        color: ${c.text};
    }
`;

const Fields = styled.div`
    display: grid;
    gap: 14px;
    grid-template-columns: minmax(0, 1fr);

    @media (min-width: 640px) {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    & .wide {
        grid-column: 1 / -1;
    }
`;

const DialogFoot = styled.div`
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 22px;
`;

const FieldBox = styled.div`
    display: flex;
    gap: 6px;

    & input {
        ${inputStyles};
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 12.5px;
    }
`;

const CopyField = ({
    label,
    value,
    secret,
    wide,
    copy: canCopy = true,
}: {
    label: string;
    value: string;
    secret?: boolean;
    wide?: boolean;
    copy?: boolean;
}) => {
    const [shown, setShown] = useState(!secret);
    const [copied, setCopied] = useState(false);

    const onCopy = () => {
        copy(value);
        setCopied(true);
        setTimeout(() => setCopied(false), 1500);
    };

    return (
        <div className={wide ? 'wide' : undefined} style={{ display: 'grid', gap: 6, minWidth: 0 }}>
            <span style={{ fontSize: 12, fontWeight: 600, color: c.muted }}>{label}</span>
            <FieldBox>
                <input
                    type={shown ? 'text' : 'password'}
                    readOnly
                    value={value}
                    onFocus={(e) => e.currentTarget.select()}
                />
                {secret && (
                    <Btn
                        type={'button'}
                        $variant={'soft'}
                        $icon
                        onClick={() => setShown(!shown)}
                        aria-label={shown ? 'Skjul' : 'Vis'}
                        title={shown ? 'Skjul' : 'Vis'}
                    >
                        <FontAwesomeIcon icon={shown ? faEyeSlash : faEye} />
                    </Btn>
                )}
                {canCopy && (
                    <Btn
                        type={'button'}
                        $variant={'soft'}
                        $icon
                        onClick={onCopy}
                        aria-label={'Kopiér'}
                        title={'Kopiér'}
                    >
                        <FontAwesomeIcon
                            icon={copied ? faCheck : faCopy}
                            style={copied ? { color: c.good } : undefined}
                        />
                    </Btn>
                )}
            </FieldBox>
        </div>
    );
};

interface Props {
    database: ServerDatabase;
    className?: string;
    onManage?: () => void;
}

export default ({ database, className, onManage }: Props) => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const { addError, clearFlashes } = useFlash();
    const [visible, setVisible] = useState(false);
    const [connectionVisible, setConnectionVisible] = useState(false);

    const appendDatabase = ServerContext.useStoreActions((actions) => actions.databases.appendDatabase);
    const removeDatabase = ServerContext.useStoreActions((actions) => actions.databases.removeDatabase);

    const jdbcConnectionString = `jdbc:mysql://${database.username}${
        database.password ? `:${encodeURIComponent(database.password)}` : ''
    }@${database.connectionString}/${database.name}`;

    const schema = object().shape({
        confirm: string()
            .required('Skriv databasens navn.')
            .oneOf([database.name.split('_', 2)[1], database.name], 'Navnet passer ikke.'),
    });

    const submit = (values: { confirm: string }, { setSubmitting }: FormikHelpers<{ confirm: string }>) => {
        clearFlashes();
        deleteServerDatabase(uuid, database.id)
            .then(() => {
                setVisible(false);
                setTimeout(() => removeDatabase(database.id), 150);
            })
            .catch((error) => {
                console.error(error);
                setSubmitting(false);
                addError({ key: 'database:delete', message: httpErrorToHuman(error) });
            });
    };

    return (
        <>
            <Formik onSubmit={submit} initialValues={{ confirm: '' }} validationSchema={schema} isInitialValid={false}>
                {({ isSubmitting, isValid, resetForm }) => (
                    <Modal
                        visible={visible}
                        dismissable={!isSubmitting}
                        showSpinnerOverlay={isSubmitting}
                        onDismissed={() => {
                            setVisible(false);
                            resetForm();
                        }}
                    >
                        <FlashMessageRender byKey={'database:delete'} css={tw`mb-6`} />
                        <h2 css={tw`text-2xl mb-4`}>Slet databasen?</h2>
                        <p css={tw`text-sm`}>
                            Databasen <strong>{database.name}</strong> og alle dens data slettes permanent. Det kan ikke
                            fortrydes.
                        </p>
                        <Form css={tw`m-0 mt-6`}>
                            <Field
                                type={'text'}
                                id={'confirm_name'}
                                name={'confirm'}
                                label={'Bekræft databasens navn'}
                                description={'Skriv databasens navn for at bekræfte.'}
                            />
                            <div css={tw`mt-6 text-right`}>
                                <Btn type={'button'} $variant={'soft'} css={tw`mr-2`} onClick={() => setVisible(false)}>
                                    Annullér
                                </Btn>
                                <Btn type={'submit'} $variant={'danger'} disabled={!isValid}>
                                    Slet database
                                </Btn>
                            </div>
                        </Form>
                    </Modal>
                )}
            </Formik>
            <Modal visible={connectionVisible} onDismissed={() => setConnectionVisible(false)}>
                <FlashMessageRender byKey={'database-connection-modal'} css={tw`mb-4`} />
                <DialogHead>
                    <IconBadge $size={42}>
                        <FontAwesomeIcon icon={faPlug} />
                    </IconBadge>
                    <div>
                        <h3>Forbindelsesoplysninger</h3>
                        <Muted>{database.name}</Muted>
                    </div>
                </DialogHead>
                <Fields>
                    <CopyField label={'Endpoint'} value={database.connectionString} />
                    <CopyField label={'Forbindelser fra'} value={database.allowConnectionsFrom} copy={false} />
                    <CopyField label={'Database'} value={database.name} />
                    <CopyField label={'Brugernavn'} value={database.username} />
                    <Can action={'database.view_password'}>
                        <CopyField label={'Adgangskode'} value={database.password || ''} secret wide />
                    </Can>
                    <CopyField label={'JDBC-forbindelsesstreng'} value={jdbcConnectionString} secret wide />
                </Fields>
                <DialogFoot>
                    <Can action={'database.update'}>
                        <RotatePasswordButton databaseId={database.id} onUpdate={appendDatabase} />
                    </Can>
                    <Btn $variant={'primary'} onClick={() => setConnectionVisible(false)}>
                        Luk
                    </Btn>
                </DialogFoot>
            </Modal>
            <Row className={className}>
                <div className={'who'}>
                    <IconBadge $size={42}>
                        <FontAwesomeIcon icon={faDatabase} />
                    </IconBadge>
                    <div style={{ minWidth: 0 }}>
                        <CopyOnClick text={database.name}>
                            <strong>{database.name}</strong>
                        </CopyOnClick>
                        <span className={'sub'}>
                            {database.connectionString} · {database.username}
                        </span>
                    </div>
                </div>
                <div className={'meta'}>
                    <Meta label={'Endpoint'} value={database.connectionString} />
                    <Meta
                        label={'Forbindelser fra'}
                        value={database.allowConnectionsFrom === '%' ? 'Alle' : database.allowConnectionsFrom}
                    />
                    <Meta label={'Brugernavn'} value={database.username} />
                </div>
                <div className={'actions'}>
                    {onManage && (
                        <Btn
                            $variant={'primary'}
                            onClick={(event: React.MouseEvent) => {
                                event.stopPropagation();
                                onManage();
                            }}
                        >
                            <FontAwesomeIcon icon={faTable} /> Administrér
                        </Btn>
                    )}
                    <Btn $variant={'soft'} onClick={() => setConnectionVisible(true)} title={'Forbindelsesoplysninger'}>
                        <FontAwesomeIcon icon={faPlug} /> <span className={'label'}>Forbindelse</span>
                    </Btn>
                    <Can action={'database.delete'}>
                        <Btn
                            $variant={'danger'}
                            $icon
                            onClick={() => setVisible(true)}
                            title={'Slet database'}
                            aria-label={'Slet database'}
                        >
                            <FontAwesomeIcon icon={faTrashAlt} />
                        </Btn>
                    </Can>
                </div>
            </Row>
        </>
    );
};
