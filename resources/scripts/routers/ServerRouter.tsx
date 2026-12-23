import TransferListener from '@/components/server/TransferListener';
import React, { useEffect, useState } from 'react';
import styled from 'styled-components/macro';
import { Route, Switch, useRouteMatch } from 'react-router-dom';
import TransitionRouter from '@/TransitionRouter';
import WebsocketHandler from '@/components/server/WebsocketHandler';
import { ServerContext } from '@/state/server';
import Can from '@/components/elements/Can';
import Spinner from '@/components/elements/Spinner';
import { NotFound, ServerError } from '@/components/elements/ScreenBlock';
import { httpErrorToHuman } from '@/api/http';
import { useStoreState } from 'easy-peasy';
import InstallListener from '@/components/server/InstallListener';
import ErrorBoundary from '@/components/elements/ErrorBoundary';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faArchive,
    faArrowLeft,
    faCodeBranch,
    faGlobe,
    faMap,
    faChevronDown,
    faChevronRight,
    faBoxOpen,
    faShoppingBag,
    faBell,
    faMicrochip,
    faBroom,
    faMapMarkedAlt,
    faShareAlt,
    faHistory,
    faMobileAlt,
    faPlug,
    faRedo,
    faSlidersH,
    faUserPlus,
    faBoxes,
    faClock,
    faCog,
    faComments,
    faCubes,
    faDatabase,
    faExternalLinkAlt,
    faFolder,
    faList,
    faNetworkWired,
    faPlay,
    faPuzzlePiece,
    faShieldAlt,
    faTerminal,
    faUserFriends,
    faUsers,
} from '@fortawesome/free-solid-svg-icons';
import { IconDefinition } from '@fortawesome/fontawesome-svg-core';
import PanelShell, { SideAnchor, SideHeading, SideNavLink } from '@/components/layout/PanelShell';
import ServerSideCard from '@/components/layout/ServerSideCard';
import BackupTracker from '@/components/server/backups/BackupTracker';
import { useLocation } from 'react-router';
import ConflictStateRenderer from '@/components/server/ConflictStateRenderer';
import PermissionRoute from '@/components/elements/PermissionRoute';
import routes from '@/routers/routes';
import FiveMResourcesContainer from '@/components/server/fivem/FiveMResourcesContainer';
import FiveMTxAdminContainer from '@/components/server/fivem/FiveMTxAdminContainer';

const sectionIcons: Record<string, IconDefinition> = {
    '/': faTerminal,
    '/plugins': faPuzzlePiece,
    '/mods': faCubes,
    '/chat': faComments,
    '/players': faUserFriends,
    '/files': faFolder,
    '/databases': faDatabase,
    '/schedules': faClock,
    '/users': faUsers,
    '/backups': faArchive,
    '/network': faNetworkWired,
    '/startup': faPlay,
    '/settings': faCog,
    '/activity': faList,
    '/resources': faBoxes,
    '/txadmin': faShieldAlt,
    '/player-tools': faUserPlus,
    '/worlds': faMap,
    '/geyser': faMobileAlt,
    '/rust-plugins': faPlug,
    '/resource-manager': faBoxes,
    '/server-cfg': faSlidersH,
    '/versions': faCodeBranch,
    '/subdomain': faGlobe,
    '/restarts': faRedo,
    '/modpacks': faBoxOpen,
    '/scripts': faShoppingBag,
    '/alerts': faBell,
    '/fivem-database': faDatabase,
    '/properties': faSlidersH,
    '/wipes': faBroom,
    '/artifacts': faMicrochip,
    '/map-voice': faMapMarkedAlt,
    '/log-share': faShareAlt,
    '/auto-backups': faHistory,
};

const sectionLabels: Record<string, string> = {
    '/': 'Konsol',
    '/plugins': 'Plugins',
    '/mods': 'Mods',
    '/chat': 'Serverchat',
    '/players': 'Spillere',
    '/files': 'Filer',
    '/databases': 'Databaser',
    '/schedules': 'Planlægning',
    '/users': 'Brugere',
    '/backups': 'Backups',
    '/network': 'Netværk',
    '/startup': 'Opstart',
    '/settings': 'Indstillinger',
    '/activity': 'Aktivitet',
    '/resources': 'Resources',
    '/txadmin': 'txAdmin',
    '/player-tools': 'Spillerværktøjer',
    '/worlds': 'Verdener',
    '/geyser': 'Geyser',
    '/rust-plugins': 'Plugins',
    '/resource-manager': 'Resource Manager',
    '/server-cfg': 'server.cfg',
    '/versions': 'Versioner',
    '/subdomain': 'Subdomæne',
    '/restarts': 'Genstarter',
    '/modpacks': 'Modpacks',
    '/scripts': 'Scripts',
    '/alerts': 'Advarsler',
    '/fivem-database': 'Database-opsætning',
    '/properties': 'Serverindstillinger',
    '/wipes': 'Wipes',
    '/artifacts': 'FXServer',
    '/map-voice': 'Kort og voice',
    '/log-share': 'Del log',
    '/auto-backups': 'Auto-backup',
};

