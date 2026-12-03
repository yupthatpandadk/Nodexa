import React, { useEffect, useState } from 'react';
import { ServerContext } from '@/state/server';
import { NavLink, useLocation } from 'react-router-dom';
import { encodePathSegments, hashToPath } from '@/helpers';
import styled from 'styled-components/macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faChevronRight, faHome } from '@fortawesome/free-solid-svg-icons';
import { c } from '@/components/server/v3ui';

const Crumbs = styled.nav`
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px 8px;
    min-width: 0;
    font-size: 14px;
    color: ${c.muted};

    & a {
        color: ${c.muted};
        text-decoration: none;
        border-radius: 6px;
        transition: color 0.12s ease;
        max-width: 220px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;

        &:hover {
            color: ${c.text};
        }
    }

    & .root {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 6px 10px;
        background: color-mix(in srgb, #ffffff 5%, ${c.card});
        border: 1px solid ${c.border};
        border-radius: 9px;
        color: ${c.text};
    }

    & .root svg {
        color: ${c.accent};
    }

    & .sep {
        width: 9px;
        color: ${c.dim};
    }

    & .current {
        color: ${c.text};
        font-weight: 600;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        max-width: 260px;
    }
`;

interface Props {
    renderLeft?: JSX.Element;
    withinFileEditor?: boolean;
    isNewFile?: boolean;
}

export default ({ renderLeft, withinFileEditor, isNewFile }: Props) => {
    const [file, setFile] = useState<string | null>(null);
    const id = ServerContext.useStoreState((state) => state.server.data!.id);
    const directory = ServerContext.useStoreState((state) => state.files.directory);
    const { hash } = useLocation();

    useEffect(() => {
        const path = hashToPath(hash);

        if (withinFileEditor && !isNewFile) {
            const name = path.split('/').pop() || null;
            setFile(name);
        }
    }, [withinFileEditor, isNewFile, hash]);

    const breadcrumbs = (): { name: string; path?: string }[] =>
        directory
            .split('/')
            .filter((directory) => !!directory)
            .map((directory, index, dirs) => {
                if (!withinFileEditor && index === dirs.length - 1) {
                    return { name: directory };
                }

                return { name: directory, path: `/${dirs.slice(0, index + 1).join('/')}` };
            });

    return (
        <Crumbs>
            {renderLeft}
            <NavLink to={`/server/${id}/files`} className={'root'} title={'/home/container'}>
                <FontAwesomeIcon icon={faHome} />
                <span>container</span>
            </NavLink>
            {breadcrumbs().map((crumb, index) => (
                <React.Fragment key={index}>
                    <FontAwesomeIcon icon={faChevronRight} className={'sep'} />
                    {crumb.path ? (
                        <NavLink to={`/server/${id}/files#${encodePathSegments(crumb.path)}`}>{crumb.name}</NavLink>
                    ) : (
                        <span className={'current'}>{crumb.name}</span>
                    )}
                </React.Fragment>
            ))}
            {file && (
                <>
                    <FontAwesomeIcon icon={faChevronRight} className={'sep'} />
                    <span className={'current'}>{file}</span>
                </>
            )}
        </Crumbs>
    );
};
