import React, { useCallback, useEffect, useMemo, useState } from 'react';
import styled from 'styled-components/macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faSearch, faSyncAlt, faUserPlus } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Can from '@/components/elements/Can';
import { Btn, c, Card, CardBody, Muted, Notice, Page, PageHeader, TextInput } from '@/components/server/v3ui';
import getFileContents from '@/api/server/files/getFileContents';
import { sendServerCommand } from '@/api/server/nodexa';
import { ServerContext } from '@/state/server';
import { SocketEvent } from '@/components/server/events';
import { parsePlayerList } from '@/components/server/minecraft/PlayerListContainer';
import { usePermissions } from '@/plugins/usePermissions';
import { FlashNotice, Tag, useFlash, useServerRunning, useServerUuid } from './shared';

type Filter = 'all' | 'online' | 'whitelist' | 'ops' | 'bans';
type Action = 'wl' | 'op' | 'ban' | 'kick';

interface Player {
    name: string;
    online: boolean;
    whitelisted: boolean;
    op: boolean;
    banned: boolean;
    banReason?: string;
}

const NAME = /^[A-Za-z0-9_]{3,16}$/;

const FILTERS: [Filter, string][] = [
    ['all', 'Alle'],
    ['online', 'Online'],
    ['whitelist', 'Whitelist'],
    ['ops', 'Operatører'],
    ['bans', 'Bans'],
];

const readNames = async (uuid: string, file: string): Promise<{ name: string; reason?: string }[]> => {
    try {
        const json = JSON.parse(await getFileContents(uuid, '/' + file));
        return Array.isArray(json)
            ? json
                  .filter((e) => e && typeof e.name === 'string')
                  .map((e) => ({ name: e.name, reason: typeof e.reason === 'string' ? e.reason : undefined }))
            : [];
    } catch {
        return [];
    }
};

const oneLine = (text: string) =>
    text
        .replace(/[\r\n]+/g, ' ')
        .trim()
        .slice(0, 100);

const Segments = styled.div`
    display: flex;
    gap: 6px;
    overflow-x: auto;
    padding-bottom: 2px;

    & button {
        flex: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        height: 38px;
        padding: 0 14px;
        border-radius: 999px;
        border: 1px solid ${c.border};
        background: transparent;
        color: ${c.muted};
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
    }

    & button[aria-pressed='true'] {
        color: ${c.text};
        border-color: ${c.accent};
        background: color-mix(in srgb, ${c.accent} 14%, transparent);
    }

    & b {
        font-weight: 700;
        opacity: 0.75;
    }
`;

const PlayerRow = styled.div`
    display: grid;
    grid-template-columns: 40px minmax(0, 1fr);
    gap: 10px 12px;
    align-items: center;
    padding: 12px 0;
    border-top: 1px solid ${c.border};

    &:first-child {
        border-top: 0;
    }

    & img {
        width: 40px;
        height: 40px;
        border-radius: 8px;
        image-rendering: pixelated;
        background: rgba(255, 255, 255, 0.05);
    }

    & .who {
        min-width: 0;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px 8px;
    }

    & .name {
        font-weight: 700;
        font-size: 15px;
    }

    & .reason {
        width: 100%;
        font-size: 12px;
        color: ${c.dim};
    }

    & .actions {
        grid-column: 1 / -1;
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }

    & .actions button {
        height: 34px;
        padding: 0 12px;
        font-size: 12.5px;
    }

    @media (min-width: 900px) {
        grid-template-columns: 40px minmax(0, 1fr) auto;

        & .actions {
            grid-column: auto;
            justify-content: flex-end;
        }
    }
`;

const Switch = styled.button<{ $on: boolean }>`
    display: inline-flex;
    align-items: center;
    gap: 10px;
    height: 40px;
    padding: 0 14px 0 8px;
    border-radius: 999px;
    border: 1px solid ${({ $on }) => ($on ? 'rgba(34,197,94,.45)' : c.border)};
    background: ${({ $on }) => ($on ? 'rgba(34,197,94,.12)' : 'transparent')};
    color: ${c.text};
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;

    &:disabled {
        opacity: 0.55;
        cursor: not-allowed;
    }

    & .knob {
        width: 38px;
        height: 22px;
        border-radius: 999px;
        background: ${({ $on }) => ($on ? c.good : 'rgba(255,255,255,.15)')};
        position: relative;
    }

    & .knob::after {
        content: '';
        position: absolute;
        top: 3px;
        left: ${({ $on }) => ($on ? '19px' : '3px')};
        width: 16px;
        height: 16px;
        border-radius: 50%;
        background: #fff;
    }
`;

