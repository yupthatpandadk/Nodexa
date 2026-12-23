import * as React from 'react';
import { useEffect } from 'react';
import requestPasswordResetEmail from '@/api/auth/requestPasswordResetEmail';
import { httpErrorToHuman } from '@/api/http';
import LoginFormContainer, { AuthLink, AuthStack, AuthSubmit } from '@/components/auth/LoginFormContainer';
import { useStoreState } from 'easy-peasy';
import { FormField } from '@/components/server/v3ui';
import { Formik, FormikHelpers } from 'formik';
import { object, string } from 'yup';
import Reaptcha from 'reaptcha';
import useFlash from '@/plugins/useFlash';
import useInvisibleCaptcha from '@/plugins/useInvisibleCaptcha';

interface Values {
    email: string;
}

export default () => {
    const { clearFlashes, addFlash } = useFlash();
    const { enabled: recaptchaEnabled, siteKey } = useStoreState((state) => state.settings.data!.recaptcha);
    const { getToken, captchaProps } = useInvisibleCaptcha(recaptchaEnabled);

    useEffect(() => {
        clearFlashes();
    }, []);

    const handleSubmission = async ({ email }: Values, { setSubmitting, resetForm }: FormikHelpers<Values>) => {
        clearFlashes();

        try {
            const token = await getToken();
            await requestPasswordResetEmail(email, token);
            resetForm();
            addFlash({
                type: 'success',
                title: 'Tjek din e-mail',
                message: 'Findes adressen hos os, har vi sendt et link til at vælge en ny adgangskode.',
            });
        } catch (error) {
            console.error(error);
            addFlash({ type: 'error', title: 'Fejl', message: httpErrorToHuman(error) });
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <Formik
            onSubmit={handleSubmission}
            initialValues={{ email: '' }}
            validationSchema={object().shape({
                email: string().email('Skriv en gyldig e-mailadresse.').required('Skriv din e-mailadresse.'),
            })}
        >
            {({ isSubmitting }) => (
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
                    {recaptchaEnabled && <Reaptcha {...captchaProps} sitekey={siteKey || '_invalid_key'} />}
                    <div style={{ marginTop: 20, textAlign: 'center' }}>
                        <AuthLink to={'/auth/login'}>← Tilbage til login</AuthLink>
                    </div>
                </LoginFormContainer>
            )}
        </Formik>
    );
};