// Addon Manager addons: route => addon key. The panel API says which are on.
const addonRoutes: Record<string, string> = {
    '/player-tools': 'minecraft-player-tools',
    '/worlds': 'minecraft-worlds',
    '/geyser': 'minecraft-geyser',
    '/rust-plugins': 'rust-plugin-manager',
    '/resource-manager': 'fivem-resource-manager',
    '/server-cfg': 'fivem-server-cfg',
    '/versions': 'version-switcher',
    '/subdomain': 'subdomains',
    '/restarts': 'scheduled-restarts',
    '/modpacks': 'minecraft-modpacks',
    '/scripts': 'fivem-script-store',
    '/alerts': 'discord-alerts',
    '/fivem-database': 'fivem-database',
    '/properties': 'minecraft-properties',
    '/wipes': 'rust-wipes',
    '/artifacts': 'fivem-artifacts',
    '/map-voice': 'minecraft-map-voice',
    '/log-share': 'log-share',
    '/auto-backups': 'daily-backups',
};

const TOOL_PATHS = [
    '/player-tools',
    '/worlds',
    '/geyser',
    '/modpacks',
    '/plugins',
    '/mods',
    '/rust-plugins',
    '/alerts',
    '/properties',
    '/map-voice',
    '/restarts',
    '/wipes',
    '/scripts',
    '/fivem-database',
    '/artifacts',
    '/resource-manager',
    '/server-cfg',
];

const SideGroupToggle = styled.button`
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: space-between;
    margin-top: 6px;
    padding: 10px 12px 6px;
    background: none;
    border: 0;
    color: #71717a;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.07em;
    text-transform: uppercase;
    cursor: pointer;
    &:hover {
        color: #d4d4d8;
    }
    svg {
        width: 10px !important;
    }
`;

