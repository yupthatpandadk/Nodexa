import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faPlay, faRedoAlt, faSkull, faStop } from '@fortawesome/free-solid-svg-icons';
import Can from '@/components/elements/Can';
import { ServerContext } from '@/state/server';
import { PowerAction } from '@/components/server/console/ServerConsoleContainer';
import { Dialog } from '@/components/elements/dialog';
import { Btn } from '@/components/server/v3ui';

interface PowerButtonProps {
    className?: string;
}

export default ({ className }: PowerButtonProps) => {
    const [open, setOpen] = useState(false);
    const status = ServerContext.useStoreState((state) => state.status.value);
    const instance = ServerContext.useStoreState((state) => state.socket.instance);

    const killable = status === 'stopping';
    const onButtonClick = (
        action: PowerAction | 'kill-confirmed',
        e: React.MouseEvent<HTMLButtonElement, MouseEvent>
    ): void => {
        e.preventDefault();
        if (action === 'kill') {
            return setOpen(true);
        }

        if (instance) {
            setOpen(false);
            instance.send('set state', action === 'kill-confirmed' ? 'kill' : action);
        }
    };

    useEffect(() => {
        if (status === 'offline') {
            setOpen(false);
        }
    }, [status]);

    return (
        <div className={className}>
            <Dialog.Confirm
                open={open}
                hideCloseIcon
                onClose={() => setOpen(false)}
                title={'Tving serveren til at stoppe?'}
                confirm={'Tving stop'}
                onConfirmed={onButtonClick.bind(this, 'kill-confirmed')}
            >
                Serveren lukkes med det samme uden at gemme. Det kan ødelægge data, der er ved at blive skrevet.
            </Dialog.Confirm>
            <Can action={'control.start'}>
                <Btn
                    $variant={'good'}
                    style={{ flex: 1 }}
                    disabled={status !== 'offline'}
                    onClick={onButtonClick.bind(this, 'start')}
                >
                    <FontAwesomeIcon icon={faPlay} /> Start
                </Btn>
            </Can>
            <Can action={'control.restart'}>
                <Btn
                    $variant={'soft'}
                    style={{ flex: 1 }}
                    disabled={!status}
                    onClick={onButtonClick.bind(this, 'restart')}
                >
                    <FontAwesomeIcon icon={faRedoAlt} /> Genstart
                </Btn>
            </Can>
            <Can action={'control.stop'}>
                <Btn
                    $variant={'danger'}
                    style={{ flex: 1 }}
                    disabled={status === 'offline'}
                    onClick={onButtonClick.bind(this, killable ? 'kill' : 'stop')}
                >
                    <FontAwesomeIcon icon={killable ? faSkull : faStop} /> {killable ? 'Tving stop' : 'Stop'}
                </Btn>
            </Can>
        </div>
    );
};
