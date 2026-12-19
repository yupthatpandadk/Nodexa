import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faFileAlt, faFileArchive, faFileImport, faFolder } from '@fortawesome/free-solid-svg-icons';
import { encodePathSegments } from '@/helpers';
import { differenceInHours, format, formatDistanceToNow } from 'date-fns';
import React, { memo } from 'react';
import { FileObject } from '@/api/server/files/loadDirectory';
import FileDropdownMenu from '@/components/server/files/FileDropdownMenu';
import { ServerContext } from '@/state/server';
import { NavLink, useRouteMatch } from 'react-router-dom';
import { da } from 'date-fns/locale';
import { IconBadge } from '@/components/server/v3ui';
import isEqual from 'react-fast-compare';
import SelectFileCheckbox from '@/components/server/files/SelectFileCheckbox';
import { usePermissions } from '@/plugins/usePermissions';
import { join } from 'pathe';
import { bytesToString } from '@/lib/formatters';
import styles from './style.module.css';

const Clickable: React.FC<React.PropsWithChildren<{ file: FileObject }>> = memo(({ file, children }) => {
    const [canRead] = usePermissions(['file.read']);
    const [canReadContents] = usePermissions(['file.read-content']);
    const directory = ServerContext.useStoreState((state) => state.files.directory);

    const match = useRouteMatch();

    return (file.isFile && (!file.isEditable() || !canReadContents)) || (!file.isFile && !canRead) ? (
        <div className={styles.details}>{children}</div>
    ) : (
        <NavLink
            className={styles.details}
            to={`${match.url}${file.isFile ? '/edit' : ''}#${encodePathSegments(join(directory, file.name))}`}
        >
            {children}
        </NavLink>
    );
}, isEqual);

const when = (date: Date): string =>
    Math.abs(differenceInHours(date, new Date())) > 48
        ? format(date, 'd. MMM yyyy HH:mm', { locale: da })
        : formatDistanceToNow(date, { addSuffix: true, locale: da });

const iconFor = (file: FileObject) =>
    !file.isFile
        ? { icon: faFolder, tone: 'accent' as const }
        : file.isSymlink
        ? { icon: faFileImport, tone: 'mute' as const }
        : file.isArchiveType()
        ? { icon: faFileArchive, tone: 'warn' as const }
        : { icon: faFileAlt, tone: 'mute' as const };

const FileObjectRow = ({ file }: { file: FileObject }) => {
    const { icon, tone } = iconFor(file);

    return (
        <div
            className={styles.file_row}
            key={file.name}
            onContextMenu={(e) => {
                e.preventDefault();
                window.dispatchEvent(new CustomEvent(`pterodactyl:files:ctx:${file.key}`, { detail: e.clientX }));
            }}
        >
            <SelectFileCheckbox name={file.name} />
            <Clickable file={file}>
                <IconBadge $tone={tone} $size={34}>
                    <FontAwesomeIcon icon={icon} />
                </IconBadge>
                <div className={styles.name}>
                    {file.name}
                    <span className={styles.sub}>
                        {file.isFile ? bytesToString(file.size) + ' · ' : ''}
                        {when(file.modifiedAt)}
                    </span>
                </div>
                <div className={styles.size}>{file.isFile ? bytesToString(file.size) : ''}</div>
                <div className={styles.date} title={file.modifiedAt.toString()}>
                    {when(file.modifiedAt)}
                </div>
            </Clickable>
            <FileDropdownMenu file={file} />
        </div>
    );
};

export default memo(FileObjectRow, (prevProps, nextProps) => {
    /* eslint-disable @typescript-eslint/no-unused-vars */
    const { isArchiveType, isEditable, ...prevFile } = prevProps.file;
    const { isArchiveType: nextIsArchiveType, isEditable: nextIsEditable, ...nextFile } = nextProps.file;
    /* eslint-enable @typescript-eslint/no-unused-vars */

    return isEqual(prevFile, nextFile);
});
