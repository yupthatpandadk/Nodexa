import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faTrashAlt } from '@fortawesome/free-solid-svg-icons';
import React, { useState } from 'react';
import { useFlashKey } from '@/plugins/useFlash';
import { deleteSSHKey, useSSHKeys } from '@/api/account/ssh-keys';
import { Dialog } from '@/components/elements/dialog';
import Code from '@/components/elements/Code';
import { Btn } from '@/components/server/v3ui';

export default ({ name, fingerprint }: { name: string; fingerprint: string }) => {
    const { clearAndAddHttpError } = useFlashKey('account');
    const [visible, setVisible] = useState(false);
    const { mutate } = useSSHKeys();

    const onClick = () => {
        clearAndAddHttpError();

        Promise.all([
            mutate((data) => data?.filter((value) => value.fingerprint !== fingerprint), false),
            deleteSSHKey(fingerprint),
        ]).catch((error) => {
            mutate(undefined, true).catch(console.error);
            clearAndAddHttpError(error);
        });
    };

    return (
        <>
            <Dialog.Confirm
                open={visible}
                title={'Slet SSH-nøgle?'}
                confirm={'Slet nøgle'}
                onConfirmed={onClick}
                onClose={() => setVisible(false)}
            >
                Nøglen <Code>{name}</Code> kan ikke længere bruges til at logge ind via SFTP.
            </Dialog.Confirm>
            <Btn
                $icon
                $variant={'danger'}
                aria-label={`Slet ${name}`}
                title={'Slet nøgle'}
                onClick={() => setVisible(true)}
            >
                <FontAwesomeIcon icon={faTrashAlt} />
            </Btn>
        </>
    );
};
