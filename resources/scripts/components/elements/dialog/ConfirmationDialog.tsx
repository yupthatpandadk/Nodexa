import React from 'react';
import { Dialog, RenderDialogProps } from './';
import { Btn } from '@/components/server/v3ui';

type ConfirmationProps = Omit<RenderDialogProps, 'description' | 'children'> & {
    children: React.ReactNode;
    confirm?: string | undefined;
    onConfirmed: (e: React.MouseEvent<HTMLButtonElement, MouseEvent>) => void;
};

export default ({ confirm = 'OK', children, onConfirmed, ...props }: ConfirmationProps) => {
    return (
        <Dialog {...props} description={typeof children === 'string' ? children : undefined}>
            {typeof children !== 'string' && children}
            <Dialog.Footer>
                <Btn $variant={'soft'} onClick={props.onClose}>
                    Annullér
                </Btn>
                <Btn $variant={'danger'} onClick={onConfirmed}>
                    {confirm}
                </Btn>
            </Dialog.Footer>
        </Dialog>
    );
};