export default () => {
    const match = useRouteMatch<{ id: string }>();
    const location = useLocation();

    const rootAdmin = useStoreState((state) => state.user.data!.rootAdmin);
    const [error, setError] = useState('');

    const id = ServerContext.useStoreState((state) => state.server.data?.id);
    const uuid = ServerContext.useStoreState((state) => state.server.data?.uuid);
    const inConflictState = ServerContext.useStoreState((state) => state.server.inConflictState);
    const serverId = ServerContext.useStoreState((state) => state.server.data?.internalId);
    const serverName = ServerContext.useStoreState((state) => state.server.data?.name);
    const pluginManagerEnabled = ServerContext.useStoreState(
        (state) => state.server.data?.pluginManagerEnabled ?? false
    );
    const isFiveMServer = ServerContext.useStoreState((state) => state.server.data?.isFiveMServer ?? false);
    const modManagerEnabled = ServerContext.useStoreState((state) => state.server.data?.modManagerEnabled ?? false);
    const serverChatEnabled = ServerContext.useStoreState((state) => state.server.data?.serverChatEnabled ?? false);
    const playerListEnabled = ServerContext.useStoreState((state) => state.server.data?.playerListEnabled ?? false);
    const addonFlags = ServerContext.useStoreState((state) => state.server.data?.addons ?? {});
    const getServer = ServerContext.useStoreActions((actions) => actions.server.getServer);
    const clearServerState = ServerContext.useStoreActions((actions) => actions.clearServerState);

    const serverRoutes = isFiveMServer
        ? [
              ...routes.server,
              {
                  path: '/resources',
                  permission: 'file.read',
                  name: 'Resources',
                  component: FiveMResourcesContainer,
                  exact: true,
              },
              {
                  path: '/txadmin',
                  permission: 'startup.read',
                  name: 'txAdmin',
                  component: FiveMTxAdminContainer,
                  exact: true,
              },
          ]
        : routes.server;

    const serverRouteName = (path: string, name: string | undefined) => {
        if (isFiveMServer) {
            switch (path) {
                case '/':
                    return 'FiveM-oversigt';
                case '/startup':
                    return 'FXServer-opstart';
                case '/network':
                    return 'Forbindelser';
            }
        }
        return sectionLabels[path] || name;
    };

    const to = (value: string, url = false) => {
        if (value === '/') {
            return url ? match.url : match.path;
        }
        return `${(url ? match.url : match.path).replace(/\/*$/, '')}/${value.replace(/^\/+/, '')}`;
    };

    const addonRouteEnabled = (path: string) => {
        switch (path) {
            case '/plugins':
                return pluginManagerEnabled;
            case '/mods':
                return modManagerEnabled;
            case '/chat':
                return serverChatEnabled;
            case '/players':
                return playerListEnabled;
            default:
                return addonRoutes[path] ? !!addonFlags[addonRoutes[path]] : true;
        }
    };

    useEffect(
        () => () => {
            clearServerState();
        },
        []
    );

    useEffect(() => {
        setError('');

        getServer(match.params.id).catch((error) => {
            console.error(error);
            setError(httpErrorToHuman(error));
        });

        return () => {
            clearServerState();
        };
    }, [match.params.id]);

    const visibleRoutes = serverRoutes.filter((route) => !!route.name && addonRouteEnabled(route.path));
    const currentRoute = visibleRoutes
        .slice()
        .reverse()
        .find((route) =>
            route.path === '/'
                ? location.pathname.replace(/\/+$/, '') === match.url.replace(/\/+$/, '')
                : location.pathname.startsWith(to(route.path, true))
        );

    const navLink = (route: typeof visibleRoutes[number]) => {
        const link = (
            <SideNavLink key={route.path} to={to(route.path, true)} exact={route.exact}>
                <FontAwesomeIcon icon={sectionIcons[route.path] || faTerminal} fixedWidth />
                {serverRouteName(route.path, route.name)}
            </SideNavLink>
        );

        return route.permission ? (
            <Can key={route.path} action={route.permission} matchAny>
                {link}
            </Can>
        ) : (
            link
        );
    };
    // Addon tools live in one folding group, so the menu stays short.
    const toolRoutes = visibleRoutes.filter((route) => TOOL_PATHS.includes(route.path));
    const mainRoutes = visibleRoutes.filter((route) => !TOOL_PATHS.includes(route.path));
    const inTools = !!currentRoute && TOOL_PATHS.includes(currentRoute.path);
    const [toolsPref, setToolsPref] = useState<boolean>(() => {
        try {
            return window.localStorage.getItem('nx-server-tools') === '1';
        } catch {
            return false;
        }
    });
    const toolsOpen = toolsPref || inTools;
    const setToolsOpen = (open: boolean) => {
        setToolsPref(open);
        try {
            window.localStorage.setItem('nx-server-tools', open ? '1' : '0');
        } catch {
            // ignore
        }
    };

    const sidebar = (
        <>
            {rootAdmin ? (
                <SideNavLink to={'/panel'} exact>
                    <FontAwesomeIcon icon={faArrowLeft} fixedWidth />
                    Alle servere
                </SideNavLink>
            ) : (
                <SideAnchor href={'/client/services'}>
                    <FontAwesomeIcon icon={faArrowLeft} fixedWidth />
                    Tilbage til kundeområdet
                </SideAnchor>
            )}
            {uuid && id && (
                <>
                    <ServerSideCard />
                    <SideHeading>Server</SideHeading>
                    {mainRoutes.map(navLink)}
                    {toolRoutes.length > 0 && (
                        <>
                            <SideGroupToggle
                                type={'button'}
                                aria-expanded={toolsOpen}
                                onClick={() => setToolsOpen(!toolsOpen)}
                            >
                                <span>Værktøjer</span>
                                <FontAwesomeIcon icon={toolsOpen ? faChevronDown : faChevronRight} fixedWidth />
                            </SideGroupToggle>
                            {toolsOpen && <div style={{ paddingLeft: 8 }}>{toolRoutes.map(navLink)}</div>}
                        </>
                    )}
                    <SideAnchor href={`/client/ai?server=${encodeURIComponent(uuid)}`}>
                        <FontAwesomeIcon icon={faComments} fixedWidth />
                        Nodexa AI
                    </SideAnchor>
                    {rootAdmin && (
                        <>
                            <SideHeading>Admin</SideHeading>
                            <SideAnchor href={`/admin/servers/view/${serverId}`} target={'_blank'} rel={'noreferrer'}>
                                <FontAwesomeIcon icon={faExternalLinkAlt} fixedWidth />
                                Åbn i admin
                            </SideAnchor>
                        </>
                    )}
                </>
            )}
        </>
    );

    const crumb = (
        <>
            Servere / {serverName ? <>{serverName} / </> : null}
            <b>{currentRoute ? serverRouteName(currentRoute.path, currentRoute.name) : 'Konsol'}</b>
        </>
    );

    return (
        <PanelShell key={'server-router'} sidebar={sidebar} crumb={crumb}>
            {!uuid || !id ? (
                error ? (
                    <ServerError message={error} />
                ) : (
                    <Spinner size={'large'} centered />
                )
            ) : (
                <>
                    <InstallListener />
                    <TransferListener />
                    <WebsocketHandler />
                    <BackupTracker />
                    {inConflictState && (!rootAdmin || (rootAdmin && !location.pathname.endsWith(`/server/${id}`))) ? (
                        <ConflictStateRenderer />
                    ) : (
                        <ErrorBoundary>
                            <TransitionRouter>
                                <Switch location={location}>
                                    {serverRoutes
                                        .filter((route) => addonRouteEnabled(route.path))
                                        .map(({ path, permission, component: Component }) => (
                                            <PermissionRoute key={path} permission={permission} path={to(path)} exact>
                                                <Spinner.Suspense>
                                                    <Component />
                                                </Spinner.Suspense>
                                            </PermissionRoute>
                                        ))}
                                    <Route path={'*'} component={NotFound} />
                                </Switch>
                            </TransitionRouter>
                        </ErrorBoundary>
                    )}
                </>
            )}
        </PanelShell>
    );
};
