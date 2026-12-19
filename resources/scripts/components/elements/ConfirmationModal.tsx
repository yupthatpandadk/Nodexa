import React, { useContext } from 'react';
import { Btn, DialogActions, c } from '@/components/server/v3ui';
import asModal from '@/hoc/asModal';
import ModalContext from '@/context/ModalContext';

type Props = {
    title: string;
    buttonText: string;
    onConfirmed: () => void;
    showSpinnerOverlay?: boolean;
};

const ConfirmationModal: React.FC<React.PropsWithChildren<Props>> = ({ title, children, buttonText, onConfirmed }) => {
    const { dismiss } = useContext(ModalContext);

    return (
        <>
            <h2 style={{ margin: '0 0 10px', fontSize: 18, fontWeight: 700, color: c.text }}>{title}</h2>
            <div style={{ fontSize: 14, lineHeight: 1.55, color: c.muted }}>{children}</div>
            <DialogActions>
                <Btn type={'button'} onClick={() => dismiss()}>
                    Annuller
                </Btn>
                <Btn $variant={'danger'} type={'button'} onClick={() => onConfirmed()}>
                    {buttonText}
                </Btn>
            </DialogActions>
        </>
    );
};

ConfirmationModal.displayName = 'ConfirmationModal';

export default asModal<React.PropsWithChildren<Props>>((props) => ({
    showSpinnerOverlay: props.showSpinnerOverlay,
}))(ConfirmationModal);
