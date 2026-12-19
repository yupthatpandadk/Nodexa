import * as React from 'react';
import { useEffect, useRef, useState } from 'react';
import requestPasswordResetEmail from '@/api/auth/requestPasswordResetEmail';
import { httpErrorToHuman } from '@/api/http';
import LoginFormContainer, { AuthLink, AuthStack, AuthSubmit } from '@/components/auth/LoginFormContainer';
import { useStoreState } from 'easy-peasy';
import { FormField } from '@/components/server/v3ui';
import { Formik, FormikHelpers } from 'formik';
import { object, string } from 'yup';
import Reaptcha from 'reaptcha';
import useFlash from '@/plugins/useFlash';

interface Values {
    email: string;
}

export default () => {
    const ref = useRef<Reaptcha>(null);
    const [token, setToken] = useState('');

    const { clearFlashes, addFlash } = useFlash();
    const { enabled: recaptchaEnabled, siteKey } = useStoreState((state) => state.settings.data!.recaptcha);

    useEffect(() => {
        clearFlashes();
    }, []);

    const handleSubmission = ({ email }: Values, { setSubmitting, resetForm }: FormikHelpers<Values>) => {
        clearFlashes();

        // If there is no token in the state yet, request the token and then abort this submit request
        // since it will be re-submitted when the recaptcha data is returned by the component.
        if (recaptchaEnabled && !token) {
            ref.current!.execute().catch((error) => {
                console.error(error);

                setSubmitting(false);
                addFlash({ type: 'error', title: 'Fejl', message: httpErrorToHuman(error) });
            });

            return;
        }

        requestPasswordResetEmail(email, token)
            .then(() => {
                resetForm();
                addFlash({
                    type: 'success',
                    title: 'Tjek din e-mail',
                    message: 'Findes adressen hos os, har vi sendt et link til at vælge en ny adgangskode.',
                });
            })
            .catch((error) => {
                console.error(error);
                addFlash({ type: 'error', title: 'Fejl', message: httpErrorToHuman(error) });
            })
            .then(() => {
                setToken('');
                if (ref.current) ref.current.reset();

                setSubmitting(false);
            });
    };

    return (
        <Formik
            onSubmit={handleSubmission}
            initialValues={{ email: '' }}
            validationSchema={object().shape({
                email: string().email('Skriv en gyldig e-mailadresse.').required('Skriv din e-mailadresse.'),
            })}
        >
            {({ isSubmitting, setSubmitting, submitForm }) => (
                <LoginFormContainer
                    title={'Glemt adgangskode'}
                    subtitle={'Vi sender dig et link, så du kan vælge en ny adgangskode.'}
                >
                    <AuthStack>
                        <FormField
                            label={'E-mail'}
                            description={'Den e-mailadresse, din konto er oprettet med.'}
                            name={'email'}
                            type={'email'}
                            autoComplete={'email'}
                            autoFocus
                        />
                        <AuthSubmit disabled={isSubmitting}>{isSubmitting ? 'Sender…' : 'Send link'}</AuthSubmit>
                    </AuthStack>
                    {recaptchaEnabled && (
                        <Reaptcha
                            ref={ref}
                            size={'invisible'}
                            sitekey={siteKey || '_invalid_key'}
                            onVerify={(response) => {
                                setToken(response);
                                submitForm();
                            }}
                            onExpire={() => {
                                setSubmitting(false);
                                setToken('');
                            }}
                        />
                    )}
                    <div style={{ marginTop: 20, textAlign: 'center' }}>
                        <AuthLink to={'/auth/login'}>← Tilbage til login</AuthLink>
                    </div>
                </LoginFormContainer>
            )}
        </Formik>
    );
};
