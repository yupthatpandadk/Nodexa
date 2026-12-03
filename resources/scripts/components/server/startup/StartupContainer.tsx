import React, { useCallback, useEffect, useState } from 'react';
import styled from 'styled-components/macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faRocket } from '@fortawesome/free-solid-svg-icons';
import CopyOnClick from '@/components/elements/CopyOnClick';
import { c, Card, CardBody, CardHead, Muted, Page, PageHeader, PickList, TextInput } from '@/components/server/v3ui';
import VariableBox from '@/components/server/startup/VariableBox';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import getServerStartup from '@/api/swr/getServerStartup';
import Spinner from '@/components/elements/Spinner';
import { ServerError } from '@/components/elements/ScreenBlock';
import { httpErrorToHuman } from '@/api/http';
import { ServerContext } from '@/state/server';
import { useDeepCompareEffect } from '@/plugins/useDeepCompareEffect';
import isEqual from 'react-fast-compare';
import setSelectedDockerImage from '@/api/server/setSelectedDockerImage';
import InputSpinner from '@/components/elements/InputSpinner';
import useFlash from '@/plugins/useFlash';

const Top = styled.div`
    display: grid;
    gap: 14px;
    grid-template-columns: minmax(0, 1fr);

    @media (min-width: 1024px) {
        grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
    }
`;

const Vars = styled.div`
    display: grid;
    gap: 12px;
    grid-template-columns: minmax(0, 1fr);

    @media (min-width: 768px) {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
`;

const Command = styled.div`
    display: flex;
    gap: 10px;
    padding: 12px 14px;
    border-radius: 10px;
    border: 1px solid ${c.border};
    background: ${c.bg};
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 13px;
    color: ${c.text};
    word-break: break-all;

    & .prompt {
        color: ${c.accent};
        user-select: none;
    }
`;

const StartupContainer = () => {
    const [loading, setLoading] = useState(false);
    const { clearFlashes, clearAndAddHttpError } = useFlash();

    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const variables = ServerContext.useStoreState(
        ({ server }) => ({
            variables: server.data!.variables,
            invocation: server.data!.invocation,
            dockerImage: server.data!.dockerImage,
        }),
        isEqual
    );

    const { data, error, isValidating, mutate } = getServerStartup(uuid, {
        ...variables,
        dockerImages: { [variables.dockerImage]: variables.dockerImage },
    });

    const setServerFromState = ServerContext.useStoreActions((actions) => actions.server.setServerFromState);
    const isCustomImage =
        data &&
        !Object.values(data.dockerImages)
            .map((v) => v.toLowerCase())
            .includes(variables.dockerImage.toLowerCase());

    useEffect(() => {
        // Since we're passing in initial data this will not trigger on mount automatically. We
        // want to always fetch fresh information from the API however when we're loading the startup
        // information.
        mutate();
    }, []);

    useDeepCompareEffect(() => {
        if (!data) return;

        setServerFromState((s) => ({
            ...s,
            invocation: data.invocation,
            variables: data.variables,
        }));
    }, [data]);

    const updateSelectedDockerImage = useCallback(
        (image: string) => {
            setLoading(true);
            clearFlashes('startup:image');

            setSelectedDockerImage(uuid, image)
                .then(() => setServerFromState((s) => ({ ...s, dockerImage: image })))
                .catch((error) => {
                    console.error(error);
                    clearAndAddHttpError({ key: 'startup:image', error });
                })
                .then(() => setLoading(false));
        },
        [uuid]
    );

    return !data ? (
        !error || (error && isValidating) ? (
            <Spinner centered size={Spinner.Size.LARGE} />
        ) : (
            <ServerError title={'Oops!'} message={httpErrorToHuman(error)} onRetry={() => mutate()} />
        )
    ) : (
        <ServerContentBlock title={'Opstart'} showFlashKey={'startup:image'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faRocket} />}
                    title={'Opstart'}
                    subtitle={'Hvordan serveren starter. Ændringer gælder fra næste genstart.'}
                />
                <Top>
                    <Card>
                        <CardHead>
                            <h2>Startkommando</h2>
                            <small>Bygges ud fra variablerne nedenfor</small>
                        </CardHead>
                        <CardBody>
                            <CopyOnClick text={data.invocation}>
                                <Command>
                                    <span className={'prompt'}>$</span>
                                    {data.invocation}
                                </Command>
                            </CopyOnClick>
                        </CardBody>
                    </Card>
                    <Card style={{ overflow: 'visible' }}>
                        <CardHead>
                            <h2>Docker-image</h2>
                            <small>Programversion</small>
                        </CardHead>
                        <CardBody>
                            {Object.keys(data.dockerImages).length > 1 && !isCustomImage ? (
                                <>
                                    <InputSpinner visible={loading}>
                                        <PickList
                                            label={'Docker-image'}
                                            value={variables.dockerImage}
                                            onChange={updateSelectedDockerImage}
                                            options={Object.keys(data.dockerImages).map((key) => ({
                                                value: data.dockerImages[key],
                                                label: key,
                                            }))}
                                        />
                                    </InputSpinner>
                                    <Muted style={{ fontSize: 12, marginTop: 8 }}>
                                        Vælg fx en anden Node.js- eller Java-version. Genstart serveren bagefter.
                                    </Muted>
                                </>
                            ) : (
                                <>
                                    <TextInput disabled readOnly value={variables.dockerImage} />
                                    {isCustomImage && (
                                        <Muted style={{ fontSize: 12, marginTop: 8 }}>
                                            Docker-imaget er sat af en administrator og kan ikke ændres her.
                                        </Muted>
                                    )}
                                </>
                            )}
                        </CardBody>
                    </Card>
                </Top>
                <h3 style={{ margin: '10px 2px 0', fontSize: 16, fontWeight: 600, color: c.text }}>Variabler</h3>
                <Vars>
                    {data.variables.map((variable) => (
                        <VariableBox key={variable.envVariable} variable={variable} />
                    ))}
                </Vars>
            </Page>
        </ServerContentBlock>
    );
};

export default StartupContainer;
