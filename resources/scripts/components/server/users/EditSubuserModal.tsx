import React, { useContext, useEffect, useRef } from 'react';
import { Subuser } from '@/state/server/subusers';
import { Form, Formik } from 'formik';
import { array, object, string } from 'yup';
import Field from '@/components/elements/Field';
import { Actions, useStoreActions, useStoreState } from 'easy-peasy';
import { ApplicationStore } from '@/state';
import createOrUpdateSubuser from '@/api/server/users/createOrUpdateSubuser';
import { ServerContext } from '@/state/server';
import FlashMessageRender from '@/components/FlashMessageRender';
import Can from '@/components/elements/Can';
import { usePermissions } from '@/plugins/usePermissions';
import { useDeepCompareMemo } from '@/plugins/useDeepCompareMemo';
import tw from 'twin.macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCheck, faPaperPlane, faUserPlus, faUserShield } from '@fortawesome/free-solid-svg-icons';
import styled from 'styled-components/macro';
import { Btn, c, DialogTitle, Notice } from '@/components/server/v3ui';
import { groupText } from '@/components/server/users/permissionText';

const Sticky = styled.div`
    position: sticky;
    bottom: -16px;
    display: flex;
    justify-content: flex-end;
    margin: 0 -16px -16px;
    padding: 12px 16px;
    z-index: 5;

    @media (min-width: 640px) {
        bottom: -20px;
        margin: 0 -20px -20px;
        padding: 14px 20px;
    }

    @media (min-width: 768px) {
        bottom: -24px;
        margin: 0 -24px -24px;
        padding: 14px 24px;
    }
    background: ${c.card};
    border-top: 1px solid ${c.border};

    & > button {
        width: 100%;
    }

    @media (min-width: 640px) {
        & > button {
            width: auto;
        }
    }
`;
import PermissionTitleBox from '@/components/server/users/PermissionTitleBox';
import asModal from '@/hoc/asModal';
import PermissionRow from '@/components/server/users/PermissionRow';
import ModalContext from '@/context/ModalContext';

type Props = {
    subuser?: Subuser;
};

interface Values {
    email: string;
    permissions: string[];
}

const EditSubuserModal = ({ subuser }: Props) => {
    const ref = useRef<HTMLHeadingElement>(null);
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const appendSubuser = ServerContext.useStoreActions((actions) => actions.subusers.appendSubuser);
    const { clearFlashes, clearAndAddHttpError } = useStoreActions(
        (actions: Actions<ApplicationStore>) => actions.flashes
    );
    const { dismiss, setPropOverrides } = useContext(ModalContext);

    const isRootAdmin = useStoreState((state) => state.user.data!.rootAdmin);
    const permissions = useStoreState((state) => state.permissions.data);
    // The currently logged in user's permissions. We're going to filter out any permissions
    // that they should not need.
    const loggedInPermissions = ServerContext.useStoreState((state) => state.server.permissions);
    const [canEditUser] = usePermissions(subuser ? ['user.update'] : ['user.create']);

    // The permissions that can be modified by this user.
    const editablePermissions = useDeepCompareMemo(() => {
        const cleaned = Object.keys(permissions).map((key) =>
            Object.keys(permissions[key].keys).map((pkey) => `${key}.${pkey}`)
        );

        const list: string[] = ([] as string[]).concat.apply([], Object.values(cleaned));

        if (isRootAdmin || (loggedInPermissions.length === 1 && loggedInPermissions[0] === '*')) {
            return list;
        }

        return list.filter((key) => loggedInPermissions.indexOf(key) >= 0);
    }, [isRootAdmin, permissions, loggedInPermissions]);

    const submit = (values: Values) => {
        setPropOverrides({ showSpinnerOverlay: true });
        clearFlashes('user:edit');

        createOrUpdateSubuser(uuid, values, subuser)
            .then((subuser) => {
                appendSubuser(subuser);
                dismiss();
            })
            .catch((error) => {
                console.error(error);
                setPropOverrides(null);
                clearAndAddHttpError({ key: 'user:edit', error });

                if (ref.current) {
                    ref.current.scrollIntoView();
                }
            });
    };

    useEffect(
        () => () => {
            clearFlashes('user:edit');
        },
        []
    );

    return (
        <Formik
            onSubmit={submit}
            initialValues={
                {
                    email: subuser?.email || '',
                    permissions: subuser?.permissions || [],
                } as Values
            }
            validationSchema={object().shape({
                email: string()
                    .max(191, 'Email addresses must not exceed 191 characters.')
                    .email('Skriv en gyldig e-mail.')
                    .required('Skriv en gyldig e-mail.'),
                permissions: array().of(string()),
            })}
        >
            <Form>
                <div ref={ref}>
                    <DialogTitle
                        icon={<FontAwesomeIcon icon={subuser ? faUserShield : faUserPlus} />}
                        title={subuser ? (canEditUser ? 'Redigér rettigheder' : 'Rettigheder') : 'Invitér bruger'}
                        subtitle={subuser ? subuser.email : 'Giv en anden adgang til netop denne server.'}
                    />
                </div>
                <FlashMessageRender byKey={'user:edit'} css={tw`mt-4`} />
                {!isRootAdmin && loggedInPermissions[0] !== '*' && (
                    <Notice $tone={'warn'} style={{ marginTop: 12 }}>
                        Du kan kun give rettigheder, som du selv har.
                    </Notice>
                )}
                {!subuser && (
                    <div css={tw`mt-6`}>
                        <Field
                            name={'email'}
                            label={'E-mail'}
                            placeholder={'navn@eksempel.dk'}
                            description={'Har personen ikke en konto, bliver der oprettet en, og de får en e-mail.'}
                        />
                    </div>
                )}
                <div css={tw`my-5 grid gap-3 grid-cols-1 xl:grid-cols-2`}>
                    {Object.keys(permissions)
                        .filter((key) => key !== 'websocket')
                        .map((key) => (
                            <PermissionTitleBox
                                key={`permission_${key}`}
                                title={key}
                                isEditable={canEditUser}
                                permissions={Object.keys(permissions[key].keys).map((pkey) => `${key}.${pkey}`)}
                            >
                                <p css={tw`text-sm mb-3`} style={{ color: '#a1a1aa' }}>
                                    {groupText[key]?.[1] || permissions[key].description}
                                </p>
                                {Object.keys(permissions[key].keys).map((pkey) => (
                                    <PermissionRow
                                        key={`permission_${key}.${pkey}`}
                                        permission={`${key}.${pkey}`}
                                        disabled={!canEditUser || editablePermissions.indexOf(`${key}.${pkey}`) < 0}
                                    />
                                ))}
                            </PermissionTitleBox>
                        ))}
                </div>
                <Can action={subuser ? 'user.update' : 'user.create'}>
                    <Sticky>
                        <Btn $variant={'primary'} type={'submit'}>
                            <FontAwesomeIcon icon={subuser ? faCheck : faPaperPlane} />{' '}
                            {subuser ? 'Gem rettigheder' : 'Send invitation'}
                        </Btn>
                    </Sticky>
                </Can>
            </Form>
        </Formik>
    );
};

export default asModal<Props>({
    top: false,
})(EditSubuserModal);
