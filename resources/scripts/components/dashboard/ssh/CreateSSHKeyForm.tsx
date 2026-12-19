import React from 'react';
import { Form, Formik, FormikHelpers } from 'formik';
import { object, string } from 'yup';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import { useFlashKey } from '@/plugins/useFlash';
import { createSSHKey, useSSHKeys } from '@/api/account/ssh-keys';
import { Btn, FormField, FormStack } from '@/components/server/v3ui';

interface Values {
    name: string;
    publicKey: string;
}

export default () => {
    const { clearAndAddHttpError } = useFlashKey('account');
    const { mutate } = useSSHKeys();

    const submit = (values: Values, { setSubmitting, resetForm }: FormikHelpers<Values>) => {
        clearAndAddHttpError();

        createSSHKey(values.name, values.publicKey)
            .then((key) => {
                resetForm();
                mutate((data) => (data || []).concat(key));
            })
            .catch((error) => clearAndAddHttpError(error))
            .then(() => setSubmitting(false));
    };

    return (
        <Formik
            onSubmit={submit}
            initialValues={{ name: '', publicKey: '' }}
            validationSchema={object().shape({
                name: string().required('Giv nøglen et navn.'),
                publicKey: string().required('Indsæt den offentlige nøgle.'),
            })}
        >
            {({ isSubmitting }) => (
                <Form style={{ margin: 0, position: 'relative' }}>
                    <SpinnerOverlay visible={isSubmitting} />
                    <FormStack>
                        <FormField name={'name'} label={'Navn'} placeholder={'Fx Min laptop'} />
                        <FormField
                            name={'publicKey'}
                            label={'Offentlig nøgle'}
                            multiline
                            placeholder={'ssh-ed25519 AAAA… du@computer'}
                            description={'Indholdet af fx ~/.ssh/id_ed25519.pub. Del aldrig den private nøgle.'}
                        />
                        <div>
                            <Btn $variant={'primary'} type={'submit'} disabled={isSubmitting}>
                                Tilføj nøgle
                            </Btn>
                        </div>
                    </FormStack>
                </Form>
            )}
        </Formik>
    );
};
