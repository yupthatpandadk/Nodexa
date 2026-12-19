import React, { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import styled from 'styled-components/macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArrowRight, faSearch, faServer } from '@fortawesome/free-solid-svg-icons';
import Modal, { RequiredModalProps } from '@/components/elements/Modal';
import Spinner from '@/components/elements/Spinner';
import getServers from '@/api/getServers';
import { Server } from '@/api/server/getServer';
import { httpErrorToHuman } from '@/api/http';
import { useStoreState } from '@/state/hooks';
import { ip } from '@/lib/formatters';
import { IconBadge, Notice, c, inputStyles, mix } from '@/components/server/v3ui';

const SearchBox = styled.label`
    position: relative;
    display: block;

    & > svg {
        position: absolute;
        left: 14px;
        top: 50%;
        transform: translateY(-50%);
        color: ${c.dim};
        pointer-events: none;
    }

    & input {
        ${inputStyles};
        height: 48px;
        padding-left: 42px;
        padding-right: 44px;
        font-size: 15px;
    }

    & .spin {
        position: absolute;
        right: 14px;
        top: 50%;
        transform: translateY(-50%);
    }
`;

const Results = styled.div`
    display: grid;
    gap: 6px;
    margin-top: 14px;
`;

const Result = styled(Link)<{ $active: boolean }>`
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    border-radius: 12px;
    border: 1px solid ${({ $active }) => ($active ? mix(c.accent, 55, c.border) : c.border)};
    background: ${({ $active }) => ($active ? mix(c.accent, 8) : c.bg)};
    color: ${c.text};
    text-decoration: none;
    transition: border-color 0.12s ease, background 0.12s ease;

    & .grow {
        flex: 1;
        min-width: 0;
    }

    & strong {
        display: block;
        font-size: 14px;
        font-weight: 600;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    & small {
        display: block;
        margin-top: 2px;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-size: 12px;
        color: ${c.dim};
    }

    & .node {
        flex: none;
        padding: 3px 8px;
        border-radius: 7px;
        font-size: 11px;
        font-weight: 600;
        color: ${c.muted};
        background: ${mix('#ffffff', 6)};
    }

    & .go {
        color: ${({ $active }) => ($active ? c.accent : c.dim)};
    }
`;

const Hint = styled.p`
    margin: 14px 2px 0;
    font-size: 12px;
    color: ${c.dim};

    & kbd {
        padding: 1px 6px;
        border-radius: 5px;
        border: 1px solid ${c.border};
        background: ${c.bg};
        font-family: inherit;
        font-size: 11px;
        color: ${c.muted};
    }
`;

const defaultAddress = (server: Server) =>
    server.allocations
        .filter((alloc) => alloc.isDefault)
        .map((alloc) => `${alloc.alias || ip(alloc.ip)}:${alloc.port}`)[0];

export default ({ ...props }: RequiredModalProps) => {
    const ref = useRef<HTMLInputElement>(null);
    const resultsRef = useRef<HTMLDivElement>(null);
    const isAdmin = useStoreState((state) => state.user.data!.rootAdmin);
    const [term, setTerm] = useState('');
    const [servers, setServers] = useState<Server[]>([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [active, setActive] = useState(0);

    useEffect(() => {
        if (props.visible) ref.current?.focus();
    }, [props.visible]);

    useEffect(() => {
        const query = term.trim();
        if (query.length < 2) {
            setServers([]);
            setLoading(false);
            setError(null);
            return;
        }

        let cancelled = false;
        setLoading(true);
        const timer = setTimeout(() => {
            getServers({ query, type: isAdmin ? 'admin-all' : undefined })
                .then((result) => {
                    if (cancelled) return;
                    setServers(result.items.slice(0, 6));
                    setActive(0);
                    setError(null);
                })
                .catch((e) => !cancelled && setError(httpErrorToHuman(e)))
                .then(() => !cancelled && setLoading(false));
        }, 300);

        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
    }, [term]);

    const onKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
        if (!servers.length) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            setActive((i) => (i + (e.key === 'ArrowDown' ? 1 : servers.length - 1)) % servers.length);
        } else if (e.key === 'Enter') {
            e.preventDefault();
            resultsRef.current?.querySelectorAll<HTMLAnchorElement>('a')[active]?.click();
        }
    };

    const query = term.trim();

    return (
        <Modal {...props}>
            <SearchBox>
                <FontAwesomeIcon icon={faSearch} />
                <input
                    ref={ref}
                    value={term}
                    onChange={(e) => setTerm(e.currentTarget.value)}
                    onKeyDown={onKeyDown}
                    placeholder={'Søg efter navn, IP-adresse eller ID…'}
                    aria-label={'Søg efter servere'}
                    autoComplete={'off'}
                    spellCheck={false}
                />
                {loading && (
                    <span className={'spin'}>
                        <Spinner size={'small'} />
                    </span>
                )}
            </SearchBox>
            {error && (
                <Notice $tone={'bad'} style={{ marginTop: 12 }}>
                    {error}
                </Notice>
            )}
            {servers.length > 0 ? (
                <Results ref={resultsRef} role={'listbox'}>
                    {servers.map((server, index) => (
                        <Result
                            key={server.uuid}
                            to={`/server/${server.id}`}
                            $active={index === active}
                            onMouseEnter={() => setActive(index)}
                            onClick={() => props.onDismissed()}
                            role={'option'}
                            aria-selected={index === active}
                        >
                            <IconBadge $size={36}>
                                <FontAwesomeIcon icon={faServer} />
                            </IconBadge>
                            <span className={'grow'}>
                                <strong>{server.name}</strong>
                                <small>{defaultAddress(server) || server.uuid.slice(0, 8)}</small>
                            </span>
                            <span className={'node'}>{server.node}</span>
                            <FontAwesomeIcon className={'go'} icon={faArrowRight} />
                        </Result>
                    ))}
                </Results>
            ) : (
                query.length >= 2 && !loading && !error && <Hint>Ingen servere matcher &quot;{query}&quot;.</Hint>
            )}
            <Hint>
                {query.length < 2 ? 'Skriv mindst 2 tegn. ' : ''}
                <kbd>↑</kbd> <kbd>↓</kbd> for at vælge, <kbd>Enter</kbd> for at åbne, <kbd>Esc</kbd> for at lukke.
            </Hint>
        </Modal>
    );
};
