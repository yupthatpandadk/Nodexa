import React, { useState } from 'react';
import { RouteComponentProps } from 'react-router';
import performPasswordReset from '@/api/auth/performPasswordReset';
import { httpErrorToHuman } from '@/api/http';
import LoginFormContainer, { AuthLink, AuthStack, AuthSubmit } from '@/components/auth/LoginFormContainer';
import { Actions, useStoreActions } from 'easy-peasy';
import { ApplicationStore } from '@/state';
import { Formik, FormikHelpers } from 'formik';
import { object, ref, string } from 'yup';
import { Field, FormField, TextInput } from '@/components/server/v3ui';

interface Values {
    password: string;
    passwordConfirmation: string;
}

export default ({ match, location }: RouteComponentProps<{ token: string }>) => {
    const [email, setEmail] = useState('');

    const { clearFlashes, addFlash } = useStoreActions((actions: Actions<ApplicationStore>) => actions.flashes);

    const parsed = new URLSearchParams(location.search);
    if (email.length === 0 && parsed.get('email')) {
        setEmail(parsed.get('email') || '');
    }

    const submit = ({ password, passwordConfirmation }: Values, { setSubmitting }: FormikHelpers<Values>) => {
        clearFlashes();
        performPasswordReset(email, { token: match.params.token, password, passwordConfirmation })
            .then(() => {
                // @ts-expect-error this is valid
                window.location = '/';
            })
            .catch((error) => {
                console.error(error);

                setSubmitting(false);
                addFlash({ type: 'error', title: 'Fejl', message: httpErrorToHuman(error) });
            });
    };

    return (
        <Formik
            onSubmit={submit}
            initialValues={{
                password: '',
                passwordConfirmation: '',
            }}
            validationSchema={object().shape({
                password: string().required('Skriv en ny adgangskode.').min(8, 'Adgangskoden skal være mindst 8 tegn.'),
                passwordConfirmation: string()
                    .required('Gentag den nye adgangskode.')
                    // @ts-expect-error this is valid
                    .oneOf([ref('password'), null], 'De to adgangskoder er ikke ens.'),
            })}
        >
            {({ isSubmitting }) => (
                <LoginFormContainer title={'Vælg ny adgangskode'} subtitle={'Du bliver logget ind bagefter.'}>
                    <AuthStack>
                        <Field>
                            <span>E-mail</span>
                            <TextInput value={email} disabled readOnly style={{ opacity: 0.7 }} />
                        </Field>
                        <FormField
                            label={'Ny adgangskode'}
                            name={'password'}
                            type={'password'}
                            autoComplete={'new-password'}
                            description={'Mindst 8 tegn.'}
                            autoFocus
                        />
                        <FormField
                            label={'Gentag ny adgangskode'}
                            name={'passwordConfirmation'}
                            type={'password'}
                            autoComplete={'new-password'}
                        />
                        <AuthSubmit disabled={isSubmitting}>
                            {isSubmitting ? 'Gemmer…' : 'Gem ny adgangskode'}
                        </AuthSubmit>
                    </AuthStack>
                    <div style={{ marginTop: 20, textAlign: 'center' }}>
                        <AuthLink to={'/auth/login'}>← Tilbage til login</AuthLink>
                    </div>
                </LoginFormContainer>
            )}
        </Formik>
    );
};
