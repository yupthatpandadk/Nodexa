import React, { useEffect, useRef, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faBoxOpen, faSearch } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import {
    Btn,
    Empty,
    Meter,
    Muted,
    Notice,
    Page,
    PageHeader,
    RowCard,
    SectionCard,
    TextInput,
} from '@/components/server/v3ui';
import {
    getModpackInstall,
    getModpackVersions,
    installModpack,
    ModpackHit,
    ModpackInstall,
    ModpackVersion,
    searchModpacks,
} from '@/api/server/nodexa';
import { Check, FlashNotice, Row, Select, Tag, useFlash, useServerRunning, useServerUuid } from './shared';

const fmt = (n: number) => (n >= 1e6 ? `${(n / 1e6).toFixed(1)} mio.` : n >= 1e3 ? `${Math.round(n / 1e3)}k` : `${n}`);

export default () => {
    const uuid = useServerUuid();
    const running = useServerRunning();
    const [query, setQuery] = useState('');
    const [hits, setHits] = useState<ModpackHit[] | null>(null);
    const [picked, setPicked] = useState<ModpackHit | null>(null);
    const [versions, setVersions] = useState<ModpackVersion[]>([]);
    const [version, setVersion] = useState('');
    const [clean, setClean] = useState(true);
    const [install, setInstall] = useState<ModpackInstall | null>(null);
    const timer = useRef<number>();
    const { flash, busy, run } = useFlash();

    const search = (q: string) => run('search', () => searchModpacks(uuid, q)).then((r) => r && setHits(r.hits));

    const poll = () =>
        getModpackInstall(uuid)
            .then((i) => {
                setInstall(i);
                if (i && (i.status === 'queued' || i.status === 'running')) {
                    timer.current = window.setTimeout(poll, 2500);
                }
            })
            .catch(() => undefined);

    useEffect(() => {
        search('');
        poll();
        return () => window.clearTimeout(timer.current);
    }, [uuid]);

    const pick = (hit: ModpackHit) => {
        setPicked(hit);
        setVersions([]);
        run('versions', () => getModpackVersions(uuid, hit.id)).then((v) => {
            if (v) {
                setVersions(v);
                setVersion((v.find((x) => x.type === 'release') || v[0])?.id || '');
            }
        });
    };

    const start = () => {
        if (!picked || !version) return;
        const msg = clean
            ? `Installer ${picked.title}? Mappen mods bliver tømt først. Tag gerne en backup.`
            : `Installer ${picked.title}?`;
        if (!window.confirm(msg)) return;
        run('install', () => installModpack(uuid, version, clean)).then((i) => {
            if (i) {
                setInstall(i);
                window.clearTimeout(timer.current);
                timer.current = window.setTimeout(poll, 1500);
            }
        });
    };

    const active = install && (install.status === 'queued' || install.status === 'running');
    const chosen = versions.find((v) => v.id === version);

    return (
        <ServerContentBlock title={'Modpacks'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faBoxOpen} />}
                    title={'Modpacks'}
                    subtitle={'Find en modpack på Modrinth, og installer den på serveren med ét klik.'}
                />
                <FlashNotice flash={flash} />
                {install && (
                    <Notice $tone={install.status === 'failed' ? 'bad' : install.status === 'done' ? 'good' : 'accent'}>
                        <strong>
                            {install.title} {install.version_name}
                        </strong>
                        {' · '}
                        {install.status === 'done'
                            ? 'Færdig. Start serveren.'
                            : install.status === 'failed'
                            ? 'Fejlede'
                            : 'Installerer…'}
                        {install.message && <div style={{ marginTop: 4 }}>{install.message}</div>}
                        {active && install.total > 0 && (
                            <div style={{ marginTop: 8 }}>
                                <Meter $value={Math.round((install.done / install.total) * 100)} />
                                <Muted>
                                    {install.done} af {install.total} filer
                                </Muted>
                            </div>
                        )}
                    </Notice>
                )}
                {picked && (
                    <SectionCard icon={<FontAwesomeIcon icon={faBoxOpen} />} title={picked.title}>
                        <div style={{ display: 'grid', gap: 12 }}>
                            <Muted>{picked.description}</Muted>
                            {busy === 'versions' ? (
                                <Spinner size={'small'} />
                            ) : (
                                <Row>
                                    <label style={{ flex: '1 1 260px', display: 'grid', gap: 6 }}>
                                        <span>Version</span>
                                        <Select value={version} onChange={(e) => setVersion(e.currentTarget.value)}>
                                            {versions.map((v) => (
                                                <option key={v.id} value={v.id}>
                                                    {v.name} · MC {v.game_versions.slice(-1)[0]} ·{' '}
                                                    {v.loaders.join(', ')}
                                                    {v.type !== 'release' ? ` (${v.type})` : ''}
                                                </option>
                                            ))}
                                        </Select>
                                    </label>
                                    <Check checked={clean} onChange={setClean}>
                                        Tøm mods-mappen først
                                    </Check>
                                    <Can action={['file.create', 'file.delete', 'startup.update']}>
                                        <Btn
                                            $variant={'primary'}
                                            disabled={!!busy || !!active || !version || running}
                                            onClick={start}
                                        >
                                            {busy === 'install' ? 'Starter…' : 'Installer'}
                                        </Btn>
                                    </Can>
                                    <Btn onClick={() => setPicked(null)}>Tilbage</Btn>
                                </Row>
                            )}
                            {running && <Notice $tone={'warn'}>Stop serveren, før du installerer en modpack.</Notice>}
                            {chosen && !chosen.loaders.some((l) => l === 'fabric' || l === 'quilt') && (
                                <Notice $tone={'warn'}>
                                    Denne pack bruger {chosen.loaders.join('/')}. Filerne bliver installeret, men
                                    serveren skal køre {chosen.loaders[0]}. Skift egg under Indstillinger, eller kontakt
                                    support.
                                </Notice>
                            )}
                        </div>
                    </SectionCard>
                )}
                {!picked && (
                    <SectionCard icon={<FontAwesomeIcon icon={faSearch} />} title={'Søg'}>
                        <div style={{ display: 'grid', gap: 12 }}>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    search(query);
                                }}
                            >
                                <Row>
                                    <TextInput
                                        style={{ flex: '1 1 260px' }}
                                        value={query}
                                        placeholder={'fx Fabulously Optimized, Cobblemon, Prominence'}
                                        onChange={(e) => setQuery(e.currentTarget.value)}
                                    />
                                    <Btn $variant={'primary'} disabled={busy === 'search'}>
                                        Søg
                                    </Btn>
                                </Row>
                            </form>
                            {hits === null ? (
                                <Spinner centered />
                            ) : hits.length === 0 ? (
                                <Empty>Ingen modpacks fundet.</Empty>
                            ) : (
                                hits.map((h) => (
                                    <RowCard key={h.id} $clickable onClick={() => pick(h)}>
                                        <div style={{ display: 'flex', gap: 12, alignItems: 'center', minWidth: 0 }}>
                                            {h.icon ? (
                                                <img
                                                    src={h.icon}
                                                    alt={''}
                                                    width={40}
                                                    height={40}
                                                    style={{ borderRadius: 8, flex: 'none' }}
                                                    onError={(e) => (e.currentTarget.style.visibility = 'hidden')}
                                                />
                                            ) : (
                                                <FontAwesomeIcon icon={faBoxOpen} />
                                            )}
                                            <div style={{ minWidth: 0 }}>
                                                <strong>{h.title}</strong>
                                                <Muted style={{ margin: 0 }}>{h.description}</Muted>
                                            </div>
                                        </div>
                                        <div
                                            style={{
                                                display: 'flex',
                                                gap: 6,
                                                flexWrap: 'wrap',
                                                justifyContent: 'flex-end',
                                            }}
                                        >
                                            {h.loaders.map((l) => (
                                                <Tag key={l} $tone={l === 'fabric' || l === 'quilt' ? 'good' : 'mute'}>
                                                    {l}
                                                </Tag>
                                            ))}
                                            <Tag>{fmt(h.downloads)} downloads</Tag>
                                        </div>
                                    </RowCard>
                                ))
                            )}
                        </div>
                    </SectionCard>
                )}
            </Page>
        </ServerContentBlock>
    );
};
