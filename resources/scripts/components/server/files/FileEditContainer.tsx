import React, { useCallback, useEffect, useState } from 'react';
import getFileContents from '@/api/server/files/getFileContents';
import { httpErrorToHuman } from '@/api/http';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import saveFileContents from '@/api/server/files/saveFileContents';
import FileManagerBreadcrumbs from '@/components/server/files/FileManagerBreadcrumbs';
import { useHistory, useLocation, useParams } from 'react-router';
import FileNameModal from '@/components/server/files/FileNameModal';
import Can from '@/components/elements/Can';
import FlashMessageRender from '@/components/FlashMessageRender';
import PageContentBlock from '@/components/elements/PageContentBlock';
import { ServerError } from '@/components/elements/ScreenBlock';
import styled from 'styled-components/macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArrowLeft, faFileCode, faPlus, faSave } from '@fortawesome/free-solid-svg-icons';
import { Btn, c, Card, IconBadge, Muted, Notice, Page, PickList } from '@/components/server/v3ui';

const Head = styled.div`
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 14px 16px;
    border-radius: 16px;
    border: 1px solid ${c.border};
    background: ${c.card};

    @media (min-width: 900px) {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
    }

    & .who {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    & .name {
        font-size: 16px;
        font-weight: 700;
        color: ${c.text};
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    & .crumbs {
        margin-top: 3px;
        font-size: 12px;
    }

    & .crumbs nav {
        font-size: 12px;
    }

    & .crumbs .root {
        padding: 2px 7px;
    }

    & .actions {
        display: flex;
        gap: 8px;
        align-items: center;
    }
`;
import modes from '@/modes';
import useFlash from '@/plugins/useFlash';
import { ServerContext } from '@/state/server';
import ErrorBoundary from '@/components/elements/ErrorBoundary';
import { encodePathSegments, hashToPath } from '@/helpers';
import { dirname } from 'pathe';
import CodemirrorEditor from '@/components/elements/CodemirrorEditor';

const getNewFileDraftKey = (uuid: string, directory: string) => `pterodactyl:new-file:${uuid}:${directory}`;

