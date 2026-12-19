import React from 'react';
import { Actions, State, useStoreActions, useStoreState } from 'easy-peasy';
import { Form, Formik, FormikHelpers } from 'formik';
import * as Yup from 'yup';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import updateAccountPassword from '@/api/account/updateAccountPassword';
import { httpErrorToHuman } from '@/api/http';
import { ApplicationStore } from '@/state';
import { Btn, FormField, FormStack } from '@/components/server/v3ui';

interface Values {
    current: string;
    password: string;
    confirmPassword: string;
}

const schema = Yup.object().shape({
    current: Yup.string().min(1).required('Skriv din nuværende adgangskode.'),
    password: Yup.string().min(8, 'Adgangskoden skal være mindst 8 tegn.').required('Skriv en ny adgangskode.'),
    confirmPassword: Yup.string().test('password', 'De to adgangskoder er ikke ens.', function (value) {
        return value === this.parent.password;
    }),
});

export default () => {
    const user = useStoreState((state: State<ApplicationStore>) => state.user.data);
    const { clearFlashes, addFlash } = useStoreActions((actions: Actions<ApplicationStore>) => actions.flashes);

    if (!user) {
        return null;
    }

    const submit = (values: Values, { setSubmitting }: FormikHelpers<Values>) => {
        clearFlashes('account:password');
        updateAccountPassword({ ...values })
            .then(() => {
                // @ts-expect-error this is valid
                window.location = '/auth/login';
            })
            .catch((error) =>
                addFlash({
                    key: 'account:password',
                    type: 'error',
                    title: 'Fejl',
                    message: httpErrorToHuman(error),
                })
            )
            .then(() => setSubmitting(false));
    };

    return (
        <React.Fragment>
            <Formik
                onSubmit={submit}
                validationSchema={schema}
                initialValues={{ current: '', password: '', confirmPassword: '' }}
            >
                {({ isSubmitting, isValid }) => (
                    <React.Fragment>
                        <SpinnerOverlay size={'large'} visible={isSubmitting} />
                        <Form style={{ margin: 0 }}>
                            <FormStack>
                                <FormField
                                    id={'current_password'}
                                    type={'password'}
                                    name={'current'}
                                    label={'Nuværende adgangskode'}
                                    autoComplete={'current-password'}
                                />
                                <FormField
                                    id={'new_password'}
                                    type={'password'}
                                    name={'password'}
                                    label={'Ny adgangskode'}
                                    autoComplete={'new-password'}
                                    description={
                                        'Mindst 8 tegn. Brug en adgangskode, du ikke bruger andre steder. Du bliver logget ud bagefter.'
                                    }
                                />
                                <FormField
                                    id={'confirm_new_password'}
                                    type={'password'}
                                    name={'confirmPassword'}
                                    label={'Gentag ny adgangskode'}
                                    autoComplete={'new-password'}
                                />
                                <div>
                                    <Btn $variant={'primary'} type={'submit'} disabled={isSubmitting || !isValid}>
                                        Skift adgangskode
                                    </Btn>
                                </div>
                            </FormStack>
                        </Form>
                    </React.Fragment>
                )}
            </Formik>
        </React.Fragment>
    );
};
