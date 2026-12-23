import React, { useEffect } from 'react';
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
import useInvisibleCaptcha from '@/plugins/useInvisibleCaptcha';

interface Values {
    username: string;
    password: string;
}

const LoginContainer = ({ history }: RouteComponentProps) => {
    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const { enabled: recaptchaEnabled, siteKey } = useStoreState((state) => state.settings.data!.recaptcha);
    const { getToken, captchaProps } = useInvisibleCaptcha(recaptchaEnabled);

    useEffect(() => {
        clearFlashes();
    }, []);

    const onSubmit = async (values: Values, { setSubmitting }: FormikHelpers<Values>) => {
        clearFlashes();

        try {
            const recaptchaData = await getToken();
            const response = await login({ ...values, recaptchaData });
            if (response.complete) {
                // @ts-expect-error this is valid
                window.location = response.intended || '/';
                return;
            }

            history.replace('/auth/login/checkpoint', { token: response.confirmationToken });
        } catch (error) {
            console.error(error);
            setSubmitting(false);
            clearAndAddHttpError({ error });
        }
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
            {({ isSubmitting }) => (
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
                    {recaptchaEnabled && <Reaptcha {...captchaProps} sitekey={siteKey || '_invalid_key'} />}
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