export default () => {
    const [error, setError] = useState('');
    const { action } = useParams<{ action: 'new' | string }>();
    const [loading, setLoading] = useState(action === 'edit');
    const [content, setContent] = useState('');
    const [modalVisible, setModalVisible] = useState(false);
    const [mode, setMode] = useState('text/plain');

    const history = useHistory();
    const { hash } = useLocation();

    const id = ServerContext.useStoreState((state) => state.server.data!.id);
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const setDirectory = ServerContext.useStoreActions((actions) => actions.files.setDirectory);
    const { addError, clearFlashes } = useFlash();

    const filePath = hashToPath(hash);
    const directory = action === 'new' ? filePath : dirname(filePath);
    const draftKey = action === 'new' ? getNewFileDraftKey(uuid, directory) : undefined;
    const saveDraft = useCallback(
        (value: string) => {
            if (!draftKey) return;

            if (value.length > 0) {
                sessionStorage.setItem(draftKey, value);
            } else {
                sessionStorage.removeItem(draftKey);
            }
        },
        [draftKey]
    );

    let fetchFileContent: null | (() => Promise<string>) = null;

    useEffect(() => {
        setDirectory(directory);
    }, [directory, setDirectory]);

    useEffect(() => {
        if (!draftKey) return;

        setContent(sessionStorage.getItem(draftKey) || '');
    }, [draftKey]);

    useEffect(() => {
        if (action === 'new') return;

        setError('');
        setLoading(true);
        getFileContents(uuid, filePath)
            .then(setContent)
            .catch((error) => {
                console.error(error);
                setError(httpErrorToHuman(error));
            })
            .then(() => setLoading(false));
    }, [action, uuid, filePath]);

    const save = async (name?: string) => {
        if (!fetchFileContent) {
            return;
        }

        setLoading(true);
        clearFlashes('files:view');

        let redirecting = false;

        try {
            const content = await fetchFileContent();

            await saveFileContents(uuid, name || filePath, content);

            if (name) {
                if (draftKey) {
                    sessionStorage.removeItem(draftKey);
                }

                history.push(`/server/${id}/files/edit#/${encodePathSegments(name)}`);
                redirecting = true;
                return;
            }
        } catch (error) {
            console.error(error);
            addError({ message: httpErrorToHuman(error), key: 'files:view' });
        } finally {
            if (!redirecting) {
                setLoading(false);
            }
        }
    };

    if (error) {
        return <ServerError message={error} onBack={() => history.goBack()} />;
    }

    const path = hashToPath(hash);
    const fileName = action === 'edit' ? path.split('/').pop() || path : 'Ny fil';
    const folder = action === 'edit' ? dirname(path) : directory;

    return (
        <PageContentBlock>
            <Page>
                <FlashMessageRender byKey={'files:view'} />
                <Head>
                    <div className={'who'}>
                        <Btn
                            $variant={'soft'}
                            $icon
                            type={'button'}
                            aria-label={'Tilbage til mappen'}
                            title={'Tilbage til mappen'}
                            onClick={() =>
                                history.push(
                                    `/server/${id}/files${
                                        folder && folder !== '/' ? `#${encodePathSegments(folder)}` : ''
                                    }`
                                )
                            }
                        >
                            <FontAwesomeIcon icon={faArrowLeft} />
                        </Btn>
                        <IconBadge $size={40}>
                            <FontAwesomeIcon icon={faFileCode} />
                        </IconBadge>
                        <div style={{ minWidth: 0 }}>
                            <div className={'name'}>{fileName}</div>
                            <ErrorBoundary>
                                <div className={'crumbs'}>
                                    <FileManagerBreadcrumbs withinFileEditor isNewFile={action !== 'edit'} />
                                </div>
                            </ErrorBoundary>
                        </div>
                    </div>
                    <div className={'actions'}>
                        <div style={{ minWidth: 150, flex: 1 }}>
                            <PickList
                                label={'Sprog'}
                                value={mode}
                                onChange={setMode}
                                options={modes.map((m) => ({ value: m.mime, label: m.name }))}
                            />
                        </div>
                        {action === 'edit' ? (
                            <Can action={'file.update'}>
                                <Btn $variant={'primary'} onClick={() => save()} disabled={loading} title={'Ctrl+S'}>
                                    <FontAwesomeIcon icon={faSave} /> Gem
                                </Btn>
                            </Can>
                        ) : (
                            <Can action={'file.create'}>
                                <Btn $variant={'primary'} onClick={() => setModalVisible(true)} disabled={loading}>
                                    <FontAwesomeIcon icon={faPlus} /> Opret fil
                                </Btn>
                            </Can>
                        )}
                    </div>
                </Head>
                {hash.replace(/^#/, '').endsWith('.pteroignore') && (
                    <Notice $tone={'warn'}>
                        Filer og mapper i <code>.pteroignore</code> kommer ikke med i backups. Brug <code>*</code> som
                        jokertegn og <code>!</code> foran en linje for at tage noget med alligevel.
                    </Notice>
                )}
                <FileNameModal
                    visible={modalVisible}
                    onDismissed={() => setModalVisible(false)}
                    onFileNamed={(name) => {
                        setModalVisible(false);
                        save(name);
                    }}
                />
                <Card style={{ position: 'relative' }}>
                    <SpinnerOverlay visible={loading} />
                    <CodemirrorEditor
                        mode={mode}
                        filename={hash.replace(/^#/, '')}
                        onModeChanged={setMode}
                        initialContent={content}
                        fetchContent={(value) => {
                            fetchFileContent = value;
                        }}
                        onContentSaved={() => {
                            if (action !== 'edit') {
                                setModalVisible(true);
                            } else {
                                save();
                            }
                        }}
                        onContentChanged={action === 'new' ? saveDraft : undefined}
                    />
                </Card>
                <Muted style={{ fontSize: 12, textAlign: 'right' }}>Tip: Gem med Ctrl+S / ⌘S.</Muted>
            </Page>
        </PageContentBlock>
    );
};
