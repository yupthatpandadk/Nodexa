import React, { useEffect, useRef, useState } from 'react';
import { Link, RouteComponentProps } from 'react-router-dom';
import { Formik, FormikHelpers } from 'formik';
import { object, ref, string } from 'yup';
import register, { RegisterData } from '@/api/auth/register';
import LoginFormContainer, { AuthFooterRow, AuthStack, AuthSubmit } from '@/components/auth/LoginFormContainer';
import { FormField } from '@/components/server/v3ui';
import useFlash from '@/plugins/useFlash';
import { useStoreState } from 'easy-peasy';
import Reaptcha from 'reaptcha';

const RegisterContainer = ({ history }: RouteComponentProps) => {
    const captchaRef = useRef<Reaptcha>(null);
    const [token, setToken] = useState('');

    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const { enabled: recaptchaEnabled, siteKey } = useStoreState((state) => state.settings.data!.recaptcha);

    useEffect(() => {
        clearFlashes();
    }, []);

    const onSubmit = (values: RegisterData, { setSubmitting }: FormikHelpers<RegisterData>) => {
        clearFlashes();

        // Registration uses the same invisible reCAPTCHA flow as login.
        // When reCAPTCHA is enabled, request a token first and submit again
        // once onVerify has stored the token.
        if (recaptchaEnabled && !token) {
            captchaRef.current!.execute().catch((error) => {
                console.error(error);
                setSubmitting(false);
                clearAndAddHttpError({ error });
            });

            return;
        }

        register({ ...values, recaptchaData: token })
            .then(() => history.push('/auth/login'))
            .catch((error) => {
                console.error(error);

                setToken('');
                if (captchaRef.current) captchaRef.current.reset();

                setSubmitting(false);
                clearAndAddHttpError({ error });
            });
    };

    return (
        <Formik
            onSubmit={onSubmit}
            initialValues={{
                username: '',
                email: '',
                name_first: '',
                name_last: '',
                password: '',
                password_confirmation: '',
            }}
            validationSchema={object().shape({
                name_first: string().required('Fornavn er påkrævet.'),
                name_last: string().required('Efternavn er påkrævet.'),
                username: string().min(3, 'Mindst 3 tegn.').required('Brugernavn er påkrævet.'),
                email: string().email('Skriv en gyldig e-mailadresse.').required('E-mail er påkrævet.'),
                password: string().min(8, 'Mindst 8 tegn.').required('Adgangskode er påkrævet.'),
                password_confirmation: string()
                    .oneOf([ref('password')], 'Adgangskoderne matcher ikke.')
                    .required('Gentag adgangskoden.'),
            })}
        >
            {({ isSubmitting, setSubmitting, submitForm }) => (
                <LoginFormContainer title={'Opret din konto'} subtitle={'Det tager under et minut.'}>
                    <AuthStack>
                        <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12 }}>
                            <FormField
                                name={'name_first'}
                                label={'Fornavn'}
                                autoComplete={'given-name'}
                                disabled={isSubmitting}
                            />
                            <FormField
                                name={'name_last'}
                                label={'Efternavn'}
                                autoComplete={'family-name'}
                                disabled={isSubmitting}
                            />
                        </div>
                        <FormField
                            name={'username'}
                            label={'Brugernavn'}
                            autoComplete={'username'}
                            disabled={isSubmitting}
                        />
                        <FormField
                            type={'email'}
                            name={'email'}
                            label={'E-mail'}
                            autoComplete={'email'}
                            disabled={isSubmitting}
                        />
                        <FormField
                            type={'password'}
                            name={'password'}
                            label={'Adgangskode'}
                            autoComplete={'new-password'}
                            description={'Mindst 8 tegn.'}
                            disabled={isSubmitting}
                        />
                        <FormField
                            type={'password'}
                            name={'password_confirmation'}
                            label={'Gentag adgangskode'}
                            autoComplete={'new-password'}
                            disabled={isSubmitting}
                        />
                        <AuthSubmit disabled={isSubmitting}>
                            {isSubmitting ? 'Opretter konto…' : 'Opret konto'}
                        </AuthSubmit>
                    </AuthStack>

                    {recaptchaEnabled && (
                        <Reaptcha
                            ref={captchaRef}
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

                    <AuthFooterRow>
                        <span>
                            Har du allerede en konto?{' '}
                            <Link className={'accent'} to={'/auth/login'}>
                                Log ind
                            </Link>
                        </span>
                    </AuthFooterRow>
                </LoginFormContainer>
            )}
        </Formik>
    );
};

export default RegisterContainer;
