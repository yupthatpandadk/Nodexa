import React, { lazy } from 'react';
import ServerConsole from '@/components/server/console/ServerConsoleContainer';
import DatabasesContainer from '@/components/server/databases/DatabasesContainer';
import ScheduleContainer from '@/components/server/schedules/ScheduleContainer';
import UsersContainer from '@/components/server/users/UsersContainer';
import BackupContainer from '@/components/server/backups/BackupContainer';
import NetworkContainer from '@/components/server/network/NetworkContainer';
import StartupContainer from '@/components/server/startup/StartupContainer';
import FileManagerContainer from '@/components/server/files/FileManagerContainer';
import SettingsContainer from '@/components/server/settings/SettingsContainer';
import AccountOverviewContainer from '@/components/dashboard/AccountOverviewContainer';
import AccountApiContainer from '@/components/dashboard/AccountApiContainer';
import AccountSSHContainer from '@/components/dashboard/ssh/AccountSSHContainer';
import ActivityLogContainer from '@/components/dashboard/activity/ActivityLogContainer';
import ServerActivityLogContainer from '@/components/server/ServerActivityLogContainer';
import PluginManagerContainer from '@/components/server/plugins/PluginManagerContainer';
import ModManagerContainer from '@/components/server/mods/ModManagerContainer';
import ServerChatContainer from '@/components/server/minecraft/ServerChatContainer';
import PlayerListContainer from '@/components/server/minecraft/PlayerListContainer';
import SubdomainContainer from '@/components/server/nodexa/SubdomainContainer';
import VersionContainer from '@/components/server/nodexa/VersionContainer';
import RestartContainer from '@/components/server/nodexa/RestartContainer';
import FiveMResourceManagerContainer from '@/components/server/nodexa/FiveMResourceManagerContainer';
import ServerCfgContainer from '@/components/server/nodexa/ServerCfgContainer';
import PlayerToolsContainer from '@/components/server/nodexa/PlayerToolsContainer';
import GeyserContainer from '@/components/server/nodexa/GeyserContainer';
import ModpackContainer from '@/components/server/nodexa/ModpackContainer';
import ScriptStoreContainer from '@/components/server/nodexa/ScriptStoreContainer';
import AlertsContainer from '@/components/server/nodexa/AlertsContainer';
import FiveMDatabaseContainer from '@/components/server/nodexa/FiveMDatabaseContainer';
import PropertiesContainer from '@/components/server/nodexa/PropertiesContainer';
import RustWipeContainer from '@/components/server/nodexa/RustWipeContainer';
import ArtifactsContainer from '@/components/server/nodexa/ArtifactsContainer';
import MapVoiceContainer from '@/components/server/nodexa/MapVoiceContainer';
import LogShareContainer from '@/components/server/nodexa/LogShareContainer';
import AutoBackupContainer from '@/components/server/nodexa/AutoBackupContainer';
import WorldsContainer from '@/components/server/nodexa/WorldsContainer';
import RustPluginsContainer from '@/components/server/nodexa/RustPluginsContainer';

// Each of the router files is already code split out appropriately — so
// all of the items above will only be loaded in when that router is loaded.
//
// These specific lazy loaded routes are to avoid loading in heavy screens
// for the server dashboard when they're only needed for specific instances.
const FileEditContainer = lazy(() => import('@/components/server/files/FileEditContainer'));
const ScheduleEditContainer = lazy(() => import('@/components/server/schedules/ScheduleEditContainer'));

interface RouteDefinition {
    path: string;
    // If undefined is passed this route is still rendered into the router itself
    // but no navigation link is displayed in the sub-navigation menu.
    name: string | undefined;
    component: React.ComponentType;
    exact?: boolean;
}

interface ServerRouteDefinition extends RouteDefinition {
    permission: string | string[] | null;
}

interface Routes {
    // All of the routes available under "/account"
    account: RouteDefinition[];
    // All of the routes available under "/server/:id"
    server: ServerRouteDefinition[];
}

