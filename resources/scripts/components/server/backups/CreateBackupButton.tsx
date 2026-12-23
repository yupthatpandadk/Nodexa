import React, { useEffect, useState } from 'react';
import Modal, { RequiredModalProps } from '@/components/elements/Modal';
import { Field as FormikField, Form, Formik, FormikHelpers, useFormikContext } from 'formik';
import { boolean, object, string } from 'yup';
import Field from '@/components/elements/Field';
import FormikFieldWrapper from '@/components/elements/FormikFieldWrapper';
import useFlash from '@/plugins/useFlash';
import createServerBackup from '@/api/server/backups/createServerBackup';
import { trackBackup } from '@/components/server/backups/BackupTracker';
import FlashMessageRender from '@/components/FlashMessageRender';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArchive, faPlay, faPlus } from '@fortawesome/free-solid-svg-icons';
import { Btn, DialogActions, DialogTitle, ToggleBox } from '@/components/server/v3ui';
import tw from 'twin.macro';
import { Textarea } from '@/components/elements/Input';
import getServerBackups from '@/api/swr/getServerBackups';
import { ServerContext } from '@/state/server';
import FormikSwitch from '@/components/elements/FormikSwitch';
import Can from '@/components/elements/Can';

interface Values {
    name: string;
    ignored: string;
    isLocked: boolean;
}

const ModalContent = ({ ...props }: RequiredModalProps) => {
    const { isSubmitting } = useFormikContext<Values>();

    return (
        <Modal {...props} showSpinnerOverlay={isSubmitting}>
            <Form>
                <FlashMessageRender byKey={'backups:create'} css={tw`mb-4`} />
                <DialogTitle
                    icon={<FontAwesomeIcon icon={faArchive} />}
                    title={'Ny backup'}
                    subtitle={'Gemmer en kopi af alle serverens filer.'}
                />
                <Field
                    name={'name'}
                    label={'Navn'}
                    placeholder={'Fx Før opdatering'}
                    description={'Valgfrit. Ellers får backuppen dato og tid som navn.'}
                />
                <div css={tw`mt-6`}>
                    <FormikFieldWrapper
                        name={'ignored'}
                        label={'Filer og mapper der springes over'}
                        description={
                            'Én pr. linje, fx node_modules eller *.log. Tom = brug .pteroignore, hvis den findes. Start med ! for at tage noget med alligevel.'
                        }
                    >
                        <FormikField as={Textarea} name={'ignored'} rows={4} placeholder={'node_modules\n*.log'} />
                    </FormikFieldWrapper>
                </div>
                <Can action={'backup.delete'}>
                    <ToggleBox style={{ marginTop: 18 }}>
                        <FormikSwitch
                            name={'isLocked'}
                            label={'Lås backuppen'}
                            description={'En låst backup kan ikke slettes, før den låses op igen.'}
                        />
                    </ToggleBox>
                </Can>
                <DialogActions>
                    <Btn $variant={'primary'} type={'submit'} disabled={isSubmitting}>
                        <FontAwesomeIcon icon={faPlay} /> Start backup
                    </Btn>
                </DialogActions>
            </Form>
        </Modal>
    );
};

export default () => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const [visible, setVisible] = useState(false);
    const { mutate } = getServerBackups();

    useEffect(() => {
        clearFlashes('backups:create');
    }, [visible]);

    const submit = (values: Values, { setSubmitting }: FormikHelpers<Values>) => {
        clearFlashes('backups:create');
        createServerBackup(uuid, values)
            .then((backup) => {
                trackBackup(uuid, backup.uuid, backup.name);
                mutate(
                    (data) => data && { ...data, items: data.items.concat(backup), backupCount: data.backupCount + 1 },
                    false
                );
                setVisible(false);
            })
            .catch((error) => {
                clearAndAddHttpError({ key: 'backups:create', error });
                setSubmitting(false);
            });
    };

    return (
        <>
            {visible && (
                <Formik
                    onSubmit={submit}
                    initialValues={{ name: '', ignored: '', isLocked: false }}
                    validationSchema={object().shape({
                        name: string().max(191),
                        ignored: string(),
                        isLocked: boolean(),
                    })}
                >
                    <ModalContent appear visible={visible} onDismissed={() => setVisible(false)} />
                </Formik>
            )}
            <Btn $variant={'primary'} onClick={() => setVisible(true)}>
                <FontAwesomeIcon icon={faPlus} /> Ny backup
            </Btn>
        </>
    );
};
