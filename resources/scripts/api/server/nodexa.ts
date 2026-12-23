import http from '@/api/http';

const base = (server: string) => `/api/client/servers/${server}/nodexa`;

/* ------------------------------------------------------------------ subdomains */

export interface Subdomain {
    id: number;
    name: string;
    domain: string;
    address: string;
    port: number | null;
    srv: boolean;
    custom: boolean;
    verified: boolean;
    records: { type: string; name: string; value: string }[];
}

export interface SubdomainOverview {
    configured: boolean;
    domains: string[];
    max: number;
    subdomains: Subdomain[];
    minecraft: boolean;
    port: number | null;
    suggestion: string;
    custom_allowed: boolean;
}

export const getSubdomains = async (server: string): Promise<SubdomainOverview> =>
    (await http.get(`${base(server)}/subdomains`)).data;

export const createSubdomain = async (server: string, name: string, domain: string): Promise<SubdomainOverview> =>
    (await http.post(`${base(server)}/subdomains`, { name, domain })).data;

export const addCustomDomain = async (server: string, host: string): Promise<SubdomainOverview> =>
    (await http.post(`${base(server)}/subdomains/custom`, { host })).data;

export const verifyCustomDomain = async (
    server: string,
    id: number
): Promise<SubdomainOverview & { problem: string | null }> =>
    (await http.post(`${base(server)}/subdomains/${id}/verify`)).data;

export const deleteSubdomain = async (server: string, id: number): Promise<SubdomainOverview> =>
    (await http.delete(`${base(server)}/subdomains/${id}`)).data;

/* ------------------------------------------------------------------ versions */

export interface VersionOverview {
    game: 'minecraft' | 'rust' | 'other';
    types: Record<string, string>;
    jar?: string;
    current_type?: string | null;
    current_version?: string | null;
    framework_variable?: boolean;
}

export const getVersionOverview = async (server: string): Promise<VersionOverview> =>
    (await http.get(`${base(server)}/versions`)).data;

export const getVersions = async (server: string, type: string): Promise<string[]> =>
    (await http.get(`${base(server)}/versions`, { params: { type } })).data.versions;

export const installVersion = async (server: string, type: string, version?: string): Promise<string> =>
    (await http.post(`${base(server)}/versions`, { type, version })).data.message;

/* ------------------------------------------------------------------ restarts */

export interface RestartSettings {
    time: string;
    warnings: number[];
    command: string;
    message: string;
    active: boolean;
    next_run_at: string | null;
}

export const getRestart = async (
    server: string
): Promise<{ restart: RestartSettings | null; warnings: number[]; default_message: string }> =>
    (await http.get(`${base(server)}/restart`)).data;

export const saveRestart = async (
    server: string,
    data: { time: string; warnings: number[]; command: string; message: string; active: boolean }
): Promise<RestartSettings> => (await http.put(`${base(server)}/restart`, data)).data.restart;

export const deleteRestart = async (server: string): Promise<void> => {
    await http.delete(`${base(server)}/restart`);
};

/* ------------------------------------------------------------------ FiveM */

export interface FiveMResource {
    name: string;
    category: string | null;
    path: string;
    enabled: boolean;
    repo: string | null;
    version: string | null;
    latest: string | null;
    outdated: boolean;
}

export interface FiveMResourceList {
    cfg: string;
    resources: FiveMResource[];
}

export interface FiveMRelease {
    repo: string;
    tag: string;
    name: string | null;
    description: string | null;
}

export const getFiveMResources = async (server: string): Promise<FiveMResourceList> =>
    (await http.get(`${base(server)}/fivem/resources`)).data;

export const getFiveMRelease = async (server: string, repo: string): Promise<FiveMRelease> =>
    (await http.get(`${base(server)}/fivem/release`, { params: { repo } })).data;