export default {
    account: [
        {
            path: '/',
            name: 'Account',
            component: AccountOverviewContainer,
            exact: true,
        },
        {
            path: '/api',
            name: 'API Credentials',
            component: AccountApiContainer,
        },
        {
            path: '/ssh',
            name: 'SSH Keys',
            component: AccountSSHContainer,
        },
        {
            path: '/activity',
            name: 'Activity',
            component: ActivityLogContainer,
        },
    ],
    server: [
        {
            path: '/',
            permission: null,
            name: 'Console',
            component: ServerConsole,
            exact: true,
        },
        {
            path: '/plugins',
            permission: 'file.*',
            name: 'Plugins',
            component: PluginManagerContainer,
        },
        {
            path: '/mods',
            permission: 'file.*',
            name: 'Mods',
            component: ModManagerContainer,
        },
        {
            path: '/chat',
            permission: 'control.console',
            name: 'Server Chat',
            component: ServerChatContainer,
        },
        {
            path: '/players',
            permission: 'control.console',
            name: 'Player List',
            component: PlayerListContainer,
        },
        {
            path: '/player-tools',
            permission: 'control.console',
            name: 'Spillerværktøjer',
            component: PlayerToolsContainer,
        },
        {
            path: '/worlds',
            permission: 'file.*',
            name: 'Verdener',
            component: WorldsContainer,
        },
        {
            path: '/geyser',
            permission: 'file.*',
            name: 'Geyser',
            component: GeyserContainer,
        },
        {
            path: '/modpacks',
            permission: 'file.*',
            name: 'Modpacks',
            component: ModpackContainer,
        },
        {
            path: '/scripts',
            permission: 'file.*',
            name: 'Scripts',
            component: ScriptStoreContainer,
        },
        {
            path: '/alerts',
            permission: 'settings.rename',
            name: 'Discord-advarsler',
            component: AlertsContainer,
        },
        {
            path: '/fivem-database',
            permission: ['database.read', 'file.read-content'],
            name: 'FiveM-database',
            component: FiveMDatabaseContainer,
        },
        {
            path: '/properties',
            permission: ['file.read-content'],
            name: 'server.properties',
            component: PropertiesContainer,
        },
        {
            path: '/wipes',
            permission: 'schedule.read',
            name: 'Wipes',
            component: RustWipeContainer,
        },
        {
            path: '/artifacts',
            permission: 'file.*',
            name: 'FXServer',
            component: ArtifactsContainer,
        },
        {
            path: '/map-voice',
            permission: 'file.*',
            name: 'Kort og voice',
            component: MapVoiceContainer,
        },
        {
            path: '/log-share',
            permission: 'file.read-content',
            name: 'Del log',
            component: LogShareContainer,
        },
        {
            path: '/auto-backups',
            permission: 'schedule.read',
            name: 'Automatisk backup',
            component: AutoBackupContainer,
        },
        {
            path: '/rust-plugins',
            permission: 'file.*',
            name: 'Plugins',
            component: RustPluginsContainer,
        },
        {
            path: '/resource-manager',
            permission: 'file.*',
            name: 'Resource Manager',
            component: FiveMResourceManagerContainer,
        },
        {
            path: '/server-cfg',
            permission: ['file.read-content', 'file.update'],
            name: 'server.cfg',
            component: ServerCfgContainer,
        },
        {
            path: '/versions',
            permission: 'file.*',
            name: 'Versioner',
            component: VersionContainer,
        },
        {
            path: '/subdomain',
            permission: 'allocation.*',
            name: 'Subdomæne',
            component: SubdomainContainer,
        },
        {
            path: '/restarts',
            permission: 'schedule.*',
            name: 'Genstarter',
            component: RestartContainer,
        },
        {
            path: '/files',
            permission: 'file.*',
            name: 'Files',
            component: FileManagerContainer,
        },
        {
            path: '/files/:action(edit|new)',
            permission: 'file.*',
            name: undefined,
            component: FileEditContainer,
        },
        {
            path: '/databases',
            permission: 'database.*',
            name: 'Databases',
            component: DatabasesContainer,
        },
        {
            path: '/schedules',
            permission: 'schedule.*',
            name: 'Schedules',
            component: ScheduleContainer,
        },
        {
            path: '/schedules/:id',
            permission: 'schedule.*',
            name: undefined,
            component: ScheduleEditContainer,
        },
        {
            path: '/users',
            permission: 'user.*',
            name: 'Users',
            component: UsersContainer,
        },
        {
            path: '/backups',
            permission: 'backup.*',
            name: 'Backups',
            component: BackupContainer,
        },
        {
            path: '/network',
            permission: 'allocation.*',
            name: 'Network',
            component: NetworkContainer,
        },
        {
            path: '/startup',
            permission: 'startup.*',
            name: 'Startup',
            component: StartupContainer,
        },
        {
            path: '/settings',
            permission: ['settings.*', 'file.sftp'],
            name: 'Settings',
            component: SettingsContainer,
        },
        {
            path: '/activity',
            permission: 'activity.*',
            name: 'Activity',
            component: ServerActivityLogContainer,
        },
    ],
} as Routes;
