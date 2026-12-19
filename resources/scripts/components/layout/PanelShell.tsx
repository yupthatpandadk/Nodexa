import React, { useEffect, useState } from 'react';
import { NavLink, useLocation } from 'react-router-dom';
import styled from 'styled-components/macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { IconDefinition } from '@fortawesome/fontawesome-svg-core';
import {
    faBars,
    faCogs,
    faExternalLinkAlt,
    faSearch,
    faSignOutAlt,
    faTimes,
    faUserCog,
} from '@fortawesome/free-solid-svg-icons';
import { useStoreState } from 'easy-peasy';
import { ApplicationStore } from '@/state';
import http from '@/api/http';
import Avatar from '@/components/Avatar';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import SearchModal from '@/components/dashboard/search/SearchModal';
import useEventListener from '@/plugins/useEventListener';

/*
 * Nodexa V3 application shell.
 *
 * Replaces the Pterodactyl top bar + horizontal sub navigation with a fixed
 * left sidebar and a slim top bar. Colours come from the site theme
 * variables (--nodexa-panel-*) with the Ember palette as fallback.
 */

const c = {
    bg: 'var(--nodexa-panel-bg, #09090b)',
    side: 'var(--nodexa-panel-surface, #0c0c0f)',
    card: 'var(--nodexa-panel-card, #111114)',
    border: 'var(--nodexa-panel-border, #23232a)',
    accent: 'var(--nodexa-panel-accent, #f97316)',
};

const topBarHeight = '60px';

const Shell = styled.div`
    min-height: 100vh;
    display: flex;
    background: ${c.bg};
    color: #fafafa;
`;

const Side = styled.aside<{ $open: boolean }>`
    position: sticky;
    top: 0;
    flex: 0 0 256px;
    width: 256px;
    height: 100vh;
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    grid-template-rows: auto minmax(0, 1fr) auto;
    background: ${c.side};
    border-right: 1px solid ${c.border};
    z-index: 60;

    @media (max-width: 1023px) {
        position: fixed;
        top: ${topBarHeight};
        bottom: 0;
        left: 0;
        height: auto;
        max-width: calc(100% - 48px);
        overflow: hidden;
        visibility: ${({ $open }) => ($open ? 'visible' : 'hidden')};
        transform: translateX(${({ $open }) => ($open ? '0' : '-100%')});
        transition: transform 0.2s ease;
        box-shadow: ${({ $open }) => ($open ? '0 0 60px rgba(0,0,0,.6)' : 'none')};
    }
`;

const Backdrop = styled.div`
    position: fixed;
    inset: ${topBarHeight} 0 0;
    background: rgba(0, 0, 0, 0.55);
    z-index: 55;
    @media (min-width: 1024px) {
        display: none;
    }
`;

const Brand = styled.a`
    display: flex;
    align-items: center;
    gap: 10px;
    height: 60px;
    padding: 0 20px;
    border-bottom: 1px solid ${c.border};
    color: #fafafa;
    text-decoration: none;
    font-weight: 700;
    font-size: 19px;
    letter-spacing: -0.02em;
    flex: none;
    & em {
        color: ${c.accent};
        font-style: normal;
    }
    & img {
        width: 28px;
        height: 28px;
        object-fit: contain;
    }
`;

const Scroll = styled.div`
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior-y: contain;
    padding: 14px 12px;
    scrollbar-width: thin;
    scrollbar-color: #27272f transparent;
`;

export const SideHeading = styled.div`
    padding: 18px 12px 6px;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.07em;
    text-transform: uppercase;
    color: #71717a;
`;

const linkCss = `
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 40px;
    padding: 8px 12px;
    border-radius: 10px;
    color: #d4d4d8;
    font-size: 14px;
    text-decoration: none;
    transition: background 0.12s ease, color 0.12s ease;
    & svg { width: 16px !important; color: #71717a; flex: none; }
    &:hover { background: rgba(255,255,255,.04); color: #fafafa; }
    &.active { background: rgba(255,255,255,.06); color: #fafafa; font-weight: 600; }
    &.active svg { color: ${c.accent}; }
`;