export const installFiveMResource = async (
    server: string,
    repo: string,
    name?: string
): Promise<FiveMResourceList & { name: string; version: string }> =>
    (
        await http.post(
            `${base(server)}/fivem/resources`,
            { repo, name: name || undefined, ensure: true },
            { timeout: 300000 }
        )
    ).data;

export const toggleFiveMResource = async (server: string, name: string, enabled: boolean): Promise<FiveMResourceList> =>
    (await http.post(`${base(server)}/fivem/resources/toggle`, { name, enabled })).data;

export const removeFiveMResource = async (server: string, name: string): Promise<FiveMResourceList> =>
    (await http.post(`${base(server)}/fivem/resources/remove`, { name })).data;

export interface FiveMConfig {
    path: string;
    values: Record<string, string | null>;
    startup: Record<string, string>;
    labels: Record<string, string>;
    problems: { level: 'bad' | 'warn' | 'info'; text: string }[];
}

export const getFiveMConfig = async (server: string): Promise<FiveMConfig> =>
    (await http.get(`${base(server)}/fivem/config`)).data;

export const saveFiveMConfig = async (server: string, values: Record<string, string>): Promise<FiveMConfig> =>
    (await http.put(`${base(server)}/fivem/config`, { values })).data;

/* ------------------------------------------------------------------ Rust */

export interface UmodPlugin {
    name: string;
    title: string;
    description: string;
    author: string;
    downloads: number;
    version: string;
    url: string;
}

export interface InstalledRustPlugins {
    dir: string;
    plugins: { name: string; file: string; size: number; modified: string | null }[];
}

export const searchUmod = async (
    server: string,
    query: string,
    page = 1
): Promise<{ page: number; last_page: number; plugins: UmodPlugin[] }> =>
    (await http.get(`${base(server)}/rust/plugins`, { params: { query, page } })).data;

export const getRustPlugins = async (server: string): Promise<InstalledRustPlugins> =>
    (await http.get(`${base(server)}/rust/plugins`)).data;

export const installRustPlugin = async (
    server: string,
    name: string
): Promise<InstalledRustPlugins & { message: string }> =>
    (await http.post(`${base(server)}/rust/plugins`, { name }, { timeout: 120000 })).data;

export const removeRustPlugin = async (server: string, name: string): Promise<InstalledRustPlugins> =>
    (await http.post(`${base(server)}/rust/plugins/remove`, { name })).data;

/* ------------------------------------------------------------------ Geyser */

export interface GeyserStatus {
    platforms: Record<string, string>;
    status: Record<string, { geyser: boolean; floodgate: boolean }>;
    installed: string | null;
    port: number | null;
}

export const getGeyser = async (server: string): Promise<GeyserStatus> =>
    (await http.get(`${base(server)}/geyser`)).data;

export const installGeyser = async (
    server: string,
    platform: string,
    floodgate: boolean
): Promise<GeyserStatus & { message: string }> =>
    (await http.post(`${base(server)}/geyser`, { platform, floodgate }, { timeout: 180000 })).data;

export const configureGeyser = async (server: string, platform: string): Promise<string> =>
    (await http.post(`${base(server)}/geyser/configure`, { platform })).data.message;

/* ------------------------------------------------------------------ modpacks */

export interface ModpackHit {
    id: string;
    slug: string;
    title: string;
    description: string;
    icon: string | null;
    downloads: number;
    versions: string[];
    loaders: string[];
}

export interface ModpackVersion {
    id: string;
    name: string;
    type: string;
    game_versions: string[];
    loaders: string[];
    date: string | null;
}

export interface ModpackInstall {
    id: number;
    title: string;
    version_name: string;
    status: 'queued' | 'running' | 'done' | 'failed';
    done: number;
    total: number;
    message: string | null;
}

export const searchModpacks = async (
    server: string,
    q: string,
    page = 0
): Promise<{ total: number; hits: ModpackHit[] }> =>
    (await http.get(`${base(server)}/modpacks/search`, { params: { q, page } })).data;

