import React, { useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faUserPlus } from '@fortawesome/free-solid-svg-icons';
import EditSubuserModal from '@/components/server/users/EditSubuserModal';
import { Btn } from '@/components/server/v3ui';

export default () => {
    const [visible, setVisible] = useState(false);

    return (
        <>
            <EditSubuserModal visible={visible} onModalDismissed={() => setVisible(false)} />
            <Btn $variant={'primary'} onClick={() => setVisible(true)}>
                <FontAwesomeIcon icon={faUserPlus} /> Invitér bruger
            </Btn>
        </>
    );
};
