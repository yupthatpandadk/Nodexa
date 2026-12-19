import React from 'react';
import { Dialog, DialogProps } from '@/components/elements/dialog';
import { Btn, Notice, c } from '@/components/server/v3ui';
import CopyOnClick from '@/components/elements/CopyOnClick';

interface RecoveryTokenDialogProps extends DialogProps {
    tokens: string[];
}

export default ({ tokens, open, onClose }: RecoveryTokenDialogProps) => {
    const grouped = [] as [string, string][];
    tokens.forEach((token, index) => {
        if (index % 2 === 0) {
            grouped.push([token, tokens[index + 1] || '']);
        }
    });

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={'Tofaktorgodkendelse er slået til'}
            description={
                'Gem koderne nedenfor et sikkert sted. Mister du din telefon, kan du logge ind med en af dem. Hver kode virker én gang.'
            }
            hideCloseIcon
            preventExternalClose
        >
            <Dialog.Icon position={'container'} type={'success'} />
            <CopyOnClick text={tokens.join('\n')} showInNotification={false}>
                <pre
                    style={{
                        marginTop: 22,
                        padding: '12px 16px',
                        borderRadius: 12,
                        border: `1px solid ${c.border}`,
                        background: c.bg,
                        color: c.text,
                        fontSize: 14,
                        lineHeight: 1.8,
                        cursor: 'pointer',
                    }}
                    title={'Kopiér alle koder'}
                >
                    {grouped.map((value) => (
                        <span key={value.join('_')} className={'block'}>
                            {value[0]}
                            <span className={'mx-2 selection:bg-gray-800'}>&nbsp;</span>
                            {value[1]}
                            <span className={'selection:bg-gray-800'}>&nbsp;</span>
                        </span>
                    ))}
                </pre>
            </CopyOnClick>
            <Notice $tone={'bad'} style={{ marginTop: 12 }}>
                Koderne vises ikke igen. Tryk på dem for at kopiere, og gem dem nu.
            </Notice>
            <Dialog.Footer>
                <Btn $variant={'primary'} onClick={onClose}>
                    Jeg har gemt koderne
                </Btn>
            </Dialog.Footer>
        </Dialog>
    );
};
