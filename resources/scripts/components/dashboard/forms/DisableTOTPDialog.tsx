import React, { useContext, useEffect, useState } from 'react';
import asDialog from '@/hoc/asDialog';
import { Dialog, DialogWrapperContext } from '@/components/elements/dialog';
import { Btn, Field, TextInput } from '@/components/server/v3ui';
import Tooltip from '@/components/elements/tooltip/Tooltip';
import disableAccountTwoFactor from '@/api/account/disableAccountTwoFactor';
import { useFlashKey } from '@/plugins/useFlash';
import { useStoreActions } from '@/state/hooks';
import FlashMessageRender from '@/components/FlashMessageRender';

const DisableTOTPDialog = () => {
    const [submitting, setSubmitting] = useState(false);
    const [password, setPassword] = useState('');
    const { clearAndAddHttpError } = useFlashKey('account:two-step');
    const { close, setProps } = useContext(DialogWrapperContext);
    const updateUserData = useStoreActions((actions) => actions.user.updateUserData);

    useEffect(() => {
        setProps((state) => ({ ...state, preventExternalClose: submitting }));
    }, [submitting]);

    const submit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        e.stopPropagation();

        if (submitting) return;

        setSubmitting(true);
        clearAndAddHttpError();
        disableAccountTwoFactor(password)
            .then(() => {
                updateUserData({ useTotp: false });
                close();
            })
            .catch(clearAndAddHttpError)
            .then(() => setSubmitting(false));
    };

    return (
        <form id={'disable-totp-form'} className={'mt-6'} onSubmit={submit}>
            <FlashMessageRender byKey={'account:two-step'} className={'-mt-2 mb-6'} />
            <Field htmlFor={'totp-password'}>
                <span>Adgangskode</span>
                <TextInput
                    id={'totp-password'}
                    type={'password'}
                    autoComplete={'current-password'}
                    value={password}
                    onChange={(e) => setPassword(e.currentTarget.value)}
                />
            </Field>
            <Dialog.Footer>
                <Btn type={'button'} onClick={close}>
                    Annuller
                </Btn>
                <Tooltip delay={100} disabled={password.length > 0} content={'Skriv din adgangskode for at fortsætte.'}>
                    <Btn
                        $variant={'danger'}
                        type={'submit'}
                        form={'disable-totp-form'}
                        disabled={submitting || !password.length}
                    >
                        Slå fra
                    </Btn>
                </Tooltip>
            </Dialog.Footer>
        </form>
    );
};

export default asDialog({
    title: 'Slå tofaktorgodkendelse fra',
    description: 'Din konto bliver mindre sikker, når login kun kræver en adgangskode.',
})(DisableTOTPDialog);
