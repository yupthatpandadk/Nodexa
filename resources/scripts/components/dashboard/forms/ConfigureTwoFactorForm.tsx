import React, { useEffect, useState } from 'react';
import { useStoreState } from 'easy-peasy';
import { ApplicationStore } from '@/state';
import { Btn, Muted } from '@/components/server/v3ui';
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
            <Muted style={{ lineHeight: 1.55 }}>
                {isEnabled
                    ? 'Når du logger ind, skal du også skrive en kode fra din authenticator-app. Gem dine gendannelseskoder et sikkert sted.'
                    : 'Med tofaktorgodkendelse skal du også skrive en kode fra en app som Google Authenticator eller 1Password, når du logger ind. Så er en lækket adgangskode ikke nok.'}
            </Muted>
            <div style={{ marginTop: 18 }}>
                {isEnabled ? (
                    <Btn $variant={'danger'} onClick={() => setVisible('disable')}>
                        Slå 2FA fra
                    </Btn>
                ) : (
                    <Btn $variant={'primary'} onClick={() => setVisible('enable')}>
                        Slå 2FA til
                    </Btn>
                )}
            </div>
        </div>
    );
};
