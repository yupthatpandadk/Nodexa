import React, { useEffect, useState } from 'react';
import { useStoreState } from 'easy-peasy';
import { ApplicationStore } from '@/state';
import tw from 'twin.macro';
import { Button } from '@/components/elements/button/index';
import SetupTOTPDialog from '@/components/dashboard/forms/SetupTOTPDialog';
import RecoveryTokensDialog from '@/components/dashboard/forms/RecoveryTokensDialog';
import DisableTOTPDialog from '@/components/dashboard/forms/DisableTOTPDialog';
import { useFlashKey } from '@/plugins/useFlash';

export default () => {
    const [tokens, setTokens] = useState<string[]>([]);
    const [visible, setVisible] = useState<'enable' | 'disable' | null>(null);
    const isEnabled = useStoreState((state: ApplicationStore) => state.user.data!.useTotp);
    const { clearAndAddHttpError } = useFlashKey('account:two-step');

    useEffect(() => {
        return () => {
            clearAndAddHttpError();
        };
    }, [visible]);

    const onTokens = (tokens: string[]) => {
        setTokens(tokens);
        setVisible(null);
    };

    return (
        <div>
            <SetupTOTPDialog open={visible === 'enable'} onClose={() => setVisible(null)} onTokens={onTokens} />
            <RecoveryTokensDialog tokens={tokens} open={tokens.length > 0} onClose={() => setTokens([])} />
            <DisableTOTPDialog open={visible === 'disable'} onClose={() => setVisible(null)} />
            <p css={tw`text-sm`} style={{ margin: 0, color: '#a1a1aa', lineHeight: 1.55 }}>
                {isEnabled
                    ? 'Når du logger ind, skal du også skrive en kode fra din authenticator-app. Gem dine gendannelseskoder et sikkert sted.'
                    : 'Med tofaktorgodkendelse skal du også skrive en kode fra en app som Google Authenticator eller 1Password, når du logger ind. Så er en lækket adgangskode ikke nok.'}
            </p>
            <div css={tw`mt-5`}>
                {isEnabled ? (
                    <Button.Danger onClick={() => setVisible('disable')}>Slå 2FA fra</Button.Danger>
                ) : (
                    <Button onClick={() => setVisible('enable')}>Slå 2FA til</Button>
                )}
            </div>
        </div>
    );
};
