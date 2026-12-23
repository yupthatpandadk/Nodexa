import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faGlobe, faTrashAlt } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import CopyOnClick from '@/components/elements/CopyOnClick';
import Can from '@/components/elements/Can';
import { Btn, Empty, Field, Muted, Page, PageHeader, RowCard, SectionCard, TextInput } from '@/components/server/v3ui';
import { createSubdomain, deleteSubdomain, getSubdomains, SubdomainOverview } from '@/api/server/nodexa';
import { FlashNotice, Mono, Row, Select, Tag, useFlash, useServerUuid } from './shared';

export default () => {
    const uuid = useServerUuid();
    const [data, setData] = useState<SubdomainOverview | null>(null);
    const [name, setName] = useState('');
    const [domain, setDomain] = useState('');
    const { flash, busy, run } = useFlash();

    useEffect(() => {
        run('load', () => getSubdomains(uuid)).then((d) => {
            if (d) {
                setData(d);
                setDomain(d.domains[0] || '');
            }
        });
    }, [uuid]);

    const create = (e: React.FormEvent) => {
        e.preventDefault();
        run(
            'create',
            () => createSubdomain(uuid, name.trim().toLowerCase(), domain),
            (d) =>
                d
                    ? `${name
                          .trim()
                          .toLowerCase()}.${domain} er oprettet. Det kan tage et par minutter, før det virker.`
                    : null
        ).then((d) => {
            if (d) {
                setData(d);
                setName('');
            }
        });
    };

    const remove = (id: number, address: string) => {
        if (!window.confirm(`Slet ${address}? Spillere kan ikke længere bruge adressen.`)) return;
        run(
            'delete',
            () => deleteSubdomain(uuid, id),
            () => `${address} er slettet.`
        ).then((d) => d && setData(d));
    };

    const full = data && data.subdomains.length >= data.max;

    return (
        <ServerContentBlock title={'Subdomæne'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faGlobe} />}
                    title={'Subdomæne'}
                    subtitle={'Giv serveren en adresse, der er nem at huske, i stedet for IP og port.'}
                />
                <FlashNotice flash={flash} />
                {!data ? (
                    busy === 'load' ? (
                        <Spinner centered />
                    ) : null
                ) : !data.configured ? (
                    <Empty>Subdomæner er ikke sat op endnu. Kontakt support.</Empty>
                ) : (
                    <>
                        <SectionCard icon={<FontAwesomeIcon icon={faGlobe} />} title={'Dine adresser'}>
                            {data.subdomains.length === 0 ? (
                                <Muted>Serveren har intet subdomæne endnu.</Muted>
                            ) : (
                                <div style={{ display: 'grid', gap: 10 }}>
                                    {data.subdomains.map((s) => {
                                        const connect = data.minecraft && s.srv ? s.address : `${s.address}:${s.port}`;
                                        return (
                                            <RowCard key={s.id}>
                                                <div className={'grow'}>
                                                    <CopyOnClick text={connect}>
                                                        <Mono title={'Kopiér'}>{connect}</Mono>
                                                    </CopyOnClick>
                                                    <span className={'sub'}>
                                                        {data.minecraft && s.srv
                                                            ? 'Spillerne skal ikke skrive porten.'
                                                            : 'Spillerne forbinder med adressen og porten.'}
                                                    </span>
                                                </div>
                                                {s.srv && <Tag $tone={'good'}>SRV</Tag>}
                                                <Can action={'allocation.update'}>
                                                    <Btn
                                                        $variant={'danger'}
                                                        $icon
                                                        aria-label={`Slet ${s.address}`}
                                                        disabled={!!busy}
                                                        onClick={() => remove(s.id, s.address)}
                                                    >
                                                        <FontAwesomeIcon icon={faTrashAlt} />
                                                    </Btn>
                                                </Can>
                                            </RowCard>
                                        );
                                    })}
                                </div>
                            )}
                        </SectionCard>

                        <Can action={'allocation.update'}>
                            <SectionCard icon={<FontAwesomeIcon icon={faGlobe} />} title={'Nyt subdomæne'}>
                                {full ? (
                                    <Muted>
                                        Serveren har det højeste antal subdomæner ({data.max}). Slet et for at lave et
                                        nyt.
                                    </Muted>
                                ) : (
                                    <form onSubmit={create}>
                                        <Row>
                                            <Field style={{ flex: '1 1 200px' }}>
                                                <span>Navn</span>
                                                <TextInput
                                                    value={name}
                                                    onChange={(e) => setName(e.currentTarget.value)}
                                                    placeholder={'fx survival'}
                                                    maxLength={32}
                                                    pattern={'[a-zA-Z0-9][a-zA-Z0-9-]{0,30}[a-zA-Z0-9]|[a-zA-Z0-9]'}
                                                    required
                                                />
                                            </Field>
                                            <Field style={{ flex: '1 1 200px' }}>
                                                <span>Domæne</span>
                                                <Select
                                                    value={domain}
                                                    onChange={(e) => setDomain(e.currentTarget.value)}
                                                >
                                                    {data.domains.map((d) => (
                                                        <option key={d} value={d}>
                                                            .{d}
                                                        </option>
                                                    ))}
                                                </Select>
                                            </Field>
                                            <Btn $variant={'primary'} type={'submit'} disabled={!!busy || !name.trim()}>
                                                {busy === 'create' ? 'Opretter…' : 'Opret'}
                                            </Btn>
                                        </Row>
                                        {name.trim() && (
                                            <Muted style={{ marginTop: 10 }}>
                                                Adressen bliver <Mono>{`${name.trim().toLowerCase()}.${domain}`}</Mono>
                                                {data.minecraft ? '' : `:${data.port}`}
                                            </Muted>
                                        )}
                                    </form>
                                )}
                            </SectionCard>
                        </Can>
                    </>
                )}
            </Page>
        </ServerContentBlock>
    );
};
