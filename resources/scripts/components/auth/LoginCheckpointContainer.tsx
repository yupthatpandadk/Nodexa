import React, { useState } from 'react';
import { RouteComponentProps } from 'react-router-dom';
import loginCheckpoint from '@/api/auth/loginCheckpoint';
import LoginFormContainer, {
    AuthLink,
    AuthStack,
    AuthSubmit,
    AuthTextButton,
} from '@/components/auth/LoginFormContainer';
import { ActionCreator } from 'easy-peasy';
import { StaticContext } from 'react-router';
import { useFormikContext, withFormik } from 'formik';
import useFlash from '@/plugins/useFlash';
import { FlashStore } from '@/state/flashes';
import { FormField } from '@/components/server/v3ui';

interface Values {
    code: string;
    recoveryCode: '';
}

type OwnProps = RouteComponentProps<Record<string, string | undefined>, StaticContext, { token?: string }>;

type Props = OwnProps & {
    clearAndAddHttpError: ActionCreator<FlashStore['clearAndAddHttpError']['payload']>;
};

const LoginCheckpointContainer = () => {
    const { isSubmitting, setFieldValue } = useFormikContext<Values>();
    const [isMissingDevice, setIsMissingDevice] = useState(false);

    return (
        <LoginFormContainer
            title={'Tofaktorgodkendelse'}
            subtitle={
                isMissingDevice
                    ? 'Brug en af de gendannelseskoder, du gemte, da du slog 2FA til.'
                    : 'Skriv den 6-cifrede kode fra din authenticator-app.'
            }
        >
            <AuthStack>
                <FormField
                    key={isMissingDevice ? 'recovery' : 'code'}
                    name={isMissingDevice ? 'recoveryCode' : 'code'}
                    label={isMissingDevice ? 'Gendannelseskode' : 'Kode fra appen'}
                    type={'text'}
                    inputMode={isMissingDevice ? 'text' : 'numeric'}
                    autoComplete={'one-time-code'}
                    placeholder={isMissingDevice ? 'xxxxxxxxxx' : '000000'}
                    autoFocus
                    style={
                        isMissingDevice
                            ? undefined
                            : { fontSize: 18, letterSpacing: '0.3em', textAlign: 'center', height: 48 }
                    }
                />
                <AuthSubmit disabled={isSubmitting}>{isSubmitting ? 'Tjekker…' : 'Fortsæt'}</AuthSubmit>
            </AuthStack>
            <div style={{ display: 'grid', gap: 12, marginTop: 20, justifyItems: 'center' }}>
                <AuthTextButton
                    onClick={() => {
                        setFieldValue('code', '');
                        setFieldValue('recoveryCode', '');
                        setIsMissingDevice((s) => !s);
                    }}
                >
                    {!isMissingDevice ? 'Jeg har mistet min telefon' : 'Jeg har min telefon'}
                </AuthTextButton>
                <AuthLink to={'/auth/login'}>← Tilbage til login</AuthLink>
            </div>
        </LoginFormContainer>
    );
};

const EnhancedForm = withFormik<Props, Values>({
    handleSubmit: ({ code, recoveryCode }, { setSubmitting, props: { clearAndAddHttpError, location } }) => {
        loginCheckpoint(location.state?.token || '', code, recoveryCode)
            .then((response) => {
                if (response.complete) {
                    // @ts-expect-error this is valid
                    window.location = response.intended || '/';
                    return;
                }

                setSubmitting(false);
            })
            .catch((error) => {
                console.error(error);
                setSubmitting(false);
                clearAndAddHttpError({ error });
            });
    },

    mapPropsToValues: () => ({
        code: '',
        recoveryCode: '',
    }),
})(LoginCheckpointContainer);

export default ({ history, location, ...props }: OwnProps) => {
    const { clearAndAddHttpError } = useFlash();

    if (!location.state?.token) {
        history.replace('/auth/login');

        return null;
    }

    return (
        <EnhancedForm clearAndAddHttpError={clearAndAddHttpError} history={history} location={location} {...props} />
    );
};