export const getModpackVersions = async (server: string, project: string): Promise<ModpackVersion[]> =>
    (await http.get(`${base(server)}/modpacks/${project}/versions`)).data.versions;

export const getModpackInstall = async (server: string): Promise<ModpackInstall | null> =>
    (await http.get(`${base(server)}/modpacks`)).data.install;

export const installModpack = async (server: string, version: string, clean: boolean): Promise<ModpackInstall> =>
    (await http.post(`${base(server)}/modpacks`, { version, clean })).data.install;

/* ------------------------------------------------------------------ script store */

export interface StoreScript {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    version: string;
    size: number;
    free: boolean;
    buy_url: string | null;
    owned: boolean;
    installed: string | null;
    update: boolean;
}

export const getScripts = async (server: string): Promise<StoreScript[]> =>
    (await http.get(`${base(server)}/scripts`)).data.scripts;

export const installScript = async (
    server: string,
    script: number
): Promise<{ message: string; scripts: StoreScript[] }> =>
    (await http.post(`${base(server)}/scripts/install`, { script }, { timeout: 180000 })).data;

export const removeScript = async (server: string, script: number): Promise<StoreScript[]> =>
    (await http.post(`${base(server)}/scripts/remove`, { script })).data.scripts;

/* ------------------------------------------------------------------ discord alerts */

export interface AlertSettings {
    alerts: { events: string[]; configured: boolean; last_state: string | null } | null;
    events: Record<string, string>;
}

export const getAlerts = async (server: string): Promise<AlertSettings> =>
    (await http.get(`${base(server)}/alerts`)).data;

export const saveAlerts = async (server: string, webhook: string, events: string[]): Promise<AlertSettings> =>
    (await http.put(`${base(server)}/alerts`, { webhook, events })).data;

export const testAlerts = async (server: string): Promise<string> =>
    (await http.post(`${base(server)}/alerts/test`)).data.message;

export const deleteAlerts = async (server: string): Promise<AlertSettings> =>
    (await http.delete(`${base(server)}/alerts`)).data;

/* ------------------------------------------------------------------ fivem database + artifacts */

export interface FiveMDatabaseStatus {
    cfg: string | null;
    configured: boolean;
    database: { name: string; host: string } | null;
    oxmysql: boolean;
    mysql_async: boolean;
    can_create: boolean;
    limit: number;
    used: number;
}

export const getFiveMDatabase = async (server: string): Promise<FiveMDatabaseStatus> =>
    (await http.get(`${base(server)}/fivem/database`)).data;

export const setupFiveMDatabase = async (
    server: string,
    oxmysql: boolean
): Promise<FiveMDatabaseStatus & { message: string }> =>
    (await http.post(`${base(server)}/fivem/database`, { oxmysql }, { timeout: 180000 })).data;

export interface ArtifactOverview {
    current: string | null;
    builds: Record<string, { build: string; url: string; label: string }>;
    outdated: boolean;
}

export const getArtifacts = async (server: string): Promise<ArtifactOverview> =>
    (await http.get(`${base(server)}/fivem/artifacts`)).data;

export const installArtifact = async (
    server: string,
    channel: string
): Promise<ArtifactOverview & { message: string }> =>
    (await http.post(`${base(server)}/fivem/artifacts`, { channel }, { timeout: 300000 })).data;

/* ------------------------------------------------------------------ server.properties */

export interface PropertyField {
    key: string;
    label: string;
    type: 'motd' | 'number' | 'select' | 'bool' | 'text';
    options: Record<string, string> | null;
    value: string | null;
}

export interface PropertiesData {
    fields: PropertyField[];
    other: { key: string; value: string; locked: boolean }[];
    icon: string | null;
}

export const getProperties = async (server: string): Promise<PropertiesData> =>
    (await http.get(`${base(server)}/properties`)).data;

export const saveProperties = async (server: string, values: Record<string, string>): Promise<PropertiesData> =>
    (await http.put(`${base(server)}/properties`, { values })).data;

