import React, { useState } from 'react';
import { Form, Formik, FormikHelpers } from 'formik';
import { object, string } from 'yup';
import createApiKey from '@/api/account/createApiKey';
import { Actions, useStoreActions } from 'easy-peasy';
import { ApplicationStore } from '@/state';
import { httpErrorToHuman } from '@/api/http';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import { ApiKey } from '@/api/account/getApiKeys';
import ApiKeyModal from '@/components/dashboard/ApiKeyModal';
import { Btn, FormField, FormStack } from '@/components/server/v3ui';

interface Values {
    description: string;
    allowedIps: string;
}

export default ({ onKeyCreated }: { onKeyCreated: (key: ApiKey) => void }) => {
    const [apiKey, setApiKey] = useState('');
    const { addError, clearFlashes } = useStoreActions((actions: Actions<ApplicationStore>) => actions.flashes);

    const submit = (values: Values, { setSubmitting, resetForm }: FormikHelpers<Values>) => {
        clearFlashes('account');
        createApiKey(values.description, values.allowedIps)
            .then(({ secretToken, ...key }) => {
                resetForm();
                setSubmitting(false);
                setApiKey(`${key.identifier}${secretToken}`);
                onKeyCreated(key);
            })
            .catch((error) => {
                console.error(error);

                addError({ key: 'account', message: httpErrorToHuman(error) });
                setSubmitting(false);
            });
    };

    return (
        <>
            <ApiKeyModal visible={apiKey.length > 0} onModalDismissed={() => setApiKey('')} apiKey={apiKey} />
            <Formik
                onSubmit={submit}
                initialValues={{ description: '', allowedIps: '' }}
                validationSchema={object().shape({
                    allowedIps: string(),
                    description: string()
                        .required('Giv nøglen en beskrivelse.')
                        .min(4, 'Beskrivelsen skal være mindst 4 tegn.'),
                })}
            >
                {({ isSubmitting }) => (
                    <Form style={{ margin: 0, position: 'relative' }}>
                        <SpinnerOverlay visible={isSubmitting} />
                        <FormStack>
                            <FormField
                                name={'description'}
                                label={'Beskrivelse'}
                                placeholder={'Fx Discord-bot eller backup-script'}
                                description={'Så du kan kende nøglen igen senere.'}
                            />
                            <FormField
                                name={'allowedIps'}
                                label={'Tilladte IP-adresser'}
                                multiline
                                placeholder={'203.0.113.10'}
                                description={'Én IP-adresse pr. linje. Lad feltet stå tomt for at tillade alle.'}
                            />
                            <div>
                                <Btn $variant={'primary'} type={'submit'} disabled={isSubmitting}>
                                    Opret nøgle
                                </Btn>
                            </div>
                        </FormStack>
                    </Form>
                )}
            </Formik>
        </>
    );
};
