import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faPlug, faTrashAlt } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import { Btn, Muted, Page, PageHeader, RowCard, SectionCard, TextInput } from '@/components/server/v3ui';
import {
    getRustPlugins,
    InstalledRustPlugins,
    installRustPlugin,
    removeRustPlugin,
    searchUmod,
    UmodPlugin,
} from '@/api/server/nodexa';
import { FlashNotice, Row, Tag, useFlash, useServerUuid } from './shared';

export default () => {
    const uuid = useServerUuid();
    const [installed, setInstalled] = useState<InstalledRustPlugins | null>(null);
    const [results, setResults] = useState<UmodPlugin[] | null>(null);
    const [query, setQuery] = useState('');
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const { flash, busy, run } = useFlash();

    const search = (q = query, p = 1) =>
        run('search', () => searchUmod(uuid, q.trim(), p)).then((r) => {
            if (r) {
                setResults(r.plugins);
                setPage(r.page);
                setLastPage(r.last_page);
            }
        });

    useEffect(() => {
        run('installed', () => getRustPlugins(uuid)).then((d) => d && setInstalled(d));
        search('', 1);
    }, [uuid]);

    const has = (name: string) => !!installed?.plugins.some((p) => p.name.toLowerCase() === name.toLowerCase());

    const install = (p: UmodPlugin) =>
        run(
            `install:${p.name}`,
            () => installRustPlugin(uuid, p.name),
            (r) => r.message
        ).then((d) => d && setInstalled(d));

    const remove = (name: string) => {
        if (!window.confirm(`Fjern ${name}? Dets config og data bliver liggende.`)) return;
        run(
            `rm:${name}`,
            () => removeRustPlugin(uuid, name),
            () => `${name} er fjernet.`
        ).then((d) => d && setInstalled(d));
    };

    return (
        <ServerContentBlock title={'Plugins'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faPlug} />}
                    title={'Rust Plugin Manager'}
                    subtitle={
                        installed
                            ? `Plugins fra uMod til ${installed.dir}. Oxide indlæser dem uden genstart.`
                            : 'Plugins fra uMod.'
                    }
                />
                <FlashNotice flash={flash} />

                <SectionCard
                    icon={<FontAwesomeIcon icon={faPlug} />}
                    title={'Installeret'}
                    subtitle={installed ? `${installed.plugins.length} plugins` : undefined}
                >
                    {!installed ? (
                        <Spinner centered />
                    ) : installed.plugins.length === 0 ? (
                        <Muted>
                            Ingen plugins endnu. Mangler serveren Oxide eller Carbon, så installer det under Versioner.
                        </Muted>
                    ) : (
                        <div style={{ display: 'grid', gap: 8 }}>
                            {installed.plugins.map((p) => (
                                <RowCard key={p.file}>
                                    <div className={'grow'}>
                                        <span className={'title'}>{p.name}</span>
                                        <span className={'sub'}>{p.file}</span>
                                    </div>
                                    <Can action={'file.delete'}>
                                        <Btn
                                            $variant={'danger'}
                                            $icon
                                            aria-label={`Fjern ${p.name}`}
                                            disabled={!!busy}
                                            onClick={() => remove(p.name)}
                                        >
                                            <FontAwesomeIcon icon={faTrashAlt} />
                                        </Btn>
                                    </Can>
                                </RowCard>
                            ))}
                        </div>
                    )}
                </SectionCard>

                <SectionCard icon={<FontAwesomeIcon icon={faPlug} />} title={'Find plugins'}>
                    <div style={{ display: 'grid', gap: 10 }}>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                search(query, 1);
                            }}
                        >
                            <Row>
                                <TextInput
                                    style={{ flex: '1 1 260px', width: 'auto' }}
                                    value={query}
                                    onChange={(e) => setQuery(e.currentTarget.value)}
                                    placeholder={'Søg på uMod, fx kits eller teleport'}
                                    aria-label={'Søg plugins'}
                                />
                                <Btn $variant={'primary'} type={'submit'} disabled={!!busy}>
                                    Søg
                                </Btn>
                            </Row>
                        </form>
                        {results === null || busy === 'search' ? (
                            <Spinner centered />
                        ) : results.length === 0 ? (
                            <Muted>Ingen plugins fundet.</Muted>
                        ) : (
                            results.map((p) => (
                                <RowCard key={p.name}>
                                    <div className={'grow'}>
                                        <span className={'title'}>
                                            {p.title}{' '}
                                            <span style={{ fontWeight: 400, fontSize: 12, opacity: 0.7 }}>
                                                {p.version && 'v' + p.version}
                                            </span>
                                        </span>
                                        <span className={'sub'} style={{ whiteSpace: 'normal' }}>
                                            {p.description}
                                        </span>
                                        <span className={'sub'}>
                                            af {p.author} · {p.downloads.toLocaleString('da-DK')} downloads
                                        </span>
                                    </div>
                                    {has(p.name) ? (
                                        <Tag $tone={'good'}>Installeret</Tag>
                                    ) : (
                                        <Can action={'file.create'}>
                                            <Btn $variant={'primary'} disabled={!!busy} onClick={() => install(p)}>
                                                {busy === `install:${p.name}` ? 'Installerer…' : 'Installer'}
                                            </Btn>
                                        </Can>
                                    )}
                                </RowCard>
                            ))
                        )}
                        {results && lastPage > 1 && (
                            <Row>
                                <Btn disabled={page <= 1 || !!busy} onClick={() => search(query, page - 1)}>
                                    Forrige
                                </Btn>
                                <Muted>
                                    Side {page} af {lastPage}
                                </Muted>
                                <Btn disabled={page >= lastPage || !!busy} onClick={() => search(query, page + 1)}>
                                    Næste
                                </Btn>
                            </Row>
                        )}
                    </div>
                </SectionCard>
            </Page>
        </ServerContentBlock>
    );
};
