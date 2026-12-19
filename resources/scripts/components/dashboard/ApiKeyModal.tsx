import React, { useContext } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faKey } from '@fortawesome/free-solid-svg-icons';
import asModal from '@/hoc/asModal';
import ModalContext from '@/context/ModalContext';
import CopyOnClick from '@/components/elements/CopyOnClick';
import { Btn, DialogActions, DialogTitle, Notice, c } from '@/components/server/v3ui';

interface Props {
    apiKey: string;
}

const ApiKeyModal = ({ apiKey }: Props) => {
    const { dismiss } = useContext(ModalContext);

    return (
        <>
            <DialogTitle
                icon={<FontAwesomeIcon icon={faKey} />}
                title={'Din nye API-nøgle'}
                subtitle={'Tryk på nøglen for at kopiere den.'}
            />
            <CopyOnClick text={apiKey}>
                <pre
                    style={{
                        margin: 0,
                        padding: '12px 14px',
                        overflowX: 'auto',
                        borderRadius: 12,
                        border: `1px solid ${c.border}`,
                        background: c.bg,
                        color: c.text,
                        fontSize: 13,
                        cursor: 'pointer',
                    }}
                >
                    <code style={{ fontFamily: 'ui-monospace, SFMono-Regular, Menlo, monospace' }}>{apiKey}</code>
                </pre>
            </CopyOnClick>
            <Notice style={{ marginTop: 12 }}>Gem nøglen et sikkert sted. Den vises ikke igen.</Notice>
            <DialogActions>
                <Btn $variant={'primary'} type={'button'} onClick={() => dismiss()}>
                    Jeg har gemt nøglen
                </Btn>
            </DialogActions>
        </>
    );
};

ApiKeyModal.displayName = 'ApiKeyModal';

export default asModal<Props>({
    closeOnEscape: false,
    closeOnBackground: false,
})(ApiKeyModal);
