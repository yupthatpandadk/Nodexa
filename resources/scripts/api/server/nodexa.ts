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

/* ------------------------------------------------------------------ console */

export const sendServerCommand = async (server: string, command: string): Promise<void> => {
    await http.post(`/api/client/servers/${server}/command`, { command });
};
