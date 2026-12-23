import React, { useEffect, useMemo, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArchive, faSyncAlt, faTrashAlt } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import { Btn, Field, Muted, Page, PageHeader, RowCard, SectionCard, TextInput } from '@/components/server/v3ui';
import {
    FiveMResource,
    FiveMResourceList,
    getFiveMRelease,
    getFiveMResources,
    installFiveMResource,
    removeFiveMResource,
    toggleFiveMResource,
} from '@/api/server/nodexa';
import { FlashNotice, Row, Tag, useFlash, useServerUuid } from './shared';

export default () => {
    const uuid = useServerUuid();
    const [data, setData] = useState<FiveMResourceList | null>(null);
    const [repo, setRepo] = useState('');
    const [name, setName] = useState('');
    const [preview, setPreview] = useState<string | null>(null);
    const [filter, setFilter] = useState('');
    const { flash, busy, run } = useFlash();

    const load = () => run('load', () => getFiveMResources(uuid)).then((d) => d && setData(d));
    useEffect(() => {
        load();
    }, [uuid]);

    const check = () =>
        run('check', () => getFiveMRelease(uuid, repo)).then((r) => r && setPreview(`${r.repo} · nyeste: ${r.tag}`));

    const install = (e?: React.FormEvent, target?: FiveMResource) => {
        e?.preventDefault();
        const source = target?.repo || repo;
        run(
            target ? `update:${target.name}` : 'install',
            () => installFiveMResource(uuid, source, target?.name || name.trim() || undefined),
            (r) =>
                `${r.name} ${r.version} er installeret og startet i server.cfg. Genstart serveren, eller skriv "ensure ${r.name}" i konsollen.`
        ).then((d) => {
            if (d) {
                setData(d);
                if (!target) {
                    setRepo('');
                    setName('');
                    setPreview(null);
                }
            }
        });
    };

    const toggle = (r: FiveMResource) =>
        run(
            `toggle:${r.name}`,
            () => toggleFiveMResource(uuid, r.name, !r.enabled),
            () => `${r.name} er ${r.enabled ? 'slået fra' : 'slået til'} i server.cfg. Det gælder fra næste genstart.`
        ).then((d) => d && setData(d));

    const remove = (r: FiveMResource) => {
        if (!window.confirm(`Slet ${r.name}? Mappen bliver slettet og fjernet fra server.cfg.`)) return;
        run(
            `remove:${r.name}`,
            () => removeFiveMResource(uuid, r.name),
            () => `${r.name} er slettet.`
        ).then((d) => d && setData(d));
    };

    const list = useMemo(
        () => (data?.resources || []).filter((r) => !filter || r.name.toLowerCase().includes(filter.toLowerCase())),
        [data, filter]
    );
    const outdated = (data?.resources || []).filter((r) => r.outdated).length;

    return (
        <ServerContentBlock title={'Resource Manager'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faArchive} />}
                    title={'Resource Manager'}
                    subtitle={'Installer resources fra GitHub, og slå dem til og fra i server.cfg.'}
                >
                    {outdated > 0 && <Tag $tone={'warn'}>{outdated} kan opdateres</Tag>}
                </PageHeader>
                <FlashNotice flash={flash} />

                <Can action={'file.create'}>
                    <SectionCard
                        icon={<FontAwesomeIcon icon={faArchive} />}
                        title={'Installer fra GitHub'}
                        subtitle={'Den nyeste release hentes til resources/[nodexa].'}
                    >
                        <form onSubmit={install} style={{ display: 'grid', gap: 10 }}>
                            <Row>
                                <Field style={{ flex: '2 1 260px' }}>
                                    <span>Repository</span>
                                    <TextInput
                                        value={repo}
                                        onChange={(e) => {
                                            setRepo(e.currentTarget.value);
                                            setPreview(null);
                                        }}
                                        placeholder={'overextended/ox_lib eller github.com-link'}
                                        required
                                    />
                                </Field>
                                <Field style={{ flex: '1 1 160px' }}>
                                    <span>Navn (valgfri)</span>
                                    <TextInput
                                        value={name}
                                        onChange={(e) => setName(e.currentTarget.value)}
                                        placeholder={'fx ox_lib'}
                                        maxLength={100}
                                    />
                                </Field>
                                <Btn type={'button'} disabled={!repo.trim() || !!busy} onClick={check}>
                                    Tjek
                                </Btn>
                                <Btn $variant={'primary'} type={'submit'} disabled={!repo.trim() || !!busy}>
                                    {busy === 'install' ? 'Installerer…' : 'Installer'}
                                </Btn>
                            </Row>
                            {preview && <Muted>{preview}</Muted>}
                        </form>
                    </SectionCard>
                </Can>

                <SectionCard
                    icon={<FontAwesomeIcon icon={faArchive} />}
                    title={'Resources'}
                    subtitle={data ? `Fra ${data.cfg}` : undefined}
                >
                    {!data ? (
                        busy === 'load' ? (
                            <Spinner centered />
                        ) : null
                    ) : (
                        <div style={{ display: 'grid', gap: 10 }}>
                            <TextInput
                                value={filter}
                                onChange={(e) => setFilter(e.currentTarget.value)}
                                placeholder={'Søg resource'}
                                aria-label={'Søg resource'}
                            />
                            {list.length === 0 && <Muted>Ingen resources fundet.</Muted>}
                            {list.map((r) => (
                                <RowCard key={r.path}>
                                    <div className={'grow'}>
                                        <span className={'title'}>{r.name}</span>
                                        <span className={'sub'}>
                                            {r.category ? r.category + ' · ' : ''}
                                            {r.repo ? `${r.repo} · ${r.version}` : r.path}
                                        </span>
                                    </div>
                                    {r.outdated && <Tag $tone={'warn'}>Ny: {r.latest}</Tag>}
                                    <Tag $tone={r.enabled ? 'good' : 'mute'}>{r.enabled ? 'Til' : 'Fra'}</Tag>
                                    <Can action={'file.update'}>
                                        <Btn disabled={!!busy} onClick={() => toggle(r)}>
                                            {r.enabled ? 'Slå fra' : 'Slå til'}
                                        </Btn>
                                        {r.outdated && (
                                            <Btn
                                                $variant={'primary'}
                                                disabled={!!busy}
                                                onClick={() => install(undefined, r)}
                                            >
                                                <FontAwesomeIcon icon={faSyncAlt} />{' '}
                                                {busy === `update:${r.name}` ? 'Opdaterer…' : 'Opdater'}
                                            </Btn>
                                        )}
                                        {r.repo && (
                                            <Btn
                                                $variant={'danger'}
                                                $icon
                                                aria-label={`Slet ${r.name}`}
                                                disabled={!!busy}
                                                onClick={() => remove(r)}
                                            >
                                                <FontAwesomeIcon icon={faTrashAlt} />
                                            </Btn>
                                        )}
                                    </Can>
                                </RowCard>
                            ))}
                        </div>
                    )}
                </SectionCard>
            </Page>
        </ServerContentBlock>
    );
};
