import React, { useEffect, useState } from 'react';
import { ServerContext } from '@/state/server';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faExclamationTriangle, faRedoAlt } from '@fortawesome/free-solid-svg-icons';
import { Btn, Muted, Notice, SectionCard } from '@/components/server/v3ui';
import reinstallServer from '@/api/server/reinstallServer';
import { Actions, useStoreActions } from 'easy-peasy';
import { ApplicationStore } from '@/state';
import { httpErrorToHuman } from '@/api/http';
import tw from 'twin.macro';
import { Dialog } from '@/components/elements/dialog';

export default () => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const skipScripts = ServerContext.useStoreState((state) => state.server.data!.skipScripts);
    const [modalVisible, setModalVisible] = useState(false);
    const { addFlash, clearFlashes } = useStoreActions((actions: Actions<ApplicationStore>) => actions.flashes);

    const reinstall = () => {
        clearFlashes('settings');
        reinstallServer(uuid)
            .then(() => {
                addFlash({
                    key: 'settings',
                    type: 'success',
                    message: 'Geninstallationen er startet.',
                });
            })
            .catch((error) => {
                console.error(error);

                addFlash({ key: 'settings', type: 'error', message: httpErrorToHuman(error) });
            })
            .then(() => setModalVisible(false));
    };

    useEffect(() => {
        clearFlashes();
    }, []);

    if (skipScripts) {
        return (
            <SectionCard icon={<FontAwesomeIcon icon={faRedoAlt} />} title={'Geninstallér'} tone={'mute'}>
                <Muted>Geninstallation er slået fra for denne server. Kontakt support, hvis du har brug for det.</Muted>
            </SectionCard>
        );
    }

    return (
        <SectionCard
            icon={<FontAwesomeIcon icon={faRedoAlt} />}
            title={'Geninstallér server'}
            subtitle={'Kør installationen forfra.'}
            tone={'bad'}
        >
            <Dialog.Confirm
                open={modalVisible}
                title={'Geninstallér serveren?'}
                confirm={'Ja, geninstallér'}
                onClose={() => setModalVisible(false)}
                onConfirmed={reinstall}
            >
                Serveren stoppes, og nogle filer kan blive slettet eller ændret. Lav en backup først, hvis du er i
                tvivl.
            </Dialog.Confirm>
            <Notice $tone={'bad'}>
                <FontAwesomeIcon icon={faExclamationTriangle} style={{ marginTop: 2 }} />
                <span>
                    Serveren stoppes, og installationsscriptet køres igen.{' '}
                    <strong>Nogle filer kan blive slettet eller ændret</strong>, så lav en backup først.
                </span>
            </Notice>
            <div css={tw`mt-4 flex justify-end`}>
                <Btn $variant={'danger'} onClick={() => setModalVisible(true)}>
                    <FontAwesomeIcon icon={faRedoAlt} /> Geninstallér
                </Btn>
            </div>
        </SectionCard>
    );
};
