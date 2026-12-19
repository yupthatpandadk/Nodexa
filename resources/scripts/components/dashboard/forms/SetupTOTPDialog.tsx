import React, { useContext, useEffect, useState } from 'react';
import { Dialog, DialogWrapperContext } from '@/components/elements/dialog';
import getTwoFactorTokenData, { TwoFactorTokenData } from '@/api/account/getTwoFactorTokenData';
import { useFlashKey } from '@/plugins/useFlash';
import { QRCodeSVG } from 'qrcode.react';
import Spinner from '@/components/elements/Spinner';
import { Btn, Field, Muted, TextInput, c } from '@/components/server/v3ui';
import CopyOnClick from '@/components/elements/CopyOnClick';
import Tooltip from '@/components/elements/tooltip/Tooltip';
import enableAccountTwoFactor from '@/api/account/enableAccountTwoFactor';
import FlashMessageRender from '@/components/FlashMessageRender';
import { Actions, useStoreActions } from 'easy-peasy';
import { ApplicationStore } from '@/state';
import asDialog from '@/hoc/asDialog';

interface Props {
    onTokens: (tokens: string[]) => void;
}

const ConfigureTwoFactorForm = ({ onTokens }: Props) => {
    const [submitting, setSubmitting] = useState(false);
    const [value, setValue] = useState('');
    const [password, setPassword] = useState('');
    const [token, setToken] = useState<TwoFactorTokenData | null>(null);
    const { clearAndAddHttpError } = useFlashKey('account:two-step');
    const updateUserData = useStoreActions((actions: Actions<ApplicationStore>) => actions.user.updateUserData);

    const { close, setProps } = useContext(DialogWrapperContext);

    useEffect(() => {
        getTwoFactorTokenData()
            .then(setToken)
            .catch((error) => clearAndAddHttpError(error));
    }, []);

    useEffect(() => {
        setProps((state) => ({ ...state, preventExternalClose: submitting }));
    }, [submitting]);

    const submit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        e.stopPropagation();

        if (submitting) return;

        setSubmitting(true);
        clearAndAddHttpError();
        enableAccountTwoFactor(value, password)
            .then((tokens) => {
                updateUserData({ useTotp: true });
                onTokens(tokens);
            })
            .catch((error) => {
                clearAndAddHttpError(error);
                setSubmitting(false);
            });
    };

    return (
        <form id={'enable-totp-form'} onSubmit={submit}>
            <FlashMessageRender byKey={'account:two-step'} className={'mt-4'} />
            <div
                style={{
                    width: 200,
                    height: 200,
                    margin: '22px auto 0',
                    padding: 12,
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    borderRadius: 16,
                    background: '#ffffff',
                    boxShadow: '0 12px 40px rgba(0, 0, 0, 0.45)',
                }}
            >
                {!token ? (
                    <Spinner />
                ) : (
                    <QRCodeSVG value={token.image_url_data} style={{ width: '100%', height: '100%' }} />
                )}
            </div>
            <CopyOnClick text={token?.secret}>
                <p
                    style={{
                        margin: '12px auto 0',
                        width: 'fit-content',
                        padding: '6px 12px',
                        borderRadius: 8,
                        border: `1px solid ${c.border}`,
                        background: c.bg,
                        fontFamily: 'ui-monospace, SFMono-Regular, Menlo, monospace',
                        fontSize: 13,
                        letterSpacing: '0.04em',
                        color: c.text,
                        cursor: 'pointer',
                    }}
                    title={'Kopiér koden'}
                >
                    {token?.secret.match(/.{1,4}/g)!.join(' ') || 'Indlæser…'}
                </p>
            </CopyOnClick>
            <Muted id={'totp-code-description'} style={{ marginTop: 20, lineHeight: 1.55 }}>
                Scan QR-koden med din authenticator-app (fx Google Authenticator, Microsoft Authenticator eller
                1Password), og skriv den 6-cifrede kode nedenfor. Kan du ikke scanne? Tryk på koden ovenfor for at
                kopiere den.
            </Muted>
            <div style={{ display: 'grid', gap: 14, marginTop: 16 }}>
                <Field htmlFor={'totp-code'}>
                    <span>Kode fra appen</span>
                    <TextInput
                        id={'totp-code'}
                        aria-describedby={'totp-code-description'}
                        value={value}
                        onChange={(e) => setValue(e.currentTarget.value.replace(/\D/g, '').slice(0, 6))}
                        placeholder={'000000'}
                        type={'text'}
                        inputMode={'numeric'}
                        autoComplete={'one-time-code'}
                        pattern={'\\d{6}'}
                        style={{ fontSize: 18, letterSpacing: '0.3em', textAlign: 'center', height: 46 }}
                    />
                </Field>
                <Field htmlFor={'totp-password'}>
                    <span>Din adgangskode</span>
                    <TextInput
                        id={'totp-password'}
                        type={'password'}
                        autoComplete={'current-password'}
                        value={password}
                        onChange={(e) => setPassword(e.currentTarget.value)}
                    />
                </Field>
            </div>
            <Dialog.Footer>
                <Btn type={'button'} onClick={close}>
                    Annuller
                </Btn>
                <Tooltip
                    disabled={password.length > 0 && value.length === 6}
                    content={!token ? 'Venter på QR-koden…' : 'Skriv den 6-cifrede kode og din adgangskode.'}
                    delay={100}
                >
                    <Btn
                        $variant={'primary'}
                        disabled={!token || value.length !== 6 || !password.length}
                        type={'submit'}
                        form={'enable-totp-form'}
                    >
                        Slå til
                    </Btn>
                </Tooltip>
            </Dialog.Footer>
        </form>
    );
};

export default asDialog({
    title: 'Slå tofaktorgodkendelse til',
    description: 'Beskyt din konto mod uvedkommende. Du skal skrive en kode fra din telefon, hver gang du logger ind.',
})(ConfigureTwoFactorForm);
