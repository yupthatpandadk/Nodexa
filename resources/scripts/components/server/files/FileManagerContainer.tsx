import React, { useEffect, useRef } from 'react';
import { httpErrorToHuman } from '@/api/http';
import { CSSTransition } from 'react-transition-group';
import Spinner from '@/components/elements/Spinner';
import FileObjectRow from '@/components/server/files/FileObjectRow';
import FileManagerBreadcrumbs from '@/components/server/files/FileManagerBreadcrumbs';
import { FileObject } from '@/api/server/files/loadDirectory';
import NewDirectoryButton from '@/components/server/files/NewDirectoryButton';
import { NavLink, useLocation } from 'react-router-dom';
import Can from '@/components/elements/Can';
import { ServerError } from '@/components/elements/ScreenBlock';
import styled from 'styled-components/macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faFolderOpen, faPlus } from '@fortawesome/free-solid-svg-icons';
import { btnStyles, c, Card, Empty, IconBadge, Notice, Page } from '@/components/server/v3ui';
import { ServerContext } from '@/state/server';
import useFileManagerSwr from '@/plugins/useFileManagerSwr';
import FileManagerStatus from '@/components/server/files/FileManagerStatus';
import MassActionsBar from '@/components/server/files/MassActionsBar';
import UploadButton from '@/components/server/files/UploadButton';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import { useStoreActions } from '@/state/hooks';
import ErrorBoundary from '@/components/elements/ErrorBoundary';
import { FileActionCheckbox } from '@/components/server/files/SelectFileCheckbox';
import { hashToPath } from '@/helpers';
import style from './style.module.css';

const Head = styled.div`
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 14px 16px;
    border-bottom: 1px solid ${c.border};

    @media (min-width: 900px) {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
    }
`;

const NewFile = styled(NavLink)`
    ${btnStyles.primary};
`;

const sortFiles = (files: FileObject[]): FileObject[] => {
    const sortedFiles: FileObject[] = files
        .sort((a, b) => a.name.localeCompare(b.name))
        .sort((a, b) => (a.isFile === b.isFile ? 0 : a.isFile ? 1 : -1));
    return sortedFiles.filter((file, index) => index === 0 || file.name !== sortedFiles[index - 1].name);
};

export default () => {
    const listRef = useRef<HTMLDivElement>(null);
    const id = ServerContext.useStoreState((state) => state.server.data!.id);
    const { hash } = useLocation();
    const { data: files, error, mutate } = useFileManagerSwr();
    const directory = ServerContext.useStoreState((state) => state.files.directory);
    const clearFlashes = useStoreActions((actions) => actions.flashes.clearFlashes);
    const setDirectory = ServerContext.useStoreActions((actions) => actions.files.setDirectory);

    const setSelectedFiles = ServerContext.useStoreActions((actions) => actions.files.setSelectedFiles);
    const selectedFilesLength = ServerContext.useStoreState((state) => state.files.selectedFiles.length);

    useEffect(() => {
        clearFlashes('files');
        setSelectedFiles([]);
        setDirectory(hashToPath(hash));
    }, [hash]);

    useEffect(() => {
        mutate();
    }, [directory]);

    const onSelectAllClick = (e: React.ChangeEvent<HTMLInputElement>) => {
        setSelectedFiles(e.currentTarget.checked ? files?.map((file) => file.name) || [] : []);
    };

    if (error) {
        return <ServerError message={httpErrorToHuman(error)} onRetry={() => mutate()} />;
    }

    const allSelected = !!files && files.length > 0 && selectedFilesLength === files.length;

    return (
        <ServerContentBlock title={'Filer'} showFlashKey={'files'}>
            <Page>
                <ErrorBoundary>
                    <Card>
                        <Head>
                            <FileManagerBreadcrumbs />
                            <Can action={'file.create'}>
                                <div className={style.manager_actions}>
                                    <FileManagerStatus />
                                    <NewDirectoryButton />
                                    <UploadButton />
                                    <NewFile to={`/server/${id}/files/new${window.location.hash}`}>
                                        <FontAwesomeIcon icon={faPlus} /> Ny fil
                                    </NewFile>
                                </div>
                            </Can>
                        </Head>
                        {!files ? (
                            <Empty>
                                <Spinner size={'large'} centered />
                            </Empty>
                        ) : !files.length ? (
                            <Empty>
                                <IconBadge $tone={'mute'} $size={48}>
                                    <FontAwesomeIcon icon={faFolderOpen} />
                                </IconBadge>
                                Mappen er tom.
                            </Empty>
                        ) : (
                            <CSSTransition nodeRef={listRef} classNames={'fade'} timeout={150} appear in>
                                <div ref={listRef}>
                                    {files.length > 250 && (
                                        <Notice $tone={'warn'} style={{ margin: 12 }}>
                                            Mappen indeholder for mange filer til browseren. Kun de første 250 vises.
                                        </Notice>
                                    )}
                                    <div className={style.list_head}>
                                        <label className={style.check}>
                                            <FileActionCheckbox
                                                type={'checkbox'}
                                                aria-label={'Vælg alle'}
                                                checked={allSelected}
                                                onChange={onSelectAllClick}
                                            />
                                        </label>
                                        <span className={style.name}>Navn</span>
                                        <span className={style.size}>Størrelse</span>
                                        <span className={style.date}>Ændret</span>
                                        <span className={style.menu} />
                                    </div>
                                    {sortFiles(files.slice(0, 250)).map((file) => (
                                        <FileObjectRow key={file.key} file={file} />
                                    ))}
                                </div>
                            </CSSTransition>
                        )}
                    </Card>
                    <MassActionsBar />
                </ErrorBoundary>
            </Page>
        </ServerContentBlock>
    );
};
