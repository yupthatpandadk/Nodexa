import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faGlobe, faTrashAlt } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import CopyOnClick from '@/components/elements/CopyOnClick';
import Can from '@/components/elements/Can';
import { Btn, Field, Muted, Notice, Page, PageHeader, RowCard, SectionCard, TextInput } from '@/components/server/v3ui';
import {
    addCustomDomain,
    createSubdomain,
    deleteSubdomain,
    getSubdomains,
    Subdomain,
    SubdomainOverview,
    verifyCustomDomain,
} from '@/api/server/nodexa';
import { FlashNotice, Mono, Row, Tag, useFlash, useServerUuid } from './shared';

const clean = (v: string) =>
    v
        .toLowerCase()
        .replace(/[^a-z0-9-]/g, '-')
        .replace(/-+/g, '-')
        .slice(0, 32);

const cell = { padding: '6px 8px' };

export default () => {
    const uuid = useServerUuid();
    const [data, setData] = useState<SubdomainOverview | null>(null);
    const [mode, setMode] = useState<'ours' | 'own'>('ours');
    const [name, setName] = useState('');
    const [domain, setDomain] = useState('');
    const [host, setHost] = useState('');
    const { flash, setFlash, busy, run } = useFlash();

    useEffect(() => {
        run('load', () => getSubdomains(uuid)).then((d) => {
            if (d) {
                setData(d);
                setDomain(d.domains[0] || '');
                setName(d.suggestion || '');
                if (!d.configured) setMode('own');
            }
        });
    }, [uuid]);

    const nameOk = /^[a-z0-9]([a-z0-9-]{0,30}[a-z0-9])?$/.test(name);

    const create = (e: React.FormEvent) => {
        e.preventDefault();
        run(
            'create',
            () => createSubdomain(uuid, name, domain),
            () => `${name}.${domain} er oprettet. Det kan tage et par minutter, før det virker.`
        ).then((d) => {
            if (d) {
                setData(d);
                setName('');
            }
        });
    };

    const addOwn = (e: React.FormEvent) => {
        e.preventDefault();
        run(
            'own',
            () => addCustomDomain(uuid, host),
            () => 'Domænet er tilføjet. Lav DNS-posterne herunder hos din domæneudbyder, og klik Tjek.'
        ).then((d) => {
            if (d) {
                setData(d);
                setHost('');
            }
        });
    };

    const verify = (s: Subdomain) =>
        run(`verify:${s.id}`, () => verifyCustomDomain(uuid, s.id)).then((d) => {
            if (d) {
                setData(d);
                setFlash(
                    d.problem
                        ? { tone: 'warn', text: d.problem }
                        : { tone: 'good', text: `${s.address} peger på serveren.` }
                );
            }
        });

    const remove = (s: Subdomain) => {
        if (!window.confirm(`Fjern ${s.address}? Spillere kan ikke længere bruge adressen.`)) return;
        run(
            'delete',
            () => deleteSubdomain(uuid, s.id),
            () => `${s.address} er fjernet.`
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
                ) : (
                    <>
                        {data.subdomains.length > 0 && (
                            <SectionCard icon={<FontAwesomeIcon icon={faGlobe} />} title={'Dine adresser'}>
                                <div style={{ display: 'grid', gap: 10 }}>
                                    {data.subdomains.map((s) => {
                                        const connect = data.minecraft && s.srv ? s.address : `${s.address}:${s.port}`;
                                        return (
                                            <div key={s.id} style={{ display: 'grid', gap: 8 }}>
                                                <RowCard>
                                                    <div className={'grow'}>
                                                        <CopyOnClick text={connect}>
                                                            <Mono title={'Kopiér'}>{connect}</Mono>
                                                        </CopyOnClick>
                                                        <span className={'sub'}>
                                                            {s.custom && !s.verified
                                                                ? 'Venter på dine DNS-poster.'
                                                                : data.minecraft && s.srv
                                                                ? 'Spillerne skal ikke skrive porten.'
                                                                : 'Spillerne forbinder med adressen og porten.'}
                                                        </span>
                                                    </div>
                                                    {s.custom ? (
                                                        <Tag $tone={s.verified ? 'good' : 'warn'}>
                                                            {s.verified ? 'Eget domæne' : 'Ikke klar'}
                                                        </Tag>
                                                    ) : (
                                                        s.srv && <Tag $tone={'good'}>SRV</Tag>
                                                    )}
                                                    {s.custom && (
                                                        <Btn disabled={!!busy} onClick={() => verify(s)}>
                                                            {busy === `verify:${s.id}` ? 'Tjekker…' : 'Tjek'}
                                                        </Btn>
                                                    )}
                                                    <Can action={'allocation.update'}>
                                                        <Btn
                                                            $variant={'danger'}
                                                            $icon
                                                            aria-label={`Fjern ${s.address}`}
                                                            disabled={!!busy}
                                                            onClick={() => remove(s)}
                                                        >
                                                            <FontAwesomeIcon icon={faTrashAlt} />
                                                        </Btn>
                                                    </Can>
                                                </RowCard>
                                                {s.custom && !s.verified && (
                                                    <div style={{ overflowX: 'auto' }}>
                                                        <table
                                                            style={{
                                                                width: '100%',
                                                                fontSize: 13,
                                                                borderCollapse: 'collapse',
                                                            }}
                                                        >
                                                            <thead>
                                                                <tr style={{ textAlign: 'left', opacity: 0.7 }}>
                                                                    <th style={cell}>Type</th>
                                                                    <th style={cell}>Navn</th>
                                                                    <th style={cell}>Værdi</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                {s.records.map((r) => (
                                                                    <tr key={r.type + r.name}>
                                                                        <td style={cell}>{r.type}</td>
                                                                        <td style={cell}>
                                                                            <CopyOnClick text={r.name}>
                                                                                <Mono>{r.name}</Mono>
                                                                            </CopyOnClick>
                                                                        </td>
                                                                        <td style={cell}>
                                                                            <CopyOnClick text={r.value}>
                                                                                <Mono>{r.value}</Mono>
                                                                            </CopyOnClick>
                                                                        </td>
                                                                    </tr>
                                                                ))}
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            </SectionCard>
                        )}

                        <Can action={'allocation.update'}>
                            <SectionCard icon={<FontAwesomeIcon icon={faGlobe} />} title={'Ny adresse'}>
                                {full ? (
                                    <Muted>
                                        Serveren har det højeste antal adresser ({data.max}). Fjern en for at lave en
                                        ny.
                                    </Muted>
                                ) : (
                                    <div style={{ display: 'grid', gap: 14 }}>
                                        <Row>
                                            {data.configured && (
                                                <Btn
                                                    $variant={mode === 'ours' ? 'primary' : 'soft'}
                                                    onClick={() => setMode('ours')}
                                                >
                                                    Vores domæner
                                                </Btn>
                                            )}
                                            <Btn
                                                $variant={mode === 'own' ? 'primary' : 'soft'}
                                                onClick={() => setMode('own')}
                                            >
                                                Eget domæne
                                            </Btn>
                                        </Row>

                                        {mode === 'ours' && data.configured ? (
                                            <form onSubmit={create} style={{ display: 'grid', gap: 12 }}>
                                                <Field>
                                                    <span>Vælg dit navn</span>
                                                    <TextInput
                                                        value={name}
                                                        onChange={(e) => setName(clean(e.currentTarget.value))}
                                                        placeholder={'fx survival'}
                                                        maxLength={32}
                                                        required
                                                    />
                                                </Field>
                                                <Field as={'div'}>
                                                    <span>Vælg domæne</span>
                                                    <div style={{ display: 'grid', gap: 4 }}>
                                                        {data.domains.map((d) => (
                                                            <label
                                                                key={d}
                                                                style={{
                                                                    display: 'flex',
                                                                    gap: 10,
                                                                    alignItems: 'center',
                                                                    minHeight: 40,
                                                                    cursor: 'pointer',
                                                                }}
                                                            >
                                                                <input
                                                                    type={'radio'}
                                                                    name={'domain'}
                                                                    checked={domain === d}
                                                                    onChange={() => setDomain(d)}
                                                                />
                                                                <Mono>
                                                                    <b>{name || 'navn'}</b>.{d}
                                                                </Mono>
                                                            </label>
                                                        ))}
                                                    </div>
                                                </Field>
                                                <div>
                                                    <Btn
                                                        $variant={'primary'}
                                                        type={'submit'}
                                                        disabled={!!busy || !nameOk}
                                                    >
                                                        {busy === 'create'
                                                            ? 'Opretter…'
                                                            : `Opret ${name || 'navn'}.${domain}`}
                                                    </Btn>
                                                </div>
                                                {name && !nameOk && (
                                                    <Muted>Navnet må ikke starte eller slutte med en bindestreg.</Muted>
                                                )}
                                            </form>
                                        ) : (
                                            <form onSubmit={addOwn} style={{ display: 'grid', gap: 12 }}>
                                                <Muted>
                                                    Har du dit eget domæne, kan det pege på serveren. Du laver
                                                    DNS-posterne selv hos din domæneudbyder, og vi viser dig hvilke.
                                                </Muted>
                                                <Row>
                                                    <Field style={{ flex: '1 1 260px' }}>
                                                        <span>Dit domæne</span>
                                                        <TextInput
                                                            value={host}
                                                            onChange={(e) =>
                                                                setHost(e.currentTarget.value.trim().toLowerCase())
                                                            }
                                                            placeholder={'fx play.mitdomæne.dk'}
                                                            maxLength={190}
                                                            required
                                                        />
                                                    </Field>
                                                    <Btn
                                                        $variant={'primary'}
                                                        type={'submit'}
                                                        disabled={!!busy || !host}
                                                    >
                                                        {busy === 'own' ? 'Tilføjer…' : 'Tilføj'}
                                                    </Btn>
                                                </Row>
                                            </form>
                                        )}
                                        {!data.configured && (
                                            <Notice>
                                                Vores egne domæner er ikke sat op endnu, men du kan bruge dit eget.
                                            </Notice>
                                        )}
                                    </div>
                                )}
                            </SectionCard>
                        </Can>
                    </>
                )}
            </Page>
        </ServerContentBlock>
    );
};