export default () => {
    const uuid = useServerUuid();
    const running = useServerRunning();
    const { connected, instance } = ServerContext.useStoreState((state) => state.socket);
    const [canConsole] = usePermissions(['control.console']);
    const [whitelist, setWhitelist] = useState<string[]>([]);
    const [ops, setOps] = useState<string[]>([]);
    const [bans, setBans] = useState<{ name: string; reason?: string }[]>([]);
    const [seen, setSeen] = useState<string[]>([]);
    const [online, setOnline] = useState<string[]>([]);
    const [whitelistOn, setWhitelistOn] = useState<boolean | null>(null);
    const [filter, setFilter] = useState<Filter>('all');
    const [search, setSearch] = useState('');
    const [loaded, setLoaded] = useState(false);
    const { flash, setFlash, busy, run } = useFlash();

    const refresh = useCallback(async () => {
        const [wl, op, bn, cache] = await Promise.all([
            readNames(uuid, 'whitelist.json'),
            readNames(uuid, 'ops.json'),
            readNames(uuid, 'banned-players.json'),
            readNames(uuid, 'usercache.json'),
        ]);
        setWhitelist(wl.map((e) => e.name));
        setOps(op.map((e) => e.name));
        setBans(bn);
        setSeen(cache.map((e) => e.name));
        try {
            const props = await getFileContents(uuid, '/server.properties');
            const m = props.match(/^white-list\s*=\s*(\w+)/m);
            setWhitelistOn(m ? m[1] === 'true' : null);
        } catch {
            setWhitelistOn(null);
        }
        setLoaded(true);
    }, [uuid]);

    useEffect(() => {
        refresh();
    }, [refresh]);

    // Online players come from the same "list" answer the Player List uses
    // (the console hides it).
    useEffect(() => {
        if (!instance || !connected) return;
        const onLine = (line: string) => {
            const parsed = parsePlayerList(line);
            if (parsed) setOnline(parsed.players);
        };
        const ask = () => {
            if (running && canConsole && document.visibilityState === 'visible') {
                instance.send('send command', 'list');
            }
        };
        instance.addListener(SocketEvent.CONSOLE_OUTPUT, onLine);
        const first = window.setTimeout(ask, 300);
        const timer = window.setInterval(ask, 30000);
        return () => {
            instance.removeListener(SocketEvent.CONSOLE_OUTPUT, onLine);
            window.clearTimeout(first);
            window.clearInterval(timer);
        };
    }, [instance, connected, running, canConsole]);

    const command = (key: string, cmd: string, ok: string) =>
        run(
            key,
            async () => {
                await sendServerCommand(uuid, cmd);
                // The server writes its files a moment after the command.
                await new Promise((r) => setTimeout(r, 1500));
                await refresh();
                if (instance) instance.send('send command', 'list');
            },
            () => ok
        );

    const players = useMemo(() => {
        const map = new Map<string, Player>();
        const get = (name: string) => {
            const key = name.toLowerCase();
            if (!map.has(key)) map.set(key, { name, online: false, whitelisted: false, op: false, banned: false });
            return map.get(key)!;
        };
        seen.forEach((n) => get(n));
        online.forEach((n) => (get(n).online = true));
        whitelist.forEach((n) => (get(n).whitelisted = true));
        ops.forEach((n) => (get(n).op = true));
        bans.forEach((b) => {
            const p = get(b.name);
            p.banned = true;
            p.banReason = b.reason;
        });

        return Array.from(map.values()).sort(
            (a, b) => Number(b.online) - Number(a.online) || a.name.localeCompare(b.name)
        );
    }, [online, whitelist, ops, bans, seen]);

    const counts: Record<Filter, number> = {
        all: players.length,
        online: players.filter((p) => p.online).length,
        whitelist: whitelist.length,
        ops: ops.length,
        bans: bans.length,
    };

    const term = search.trim().toLowerCase();
    const visible = players.filter(
        (p) =>
            (filter === 'all' ||
                (filter === 'online' && p.online) ||
                (filter === 'whitelist' && p.whitelisted) ||
                (filter === 'ops' && p.op) ||
                (filter === 'bans' && p.banned)) &&
            (!term || p.name.toLowerCase().includes(term))
    );
    const typedNew = NAME.test(search.trim()) && !players.some((p) => p.name.toLowerCase() === term);

    const act = (p: Player, action: Action) => {
        const key = `${action}:${p.name}`;
        if (action === 'wl') {
            return command(
                key,
                `whitelist ${p.whitelisted ? 'remove' : 'add'} ${p.name}`,
                `${p.name} er ${p.whitelisted ? 'fjernet fra' : 'tilføjet til'} whitelisten.`
            );
        }
        if (action === 'op') {
            if (!p.op && !window.confirm(`Gør ${p.name} til operatør? Operatører kan bruge alle kommandoer.`)) return;
            return command(
                key,
                `${p.op ? 'deop' : 'op'} ${p.name}`,
                `${p.name} er ${p.op ? 'ikke længere' : 'nu'} operatør.`
            );
        }
        if (action === 'ban' && p.banned) {
            return command(key, `pardon ${p.name}`, `${p.name} kan spille igen.`);
        }
        const reason = window.prompt(
            action === 'ban' ? `Ban ${p.name}. Grund (valgfri):` : `Smid ${p.name} ud. Besked (valgfri):`,
            ''
        );
        if (reason === null) return;
        const text = oneLine(reason);
        return command(
            key,
            `${action} ${p.name}${text ? ' ' + text : ''}`,
            action === 'ban' ? `${p.name} er bannet.` : `${p.name} er smidt ud.`
        );
    };

    const addTyped = () => {
        const name = search.trim();
        if (!NAME.test(name)) {
            setFlash({ tone: 'bad', text: 'Et Minecraft-navn er 3–16 tegn: bogstaver, tal og _.' });
            return;
        }
        command(`wl:${name}`, `whitelist add ${name}`, `${name} er tilføjet til whitelisten.`).then(() =>
            setSearch('')
        );
    };

    const disabled = !running || !!busy;
    const empty = term
        ? 'Ingen spillere matcher. Skriv hele navnet for at tilføje en ny.'
        : filter === 'online'
        ? 'Ingen spillere er online.'
        : filter === 'all'
        ? 'Ingen spillere endnu. Skriv et navn ovenfor for at tilføje en.'
        : 'Listen er tom.';

    return (
        <ServerContentBlock title={'Spillerværktøjer'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faUserPlus} />}
                    title={'Spillere'}
                    subtitle={'Whitelist, operatører, bans og kick med ét tryk.'}
                >
                    {whitelistOn !== null && (
                        <Can action={'control.console'}>
                            <Switch
                                type={'button'}
                                role={'switch'}
                                aria-checked={whitelistOn}
                                $on={whitelistOn}
                                disabled={disabled}
                                onClick={() =>
                                    command(
                                        'wl-toggle',
                                        `whitelist ${whitelistOn ? 'off' : 'on'}`,
                                        whitelistOn
                                            ? 'Whitelisten er slået fra. Alle kan nu joine.'
                                            : 'Whitelisten er slået til. Kun spillere på listen kan joine.'
                                    )
                                }
                            >
                                <span className={'knob'} aria-hidden={'true'} />
                                Whitelist {whitelistOn ? 'til' : 'fra'}
                            </Switch>
                        </Can>
                    )}
                </PageHeader>

                {!running && (
                    <Notice>Serveren er slukket. Du kan se listerne, men ændringer kræver, at serveren kører.</Notice>
                )}
                <FlashNotice flash={flash} />

                <Card>
                    <CardBody style={{ display: 'grid', gap: 14 }}>
                        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                            <div style={{ position: 'relative', flex: 1 }}>
                                <FontAwesomeIcon
                                    icon={faSearch}
                                    style={{ position: 'absolute', left: 12, top: 13, color: c.dim, fontSize: 13 }}
                                />
                                <TextInput
                                    value={search}
                                    onChange={(e) => setSearch(e.currentTarget.value)}
                                    onKeyDown={(e) => e.key === 'Enter' && typedNew && addTyped()}
                                    placeholder={'Søg eller skriv et spillernavn'}
                                    aria-label={'Søg eller skriv et spillernavn'}
                                    maxLength={16}
                                    style={{ paddingLeft: 34 }}
                                />
                            </div>
                            <Btn $icon aria-label={'Opdater'} disabled={!!busy} onClick={() => run('refresh', refresh)}>
                                <FontAwesomeIcon icon={faSyncAlt} />
                            </Btn>
                        </div>

                        <Segments role={'group'} aria-label={'Vis'}>
                            {FILTERS.map(([key, label]) => (
                                <button
                                    key={key}
                                    type={'button'}
                                    aria-pressed={filter === key}
                                    onClick={() => setFilter(key)}
                                >
                                    {label} <b>{counts[key]}</b>
                                </button>
                            ))}
                        </Segments>

                        <div>
                            {typedNew && (
                                <PlayerRow>
                                    <img
                                        src={`https://mc-heads.net/avatar/${encodeURIComponent(search.trim())}/40`}
                                        alt={''}
                                        onError={(e) => (e.currentTarget.style.visibility = 'hidden')}
                                    />
                                    <div className={'who'}>
                                        <span className={'name'}>{search.trim()}</span>
                                        <Tag>Ny spiller</Tag>
                                    </div>
                                    <Can action={'control.console'}>
                                        <div className={'actions'}>
                                            <Btn $variant={'primary'} disabled={disabled} onClick={addTyped}>
                                                Tilføj til whitelist
                                            </Btn>
                                            <Btn
                                                disabled={disabled}
                                                onClick={() =>
                                                    act(
                                                        {
                                                            name: search.trim(),
                                                            online: false,
                                                            whitelisted: false,
                                                            op: false,
                                                            banned: false,
                                                        },
                                                        'ban'
                                                    )
                                                }
                                            >
                                                Ban
                                            </Btn>
                                        </div>
                                    </Can>
                                </PlayerRow>
                            )}

                            {!loaded ? (
                                <Muted>Henter spillere…</Muted>
                            ) : visible.length === 0 && !typedNew ? (
                                <Muted style={{ padding: '18px 0', textAlign: 'center' }}>{empty}</Muted>
                            ) : (
                                visible.map((p) => (
                                    <PlayerRow key={p.name}>
                                        <img
                                            src={`https://mc-heads.net/avatar/${encodeURIComponent(p.name)}/40`}
                                            alt={''}
                                            onError={(e) => (e.currentTarget.style.visibility = 'hidden')}
                                            loading={'lazy'}
                                        />
                                        <div className={'who'}>
                                            <span className={'name'}>{p.name}</span>
                                            {p.online && <Tag $tone={'good'}>Online</Tag>}
                                            {p.op && <Tag $tone={'warn'}>OP</Tag>}
                                            {p.whitelisted && <Tag>Whitelist</Tag>}
                                            {p.banned && <Tag $tone={'bad'}>Bannet</Tag>}
                                            {p.banned && p.banReason && (
                                                <span className={'reason'}>Grund: {p.banReason}</span>
                                            )}
                                        </div>
                                        <Can action={'control.console'}>
                                            <div className={'actions'}>
                                                <Btn disabled={disabled} onClick={() => act(p, 'wl')}>
                                                    {p.whitelisted ? 'Fjern fra whitelist' : 'Whitelist'}
                                                </Btn>
                                                <Btn disabled={disabled} onClick={() => act(p, 'op')}>
                                                    {p.op ? 'Fjern OP' : 'Gør til OP'}
                                                </Btn>
                                                {p.online && (
                                                    <Btn disabled={disabled} onClick={() => act(p, 'kick')}>
                                                        Smid ud
                                                    </Btn>
                                                )}
                                                <Btn
                                                    $variant={p.banned ? 'soft' : 'danger'}
                                                    disabled={disabled}
                                                    onClick={() => act(p, 'ban')}
                                                >
                                                    {p.banned ? 'Ophæv ban' : 'Ban'}
                                                </Btn>
                                            </div>
                                        </Can>
                                    </PlayerRow>
                                ))
                            )}
                        </div>
                        <Muted style={{ fontSize: 12 }}>
                            Listen viser spillere, der er online, har spillet på serveren eller står på whitelist-, OP-
                            eller banlisten.
                        </Muted>
                    </CardBody>
                </Card>
            </Page>
        </ServerContentBlock>
    );
};