export const SideNavLink = styled(NavLink)`
    ${linkCss}
`;
export const SideAnchor = styled.a`
    ${linkCss}
`;

const Foot = styled.div`
    flex: none;
    padding: 12px;
    border-top: 1px solid ${c.border};
`;

const UserCard = styled.div`
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px;
    border-radius: 12px;
    background: ${c.card};
    border: 1px solid ${c.border};
    & .who {
        flex: 1;
        min-width: 0;
    }
    & strong,
    & small {
        display: block;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    & strong {
        font-size: 13px;
    }
    & small {
        font-size: 11px;
        color: #a1a1aa;
    }
`;

const iconCss = `
    width: 34px;
    height: 34px;
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 0;
    border-radius: 9px;
    background: transparent;
    color: #a1a1aa;
    cursor: pointer;
    text-decoration: none;
    &:hover {
        background: rgba(255, 255, 255, 0.06);
        color: #fafafa;
    }
`;

const IconButton = styled.button`
    ${iconCss}
`;
const IconNavLink = styled(NavLink)`
    ${iconCss}
`;
const IconAnchor = styled.a`
    ${iconCss}
`;

const Main = styled.div`
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
`;

const Top = styled.header`
    position: sticky;
    top: 0;
    z-index: 40;
    height: ${topBarHeight};
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 24px;
    background: color-mix(in srgb, ${c.bg} 86%, transparent);
    backdrop-filter: blur(14px);
    border-bottom: 1px solid ${c.border};
    @media (max-width: 640px) {
        padding: 0 14px;
    }
`;

const Crumb = styled.div`
    flex: 1;
    min-width: 0;
    font-size: 14px;
    color: #a1a1aa;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    & b {
        color: #fafafa;
        font-weight: 600;
    }
`;

const SearchButton = styled.button`
    display: inline-flex;
    align-items: center;
    gap: 10px;
    height: 40px;
    min-width: 240px;
    padding: 0 12px;
    border-radius: 10px;
    border: 1px solid #27272f;
    background: ${c.card};
    color: #a1a1aa;
    font-size: 13px;
    cursor: pointer;
    & span {
        flex: 1;
        text-align: left;
    }
    & kbd {
        font-family: inherit;
        font-size: 11px;
        padding: 2px 6px;
        border-radius: 5px;
        border: 1px solid #3f3f46;
        color: #d4d4d8;
    }
    @media (max-width: 640px) {
        min-width: 0;
        width: 40px;
        justify-content: center;
        & span,
        & kbd {
            display: none;
        }
    }
`;

const PrimaryLink = styled.a`
    display: inline-flex;
    align-items: center;
    height: 40px;
    padding: 0 16px;
    border-radius: 10px;
    background: ${c.accent};
    color: #1c0a00;
    font-weight: 700;
    font-size: 13px;
    text-decoration: none;
    white-space: nowrap;
    &:hover {
        filter: brightness(1.08);
    }
    @media (max-width: 640px) {
        display: none;
    }
`;

const MenuButton = styled(IconButton)`
    @media (min-width: 1024px) {
        display: none;
    }
`;

export interface ShellLink {
    to: string;
    label: string;
    icon: IconDefinition;
    exact?: boolean;
    external?: boolean;
}

export const ShellNav = ({ links }: { links: ShellLink[] }) => (
    <>
        {links.map((link) =>
            link.external ? (
                <SideAnchor key={link.to} href={link.to}>
                    <FontAwesomeIcon icon={link.icon} fixedWidth />
                    {link.label}
                </SideAnchor>
            ) : (
                <SideNavLink key={link.to} to={link.to} exact={link.exact}>
                    <FontAwesomeIcon icon={link.icon} fixedWidth />
                    {link.label}
                </SideNavLink>
            )
        )}
    </>
);

interface Props {
    sidebar: React.ReactNode;
    crumb?: React.ReactNode;
}

