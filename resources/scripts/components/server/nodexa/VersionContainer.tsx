import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCodeBranch } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import { Btn, Empty, Field, Muted, Notice, Page, PageHeader, SectionCard } from '@/components/server/v3ui';
import { getVersionOverview, getVersions, installVersion, VersionOverview } from '@/api/server/nodexa';
import { FlashNotice, Mono, Row, Select, Tag, useFlash, useServerRunning, useServerUuid } from './shared';

export default () => {
    const uuid = useServerUuid();
    const running = useServerRunning();
    const [data, setData] = useState<VersionOverview | null>(null);
    const [type, setType] = useState('');
    const [versions, setVersions] = useState<string[]>([]);
    const [version, setVersion] = useState('');
    const { flash, busy, run } = useFlash();

    useEffect(() => {
        run('load', () => getVersionOverview(uuid)).then((d) => {
            if (d) {
                setData(d);
                setType(d.current_type || Object.keys(d.types)[0] || '');
            }
        });
    }, [uuid]);

    useEffect(() => {
        if (!data || data.game !== 'minecraft' || !type) return;
        setVersions([]);
        run('versions', () => getVersions(uuid, type)).then((list) => {
            if (list) {
                setVersions(list);
                setVersion(
                    data.current_version && list.includes(data.current_version) ? data.current_version : list[0] || ''
                );
            }
        });
    }, [type, data]);

    const install = () => {
        const label = data!.types[type] + (data!.game === 'minecraft' ? ' ' + version : '');
        const warn =
            data!.game === 'minecraft'
                ? `Skift til ${label}? Serverens jar-fil bliver udskiftet. Verdener og indstillinger beholdes. Tag gerne en backup først, især ved skift til en ældre version.`
                : `Skift til ${label}?`;
        if (!window.confirm(warn)) return;
        run(
            'install',
            () => installVersion(uuid, type, data!.game === 'minecraft' ? version : undefined),
            (m) => m
        );
    };

    return (
        <ServerContentBlock title={'Versioner'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faCodeBranch} />}
                    title={'Versioner'}
                    subtitle={'Skift servertype og version uden at geninstallere. Verdenen og dine filer beholdes.'}
                />
                <FlashNotice flash={flash} />
                {!data ? (
                    busy === 'load' ? (
                        <Spinner centered />
                    ) : null
                ) : data.game === 'other' ? (
                    <Empty>Versionsskifteren understøtter Minecraft Java og Rust.</Empty>
                ) : (
                    <SectionCard
                        icon={<FontAwesomeIcon icon={faCodeBranch} />}
                        title={data.game === 'minecraft' ? 'Minecraft-server' : 'Rust-framework'}
                        subtitle={
                            data.game === 'minecraft' ? (
                                <>
                                    Filen <Mono>{data.jar}</Mono> bliver udskiftet.
                                </>
                            ) : (
                                'Oxide og Carbon gør det muligt at bruge plugins.'
                            )
                        }
                    >
                        <div style={{ display: 'grid', gap: 14 }}>
                            {data.current_type && (
                                <Muted>
                                    Nu: <Tag $tone={'good'}>{data.types[data.current_type] || data.current_type}</Tag>{' '}
                                    {data.current_version}
                                </Muted>
                            )}
                            <Row>
                                <Field style={{ flex: '1 1 200px' }}>
                                    <span>{data.game === 'minecraft' ? 'Servertype' : 'Framework'}</span>
                                    <Select value={type} onChange={(e) => setType(e.currentTarget.value)}>
                                        {Object.entries(data.types).map(([key, label]) => (
                                            <option key={key} value={key}>
                                                {label}
                                            </option>
                                        ))}
                                    </Select>
                                </Field>
                                {data.game === 'minecraft' && (
                                    <Field style={{ flex: '1 1 160px' }}>
                                        <span>Version</span>
                                        <Select
                                            value={version}
                                            onChange={(e) => setVersion(e.currentTarget.value)}
                                            disabled={busy === 'versions'}
                                        >
                                            {busy === 'versions' && <option>Henter…</option>}
                                            {versions.map((v) => (
                                                <option key={v} value={v}>
                                                    {v}
                                                </option>
                                            ))}
                                        </Select>
                                    </Field>
                                )}
                                <Can action={'file.create'}>
                                    <Btn
                                        $variant={'primary'}
                                        disabled={!!busy || (data.game === 'minecraft' && !version)}
                                        onClick={install}
                                    >
                                        {busy === 'install' ? 'Installerer…' : 'Skift'}
                                    </Btn>
                                </Can>
                            </Row>
                            {type === 'fabric' && (
                                <Notice>
                                    Fabric bruger mods, ikke plugins. Plugins i /plugins bliver ikke indlæst.
                                </Notice>
                            )}
                            {running && <Muted>Serveren kører. Genstart den, når skiftet er færdigt.</Muted>}
                        </div>
                    </SectionCard>
                )}
            </Page>
        </ServerContentBlock>
    );
};
