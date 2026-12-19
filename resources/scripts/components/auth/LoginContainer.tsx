import React, { useEffect, useRef, useState } from 'react';
import { Link, RouteComponentProps } from 'react-router-dom';
import login from '@/api/auth/login';
import LoginFormContainer, {
    AuthFooterRow,
    AuthLink,
    AuthStack,
    AuthSubmit,
} from '@/components/auth/LoginFormContainer';
import { useStoreState } from 'easy-peasy';
import { Formik, FormikHelpers } from 'formik';
import { object, string } from 'yup';
import { FormField } from '@/components/server/v3ui';
import Reaptcha from 'reaptcha';
import useFlash from '@/plugins/useFlash';

interface Values {
    username: string;
    password: string;
}

const LoginContainer = ({ history }: RouteComponentProps) => {
    const ref = useRef<Reaptcha>(null);
    const [token, setToken] = useState('');

    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const { enabled: recaptchaEnabled, siteKey } = useStoreState((state) => state.settings.data!.recaptcha);

    useEffect(() => {
        clearFlashes();
    }, []);

    const onSubmit = (values: Values, { setSubmitting }: FormikHelpers<Values>) => {
        clearFlashes();

        // If there is no token in the state yet, request the token and then abort this submit request
        // since it will be re-submitted when the recaptcha data is returned by the component.
        if (recaptchaEnabled && !token) {
            ref.current!.execute().catch((error) => {
                console.error(error);

                setSubmitting(false);
                clearAndAddHttpError({ error });
            });

            return;
        }

        login({ ...values, recaptchaData: token })
            .then((response) => {
                if (response.complete) {
                    // @ts-expect-error this is valid
                    window.location = response.intended || '/';
                    return;
                }

                history.replace('/auth/login/checkpoint', { token: response.confirmationToken });
            })
            .catch((error) => {
                console.error(error);

                setToken('');
                if (ref.current) ref.current.reset();

                setSubmitting(false);
                clearAndAddHttpError({ error });
            });
    };

    return (
        <Formik
            onSubmit={onSubmit}
            initialValues={{ username: '', password: '' }}
            validationSchema={object().shape({
                username: string().required('Skriv dit brugernavn eller din e-mail.'),
                password: string().required('Skriv din adgangskode.'),
            })}
        >
            {({ isSubmitting, setSubmitting, submitForm }) => (
                <LoginFormContainer title={'Velkommen tilbage'} subtitle={'Log ind for at styre dine servere.'}>
                    <AuthStack>
                        <FormField
                            type={'text'}
                            label={'Brugernavn eller e-mail'}
                            name={'username'}
                            autoComplete={'username'}
                            autoFocus
                            disabled={isSubmitting}
                        />
                        <FormField
                            type={'password'}
                            label={'Adgangskode'}
                            name={'password'}
                            autoComplete={'current-password'}
                            disabled={isSubmitting}
                        />
                        <div style={{ display: 'flex', justifyContent: 'flex-end', marginTop: -6 }}>
                            <AuthLink to={'/auth/password'}>Glemt adgangskode?</AuthLink>
                        </div>
                        <AuthSubmit disabled={isSubmitting}>{isSubmitting ? 'Logger ind…' : 'Log ind'}</AuthSubmit>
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
                    <AuthFooterRow>
                        <span>
                            Ny hos Nodexa?{' '}
                            <Link className={'accent'} to={'/auth/register'}>
                                Opret konto
                            </Link>
                        </span>
                    </AuthFooterRow>
                </LoginFormContainer>
            )}
        </Formik>
    );
};

export default LoginContainer;