const PanelShell: React.FC<React.PropsWithChildren<Props>> = ({ sidebar, crumb, children }) => {
    const user = useStoreState((state: ApplicationStore) => state.user.data!);
    const logoUrl = document.querySelector<HTMLMetaElement>('meta[name="nodexa-logo"]')?.content;
    const location = useLocation();
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState(false);
    const [loggingOut, setLoggingOut] = useState(false);

    useEffect(() => setOpen(false), [location.pathname]);

    useEventListener('keydown', (e: KeyboardEvent) => {
        const tag = ((e.target as HTMLElement).tagName || 'input').toLowerCase();
        if (
            ['input', 'textarea'].indexOf(tag) < 0 &&
            !search &&
            (e.metaKey || e.ctrlKey) &&
            e.key.toLowerCase() === 'k'
        ) {
            e.preventDefault();
            setSearch(true);
        }
    });

    const logout = () => {
        setLoggingOut(true);
        http.post('/auth/logout').finally(() => {
            // @ts-expect-error this is valid
            window.location = '/';
        });
    };

    return (
        <Shell>
            <SpinnerOverlay visible={loggingOut} />
            {search && <SearchModal appear visible={search} onDismissed={() => setSearch(false)} />}
            {open && <Backdrop onClick={() => setOpen(false)} />}
            <Side
                id={'panel-navigation'}
                $open={open}
                aria-label={'Navigation'}
                onClick={(event) => {
                    if ((event.target as Element).closest('a[href]')) setOpen(false);
                }}
            >
                {/* Full page navigation: '/' belongs to the Laravel storefront. */}
                <Brand href={'/'} aria-label={'Nodexa – gå til forsiden'}>
                    {logoUrl ? (
                        <img src={logoUrl} alt={''} />
                    ) : (
                        <svg width={22} height={22} viewBox={'0 0 24 24'} fill={'none'} aria-hidden>
                            <path
                                d={'M5 19V5l14 14V5'}
                                stroke={'currentColor'}
                                strokeWidth={2.6}
                                strokeLinecap={'round'}
                                strokeLinejoin={'round'}
                                style={{ color: 'var(--nodexa-panel-accent, #f97316)' }}
                            />
                        </svg>
                    )}
                    <span>
                        Node<em>xa</em>
                    </span>
                </Brand>
                <Scroll>{sidebar}</Scroll>
                <Foot>
                    <UserCard>
                        <span style={{ width: 34, height: 34, flex: 'none', display: 'flex' }}>
                            <Avatar.User size={34} />
                        </span>
                        <span className={'who'}>
                            <strong>{user.username}</strong>
                            <small>{user.email}</small>
                        </span>
                        <IconNavLink to={'/account'} aria-label={'Kontoindstillinger'} title={'Konto'}>
                            <FontAwesomeIcon icon={faUserCog} />
                        </IconNavLink>
                        <IconButton onClick={logout} aria-label={'Log ud'} title={'Log ud'}>
                            <FontAwesomeIcon icon={faSignOutAlt} />
                        </IconButton>
                    </UserCard>
                </Foot>
            </Side>
            <Main>
                <Top>
                    <MenuButton
                        onClick={() => setOpen((v) => !v)}
                        aria-label={open ? 'Luk menu' : 'Åbn menu'}
                        aria-controls={'panel-navigation'}
                        aria-expanded={open}
                    >
                        <FontAwesomeIcon icon={open ? faTimes : faBars} />
                    </MenuButton>
                    <Crumb>{crumb}</Crumb>
                    <SearchButton onClick={() => setSearch(true)} aria-label={'Søg efter servere'}>
                        <FontAwesomeIcon icon={faSearch} />
                        <span>Søg efter servere…</span>
                        <kbd>⌘K</kbd>
                    </SearchButton>
                    {user.rootAdmin && (
                        <IconAnchor href={'/admin'} aria-label={'Admin'} title={'Admin'}>
                            <FontAwesomeIcon icon={faCogs} />
                        </IconAnchor>
                    )}
                    <PrimaryLink href={'/client'}>
                        Kundeområde <FontAwesomeIcon icon={faExternalLinkAlt} style={{ marginLeft: 8, fontSize: 11 }} />
                    </PrimaryLink>
                </Top>
                <div style={{ flex: 1, minWidth: 0 }}>{children}</div>
            </Main>
        </Shell>
    );
};

export default PanelShell;