export const saveServerIcon = async (server: string, icon: string | null): Promise<PropertiesData> =>
    (await http.put(`${base(server)}/properties/icon`, { icon })).data;

/* ------------------------------------------------------------------ rust wipes */

export interface WipeSettings {
    wipe: {
        mode: string;
        weekday: number;
        time: string;
        blueprints: boolean;
        new_seed: boolean;
        enabled: boolean;
        state: string;
        next_at: string | null;
        last_at: string | null;
        last_result: string | null;
    } | null;
    modes: Record<string, string>;
    days: Record<string, string>;
}

export const getWipes = async (server: string): Promise<WipeSettings> => (await http.get(`${base(server)}/wipes`)).data;

export const saveWipes = async (
    server: string,
    data: { mode: string; weekday: number; time: string; blueprints: boolean; new_seed: boolean; enabled: boolean }
): Promise<WipeSettings> => (await http.put(`${base(server)}/wipes`, data)).data;

export const wipeNow = async (
    server: string,
    blueprints: boolean,
    newSeed: boolean
): Promise<WipeSettings & { message: string }> =>
    (await http.post(`${base(server)}/wipes/now`, { blueprints, new_seed: newSeed })).data;

export const deleteWipes = async (server: string): Promise<WipeSettings> =>
    (await http.delete(`${base(server)}/wipes`)).data;

/* ------------------------------------------------------------------ map + voice */

export interface MapVoiceStatus {
    platform: string | null;
    error: string | null;
    version: string | null;
    installed: { bluemap: boolean; voicechat: boolean };
    map_port: number | null;
    map_url: string | null;
    voice_port: number | null;
    configured: boolean;
    free_ports: number;
}

export const getMapVoice = async (server: string): Promise<MapVoiceStatus> =>
    (await http.get(`${base(server)}/map-voice`)).data;

export const installMapVoice = async (
    server: string,
    addons: string[]
): Promise<MapVoiceStatus & { message: string }> =>
    (await http.post(`${base(server)}/map-voice`, { addons }, { timeout: 180000 })).data;

export const configureMapVoice = async (
    server: string,
    acceptDownload: boolean
): Promise<MapVoiceStatus & { message: string }> =>
    (await http.post(`${base(server)}/map-voice/configure`, { accept_download: acceptDownload })).data;

/* ------------------------------------------------------------------ log share */

export const getLogFiles = async (server: string): Promise<{ path: string; label: string; size: number }[]> =>
    (await http.get(`${base(server)}/log-share`)).data.files;

export const shareLog = async (
    server: string,
    path: string | null,
    consoleText?: string
): Promise<{ url: string; lines: number }> =>
    (await http.post(`${base(server)}/log-share`, { path, console: consoleText }, { timeout: 60000 })).data;

/* ------------------------------------------------------------------ daily backups */

export interface AutoBackupSettings {
    backup: {
        time: string;
        day: string;
        ignored: string;
        active: boolean;
        only_when_online: boolean;
        next_run_at: string | null;
        last_run_at: string | null;
    } | null;
    days: Record<string, string>;
    limit: number;
}

export const getAutoBackups = async (server: string): Promise<AutoBackupSettings> =>
    (await http.get(`${base(server)}/auto-backups`)).data;

export const saveAutoBackups = async (
    server: string,
    data: { time: string; day: string; ignored: string; active: boolean; only_when_online: boolean }
): Promise<AutoBackupSettings> => (await http.put(`${base(server)}/auto-backups`, data)).data;

export const deleteAutoBackups = async (server: string): Promise<AutoBackupSettings> =>
    (await http.delete(`${base(server)}/auto-backups`)).data;

/* ------------------------------------------------------------------ console */

export const sendServerCommand = async (server: string, command: string): Promise<void> => {
    await http.post(`/api/client/servers/${server}/command`, { command });
};
