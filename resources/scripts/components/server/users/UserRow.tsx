import React, { useState } from 'react';
import { Subuser } from '@/state/server/subusers';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faPencilAlt } from '@fortawesome/free-solid-svg-icons';
import RemoveSubuserButton from '@/components/server/users/RemoveSubuserButton';
import EditSubuserModal from '@/components/server/users/EditSubuserModal';
import Can from '@/components/elements/Can';
import { useStoreState } from 'easy-peasy';
import { Btn, c, Pill, RowCard } from '@/components/server/v3ui';

interface Props {
    subuser: Subuser;
}

export default ({ subuser }: Props) => {
    const uuid = useStoreState((state) => state.user!.data!.uuid);
    const [visible, setVisible] = useState(false);
    const count = subuser.permissions.filter((permission) => permission !== 'websocket.connect').length;

    return (
        <RowCard>
            <EditSubuserModal subuser={subuser} visible={visible} onModalDismissed={() => setVisible(false)} />
            <img
                src={`${subuser.image}?s=120`}
                alt={''}
                style={{ width: 40, height: 40, borderRadius: 12, border: `1px solid ${c.border}`, flex: 'none' }}
            />
            <div className={'grow'}>
                <span className={'title'}>{subuser.username || subuser.email}</span>
                <span className={'sub'}>{subuser.email}</span>
            </div>
            <Pill $tone={subuser.twoFactorEnabled ? 'good' : 'warn'}>
                {subuser.twoFactorEnabled ? '2FA til' : 'Uden 2FA'}
            </Pill>
            <Pill $tone={'mute'}>
                {count} {count === 1 ? 'rettighed' : 'rettigheder'}
            </Pill>
            {subuser.uuid !== uuid && (
                <div style={{ display: 'flex', gap: 8 }}>
                    <Can action={'user.update'}>
                        <Btn $variant={'soft'} onClick={() => setVisible(true)}>
                            <FontAwesomeIcon icon={faPencilAlt} /> Rettigheder
                        </Btn>
                    </Can>
                    <Can action={'user.delete'}>
                        <RemoveSubuserButton subuser={subuser} />
                    </Can>
                </div>
            )}
        </RowCard>
    );
};
