import React from 'react';
import { Actions, State, useStoreActions, useStoreState } from 'easy-peasy';
import { Form, Formik, FormikHelpers } from 'formik';
import * as Yup from 'yup';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import { httpErrorToHuman } from '@/api/http';
import { ApplicationStore } from '@/state';
import { Btn, FormField, FormStack } from '@/components/server/v3ui';

interface Values {
    email: string;
    password: string;
}

const schema = Yup.object().shape({
    email: Yup.string().email('Skriv en gyldig e-mailadresse.').required('Skriv en e-mailadresse.'),
    password: Yup.string().required('Skriv din adgangskode for at bekræfte.'),
});

export default () => {
    const user = useStoreState((state: State<ApplicationStore>) => state.user.data);
    const updateEmail = useStoreActions((state: Actions<ApplicationStore>) => state.user.updateUserEmail);

    const { clearFlashes, addFlash } = useStoreActions((actions: Actions<ApplicationStore>) => actions.flashes);

    const submit = (values: Values, { resetForm, setSubmitting }: FormikHelpers<Values>) => {
        clearFlashes('account:email');

        updateEmail({ ...values })
            .then(() =>
                addFlash({
                    type: 'success',
                    key: 'account:email',
                    message: 'Din e-mailadresse er opdateret.',
                })
            )
            .catch((error) =>
                addFlash({
                    type: 'error',
                    key: 'account:email',
                    title: 'Fejl',
                    message: httpErrorToHuman(error),
                })
            )
            .then(() => {
                resetForm();
                setSubmitting(false);
            });
    };

    return (
        <Formik onSubmit={submit} validationSchema={schema} initialValues={{ email: user!.email, password: '' }}>
            {({ isSubmitting, isValid }) => (
                <React.Fragment>
                    <SpinnerOverlay size={'large'} visible={isSubmitting} />
                    <Form style={{ margin: 0 }}>
                        <FormStack>
                            <FormField
                                id={'current_email'}
                                type={'email'}
                                name={'email'}
                                label={'E-mailadresse'}
                                autoComplete={'email'}
                            />
                            <FormField
                                id={'confirm_password'}
                                type={'password'}
                                name={'password'}
                                label={'Bekræft med adgangskode'}
                                autoComplete={'current-password'}
                            />
                            <div>
                                <Btn $variant={'primary'} type={'submit'} disabled={isSubmitting || !isValid}>
                                    Gem e-mail
                                </Btn>
                            </div>
                        </FormStack>
                    </Form>
                </React.Fragment>
            )}
        </Formik>
    );
};
