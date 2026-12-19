import React from 'react';
import styled from 'styled-components/macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCog, faExternalLinkAlt, faInfoCircle, faKey, faTerminal } from '@fortawesome/free-solid-svg-icons';
import { Btn, c, Field, InfoRow, Notice, Page, PageHeader, SectionCard, TextInput } from '@/components/server/v3ui';
import { ServerContext } from '@/state/server';
import { useStoreState } from 'easy-peasy';
import RenameServerBox from '@/components/server/settings/RenameServerBox';
import FlashMessageRender from '@/components/FlashMessageRender';
import Can from '@/components/elements/Can';
import ReinstallServerBox from '@/components/server/settings/ReinstallServerBox';
import MinecraftEggSwitcher from '@/components/server/settings/MinecraftEggSwitcher';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import isEqual from 'react-fast-compare';
import CopyOnClick from '@/components/elements/CopyOnClick';
import { ip } from '@/lib/formatters';

const Cols = styled.div`
    display: grid;
    gap: 14px;
    grid-template-columns: minmax(0, 1fr);

    @media (min-width: 1024px) {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        align-items: start;
    }

    & .col {
        display: grid;
        gap: 14px;
        min-width: 0;
    }
`;

const Fields = styled.div`
    display: grid;
    gap: 14px;
`;

export default () => {
    const username = useStoreState((state) => state.user.data!.username);
    const id = ServerContext.useStoreState((state) => state.server.data!.id);
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const node = ServerContext.useStoreState((state) => state.server.data!.node);
    const sftp = ServerContext.useStoreState((state) => state.server.data!.sftpDetails, isEqual);
    const minecraftEggSwitchingAvailable = ServerContext.useStoreState(
        (state) => state.server.data!.minecraftEggSwitchingAvailable
    );

    const address = `sftp://${ip(sftp.ip)}:${sftp.port}`;
    const login = `${username}.${id}`;

    return (
        <ServerContentBlock title={'Indstillinger'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faCog} />}
                    title={'Indstillinger'}
                    subtitle={'SFTP-adgang, navn og beskrivelse, og geninstallation.'}
                />
                <FlashMessageRender byKey={'settings'} />
                <Cols>
                    <div className={'col'}>
                        <Can action={'file.sftp'}>
                            <SectionCard
                                icon={<FontAwesomeIcon icon={faTerminal} />}
                                title={'SFTP'}
                                subtitle={'Upload store filer med fx FileZilla eller WinSCP.'}
                            >
                                <Fields>
                                    <Field>
                                        <span>Serveradresse</span>
                                        <CopyOnClick text={address}>
                                            <TextInput type={'text'} value={address} readOnly />
                                        </CopyOnClick>
                                    </Field>
                                    <Field>
                                        <span>Brugernavn</span>
                                        <CopyOnClick text={login}>
                                            <TextInput type={'text'} value={login} readOnly />
                                        </CopyOnClick>
                                    </Field>
                                    <Notice $tone={'good'} style={{ color: c.muted }}>
                                        <FontAwesomeIcon icon={faKey} style={{ marginTop: 2, color: c.good }} />
                                        <span>Adgangskoden er den samme, som du logger ind på panelet med.</span>
                                    </Notice>
                                    <a
                                        href={`sftp://${login}@${ip(sftp.ip)}:${sftp.port}`}
                                        style={{ textDecoration: 'none' }}
                                    >
                                        <Btn $variant={'soft'} $block type={'button'}>
                                            <FontAwesomeIcon icon={faExternalLinkAlt} /> Åbn i SFTP-program
                                        </Btn>
                                    </a>
                                </Fields>
                            </SectionCard>
                        </Can>
                        <SectionCard icon={<FontAwesomeIcon icon={faInfoCircle} />} title={'Serverinfo'} tone={'mute'}>
                            <InfoRow>
                                <span>Node</span>
                                <code>{node}</code>
                            </InfoRow>
                            <CopyOnClick text={uuid}>
                                <InfoRow style={{ cursor: 'copy' }}>
                                    <span>Server-id</span>
                                    <code>{uuid}</code>
                                </InfoRow>
                            </CopyOnClick>
                        </SectionCard>
                    </div>
                    <div className={'col'}>
                        <Can action={'settings.rename'}>
                            <RenameServerBox />
                        </Can>
                        {minecraftEggSwitchingAvailable && <MinecraftEggSwitcher />}
                        <Can action={'settings.reinstall'}>
                            <ReinstallServerBox />
                        </Can>
                    </div>
                </Cols>
            </Page>
        </ServerContentBlock>
    );
};
