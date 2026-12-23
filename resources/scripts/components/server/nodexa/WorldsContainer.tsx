import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faDownload, faMap, faTrashAlt } from '@fortawesome/free-solid-svg-icons';
import { Link } from 'react-router-dom';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import { Btn, Muted, Notice, Page, PageHeader, RowCard, SectionCard } from '@/components/server/v3ui';
import loadDirectory from '@/api/server/files/loadDirectory';
import getFileContents from '@/api/server/files/getFileContents';
import saveFileContents from '@/api/server/files/saveFileContents';
import deleteFiles from '@/api/server/files/deleteFiles';
import compressFiles from '@/api/server/files/compressFiles';
import getFileDownloadUrl from '@/api/server/files/getFileDownloadUrl';
import { ServerContext } from '@/state/server';
import { FlashNotice, Row, Tag, useFlash, useServerRunning, useServerUuid } from './shared';

interface World {
    name: string;
    dims: { nether: string | null; end: string | null };
    size: number;
}

const human = (bytes: number) =>
    bytes > 1073741824
        ? `${(bytes / 1073741824).toFixed(1)} GB`
        : bytes > 1048576
        ? `${Math.round(bytes / 1048576)} MB`
        : '';

export default () => {
    const uuid = useServerUuid();
    const id = ServerContext.useStoreState((state) => state.server.data!.id);
    const running = useServerRunning();
    const [worlds, setWorlds] = useState<World[] | null>(null);
    const [active, setActive] = useState('world');
    const [props, setProps] = useState<string | null>(null);
    const { flash, busy, run } = useFlash();

    const scan = async () => {
        let properties: string | null = null;
        try {
            properties = await getFileContents(uuid, '/server.properties');
        } catch {
            properties = null;
        }
        setProps(properties);
        const level = properties?.match(/^level-name\s*=\s*(.*)$/m)?.[1]?.trim() || 'world';
        setActive(level);

        const root = await loadDirectory(uuid, '/');
        const dirs = root.filter((f) => !f.isFile && !f.isSymlink).slice(0, 40);
        const found: World[] = [];
        for (const dir of dirs) {
            try {
                const inside = await loadDirectory(uuid, '/' + dir.name);
                if (!inside.some((f) => f.isFile && f.name === 'level.dat')) continue;
                // Paper/Spigot keep Nether and End in their own folders; Vanilla/Fabric inside the world.
                if (/_nether$|_the_end$/.test(dir.name)) continue;
                const names = root.map((f) => f.name);
                const inner = inside.map((f) => f.name);
                found.push({
                    name: dir.name,
                    dims: {
                        nether: names.includes(`${dir.name}_nether`)
                            ? `/${dir.name}_nether`
                            : inner.includes('DIM-1')
                            ? `/${dir.name}/DIM-1`
                            : null,
                        end: names.includes(`${dir.name}_the_end`)
                            ? `/${dir.name}_the_end`
                            : inner.includes('DIM1')
                            ? `/${dir.name}/DIM1`
                            : null,
                    },
                    size: dir.size,
                });
            } catch {
                // Not readable; skip.
            }
        }
        setWorlds(found);
    };

    useEffect(() => {
        run('load', scan);
    }, [uuid]);

    const setLevel = (name: string) => {
        if (!props) return;
        if (!window.confirm(`Brug ${name} som verden? Det gælder fra næste genstart.`)) return;
        const next = /^level-name\s*=/m.test(props)
            ? props.replace(/^level-name\s*=.*$/m, `level-name=${name}`)
            : `${props.trimEnd()}\nlevel-name=${name}\n`;
        run(
            'level',
            () => saveFileContents(uuid, '/server.properties', next),
            () => `${name} er valgt. Genstart serveren.`
        ).then(() => run('load', scan));
    };

    const reset = (world: World, dim: 'nether' | 'end') => {
        const path = world.dims[dim];
        if (!path) return;
        const label = dim === 'nether' ? 'Nether' : 'End';
        if (
            !window.confirm(
                `Nulstil ${label} i ${world.name}? Alt i ${label} bliver slettet og laves forfra ved næste start.`
            )
        )
            return;
        const parent = path.substring(0, path.lastIndexOf('/')) || '/';
        const target = path.substring(path.lastIndexOf('/') + 1);
        run(
            `reset:${world.name}:${dim}`,
            () => deleteFiles(uuid, parent, [target]),
            () => `${label} er nulstillet. Den laves forfra, når serveren starter.`
        ).then(() => run('load', scan));
    };

    const download = (world: World) =>
        run(
            `dl:${world.name}`,
            async () => {
                const files = [
                    world.name,
                    ...[world.dims.nether, world.dims.end]
                        .filter((p): p is string => !!p && p.split('/').length === 2)
                        .map((p) => p.slice(1)),
                ];
                const archive = await compressFiles(uuid, '/', files);
                const url = await getFileDownloadUrl(uuid, '/' + archive.name);
                window.location.href = url;
                return archive.name;
            },
            (name) => `${name} er lavet i rodmappen og hentes nu. Slet den i File Manager bagefter.`
        );

    const remove = (world: World) => {
        const name = window.prompt(`Skriv ${world.name} for at slette verdenen for altid.`);
        if (name !== world.name) return;
        const files = [
            world.name,
            ...[world.dims.nether, world.dims.end]
                .filter((p): p is string => !!p && p.split('/').length === 2)
                .map((p) => p.slice(1)),
        ];
        run(
            `rm:${world.name}`,
            () => deleteFiles(uuid, '/', files),
            () => `${world.name} er slettet.`
        ).then(() => run('load', scan));
    };

    return (
        <ServerContentBlock title={'Verdener'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faMap} />}
                    title={'Verdener'}
                    subtitle={'Vælg verden, nulstil Nether eller End, og hent en verden som zip.'}
                >
                    <Link to={`/server/${id}/files`} style={{ fontSize: 13 }}>
                        Upload en verden i File Manager
                    </Link>
                </PageHeader>
                {running && (
                    <Notice>Stop serveren, før du nulstiller eller sletter, ellers kan den skrive filerne igen.</Notice>
                )}
                <FlashNotice flash={flash} />
                <SectionCard
                    icon={<FontAwesomeIcon icon={faMap} />}
                    title={'Verdener på serveren'}
                    subtitle={`Aktiv: ${active}`}
                >
                    {worlds === null ? (
                        <Spinner centered />
                    ) : worlds.length === 0 ? (
                        <Muted>Ingen verdener fundet. Start serveren én gang for at lave den første.</Muted>
                    ) : (
                        <div style={{ display: 'grid', gap: 10 }}>
                            {worlds.map((w) => (
                                <RowCard key={w.name}>
                                    <div className={'grow'}>
                                        <span className={'title'}>{w.name}</span>
                                        <span className={'sub'}>
                                            {[w.dims.nether ? 'Nether' : null, w.dims.end ? 'End' : null]
                                                .filter(Boolean)
                                                .join(' · ') || 'Kun Overworld'}
                                            {human(w.size) ? ` · ${human(w.size)}` : ''}
                                        </span>
                                    </div>
                                    {w.name === active ? <Tag $tone={'good'}>Aktiv</Tag> : null}
                                    <Row>
                                        <Can action={'file.update'}>
                                            {w.name !== active && props !== null && (
                                                <Btn disabled={!!busy} onClick={() => setLevel(w.name)}>
                                                    Brug
                                                </Btn>
                                            )}
                                        </Can>
                                        <Can action={'file.delete'}>
                                            {w.dims.nether && (
                                                <Btn disabled={!!busy} onClick={() => reset(w, 'nether')}>
                                                    Nulstil Nether
                                                </Btn>
                                            )}
                                            {w.dims.end && (
                                                <Btn disabled={!!busy} onClick={() => reset(w, 'end')}>
                                                    Nulstil End
                                                </Btn>
                                            )}
                                        </Can>
                                        <Can action={'file.archive'}>
                                            <Btn
                                                $icon
                                                aria-label={`Hent ${w.name}`}
                                                disabled={!!busy}
                                                onClick={() => download(w)}
                                            >
                                                <FontAwesomeIcon icon={faDownload} />
                                            </Btn>
                                        </Can>
                                        <Can action={'file.delete'}>
                                            {w.name !== active && (
                                                <Btn
                                                    $variant={'danger'}
                                                    $icon
                                                    aria-label={`Slet ${w.name}`}
                                                    disabled={!!busy}
                                                    onClick={() => remove(w)}
                                                >
                                                    <FontAwesomeIcon icon={faTrashAlt} />
                                                </Btn>
                                            )}
                                        </Can>
                                    </Row>
                                </RowCard>
                            ))}
                        </div>
                    )}
                </SectionCard>
            </Page>
        </ServerContentBlock>
    );
};
