import React, { useEffect, useMemo, useRef, useState } from 'react';
import styled from 'styled-components/macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faSlidersH } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import { Btn, c, Field, Muted, Page, PageHeader, SectionCard, TextInput } from '@/components/server/v3ui';
import { getProperties, PropertiesData, saveProperties, saveServerIcon } from '@/api/server/nodexa';
import { FlashNotice, Grid, Mono, Row, Select, useFlash, useServerUuid } from './shared';
import { ServerContext } from '@/state/server';

const COLORS: Record<string, string> = {
    '0': '#000000',
    '1': '#0000AA',
    '2': '#00AA00',
    '3': '#00AAAA',
    '4': '#AA0000',
    '5': '#AA00AA',
    '6': '#FFAA00',
    '7': '#AAAAAA',
    '8': '#555555',
    '9': '#5555FF',
    a: '#55FF55',
    b: '#55FFFF',
    c: '#FF5555',
    d: '#FF55FF',
    e: '#FFFF55',
    f: '#FFFFFF',
};

/** Render a MOTD with § colour and format codes, like the multiplayer list. */
const Motd = ({ text }: { text: string }) => {
    const parts: React.ReactNode[] = [];
    let style: React.CSSProperties = { color: '#AAAAAA' };
    const lines = text.replace(/\\n/g, '\n').split('\n').slice(0, 2);
    lines.forEach((line, li) => {
        const chunks = line.split(/(§[0-9a-fk-or])/i);
        chunks.forEach((chunk, i) => {
            const m = /^§([0-9a-fk-or])$/i.exec(chunk);
            if (m) {
                const code = m[1].toLowerCase();
                if (COLORS[code]) style = { color: COLORS[code] };
                else if (code === 'l') style = { ...style, fontWeight: 700 };
                else if (code === 'o') style = { ...style, fontStyle: 'italic' };
                else if (code === 'n') style = { ...style, textDecoration: 'underline' };
                else if (code === 'm') style = { ...style, textDecoration: 'line-through' };
                else if (code === 'r') style = { color: '#AAAAAA' };
                return;
            }
            if (chunk)
                parts.push(
                    <span key={`${li}-${i}`} style={style}>
                        {chunk}
                    </span>
                );
        });
        if (li < lines.length - 1) parts.push(<br key={`br-${li}`} />);
    });
    return <>{parts}</>;
};

const Preview = styled.div`
    display: flex;
    gap: 12px;
    align-items: center;
    padding: 10px;
    border-radius: 8px;
    background: #1e1e1e
        url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='8' height='8'%3E%3Crect width='8' height='8' fill='%23262626'/%3E%3Crect width='4' height='4' fill='%23222'/%3E%3C/svg%3E");
    font-family: ui-monospace, Menlo, Consolas, monospace;
    font-size: 14px;
    line-height: 1.35;
    img,
    .ph {
        width: 64px;
        height: 64px;
        flex: none;
        image-rendering: pixelated;
        border-radius: 4px;
        background: #333;
    }
`;

const toIcon = (file: File): Promise<string> =>
    new Promise((resolve, reject) => {
        const img = new Image();
        img.onload = () => {
            const canvas = document.createElement('canvas');
            canvas.width = 64;
            canvas.height = 64;
            const ctx = canvas.getContext('2d')!;
            const side = Math.min(img.width, img.height);
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(img, (img.width - side) / 2, (img.height - side) / 2, side, side, 0, 0, 64, 64);
            URL.revokeObjectURL(img.src);
            resolve(canvas.toDataURL('image/png'));
        };
        img.onerror = () => reject(new Error('Billedet kunne ikke læses.'));
        img.src = URL.createObjectURL(file);
    });

export default () => {
    const uuid = useServerUuid();
    const name = ServerContext.useStoreState((state) => state.server.data!.name);
    const [data, setData] = useState<PropertiesData | null>(null);
    const [values, setValues] = useState<Record<string, string>>({});
    const fileRef = useRef<HTMLInputElement>(null);
    const { flash, setFlash, busy, run } = useFlash();

    const apply = (d: PropertiesData) => {
        setData(d);
        const v: Record<string, string> = {};
        d.fields.forEach((f) => f.value !== null && (v[f.key] = f.value));
        d.other.forEach((o) => (v[o.key] = o.value));
        setValues(v);
    };

    useEffect(() => {
        run('load', () => getProperties(uuid)).then((d) => d && apply(d));
    }, [uuid]);

    const changed = useMemo(() => {
        if (!data) return {};
        const orig: Record<string, string> = {};
        data.fields.forEach((f) => f.value !== null && (orig[f.key] = f.value));
        data.other.forEach((o) => (orig[o.key] = o.value));
        return Object.fromEntries(Object.entries(values).filter(([k, v]) => orig[k] !== v));
    }, [data, values]);

    const set = (key: string, value: string) => setValues((v) => ({ ...v, [key]: value }));

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        run(
            'save',
            () => saveProperties(uuid, changed),
            () => 'Gemt. Genstart serveren for at bruge ændringerne.'
        ).then((d) => d && apply(d));
    };

    const pickIcon = (file?: File) => {
        if (!file) return;
        toIcon(file)
            .then((png) =>
                run(
                    'icon',
                    () => saveServerIcon(uuid, png),
                    () => 'Ikonet er gemt. Det vises efter en genstart.'
                )
            )
            .then((d) => d && apply(d))
            .catch((err) => setFlash({ tone: 'bad', text: err.message }));
    };

    const motd = values.motd ?? '';
    const count = Object.keys(changed).length;

    return (
        <ServerContentBlock title={'server.properties'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faSlidersH} />}
                    title={'Serverindstillinger'}
                    subtitle={'Ret server.properties uden at åbne filen, med forhåndsvisning af MOTD og serverikon.'}
                />
                <FlashNotice flash={flash} />
                {!data ? (
                    busy === 'load' ? (
                        <Spinner centered />
                    ) : null
                ) : (
                    <form onSubmit={save} style={{ display: 'grid', gap: 16 }}>
                        <SectionCard
                            icon={<FontAwesomeIcon icon={faSlidersH} />}
                            title={'Sådan ser den ud i serverlisten'}
                        >
                            <div style={{ display: 'grid', gap: 12 }}>
                                <Preview>
                                    {data.icon ? <img src={data.icon} alt={''} /> : <div className={'ph'} />}
                                    <div style={{ minWidth: 0 }}>
                                        <div style={{ color: '#fff' }}>{name}</div>
                                        <Motd text={motd} />
                                    </div>
                                </Preview>
                                <Field>
                                    <span>MOTD</span>
                                    <TextInput
                                        value={motd}
                                        maxLength={300}
                                        onChange={(e) => set('motd', e.currentTarget.value)}
                                    />
                                </Field>
                                <div style={{ display: 'flex', gap: 4, flexWrap: 'wrap' }}>
                                    {Object.entries(COLORS).map(([code, color]) => (
                                        <button
                                            key={code}
                                            type={'button'}
                                            title={`§${code}`}
                                            onClick={() => set('motd', motd + '§' + code)}
                                            style={{
                                                width: 22,
                                                height: 22,
                                                borderRadius: 4,
                                                background: color,
                                                border: `1px solid ${c.border}`,
                                            }}
                                        />
                                    ))}
                                    {[
                                        ['l', 'B'],
                                        ['o', 'I'],
                                        ['n', 'U'],
                                        ['r', '↺'],
                                    ].map(([code, label]) => (
                                        <button
                                            key={code}
                                            type={'button'}
                                            title={`§${code}`}
                                            onClick={() => set('motd', motd + '§' + code)}
                                            style={{
                                                minWidth: 22,
                                                height: 22,
                                                borderRadius: 4,
                                                color: c.text,
                                                border: `1px solid ${c.border}`,
                                                background: 'transparent',
                                            }}
                                        >
                                            {label}
                                        </button>
                                    ))}
                                    <button
                                        type={'button'}
                                        title={'Ny linje'}
                                        onClick={() => set('motd', motd + '\\n')}
                                        style={{
                                            height: 22,
                                            padding: '0 6px',
                                            borderRadius: 4,
                                            color: c.text,
                                            border: `1px solid ${c.border}`,
                                            background: 'transparent',
                                        }}
                                    >
                                        Ny linje
                                    </button>
                                </div>
                                <Can action={['file.create', 'file.update']}>
                                    <Row>
                                        <input
                                            ref={fileRef}
                                            type={'file'}
                                            accept={'image/*'}
                                            hidden
                                            onChange={(e) => {
                                                pickIcon(e.currentTarget.files?.[0]);
                                                e.currentTarget.value = '';
                                            }}
                                        />
                                        <Btn type={'button'} disabled={!!busy} onClick={() => fileRef.current?.click()}>
                                            {busy === 'icon' ? 'Gemmer…' : 'Upload serverikon'}
                                        </Btn>
                                        {data.icon && (
                                            <Btn
                                                type={'button'}
                                                $variant={'danger'}
                                                disabled={!!busy}
                                                onClick={() =>
                                                    run('icon', () => saveServerIcon(uuid, null)).then(
                                                        (d) => d && apply(d)
                                                    )
                                                }
                                            >
                                                Fjern ikon
                                            </Btn>
                                        )}
                                        <Muted style={{ margin: 0 }}>Billedet beskæres og laves til 64×64 PNG.</Muted>
                                    </Row>
                                </Can>
                            </div>
                        </SectionCard>
                        <SectionCard icon={<FontAwesomeIcon icon={faSlidersH} />} title={'Indstillinger'}>
                            <Grid $min={220}>
                                {data.fields
                                    .filter((f) => f.key !== 'motd' && (f.value !== null || f.type !== 'text'))
                                    .map((f) => (
                                        <Field key={f.key}>
                                            <span>{f.label}</span>
                                            {f.type === 'bool' ? (
                                                <Select
                                                    value={values[f.key] ?? ''}
                                                    onChange={(e) => set(f.key, e.currentTarget.value)}
                                                >
                                                    {values[f.key] === undefined && (
                                                        <option value={''}>(ikke sat)</option>
                                                    )}
                                                    <option value={'true'}>Til</option>
                                                    <option value={'false'}>Fra</option>
                                                </Select>
                                            ) : f.type === 'select' ? (
                                                <Select
                                                    value={values[f.key] ?? ''}
                                                    onChange={(e) => set(f.key, e.currentTarget.value)}
                                                >
                                                    {values[f.key] !== undefined && !f.options?.[values[f.key]] && (
                                                        <option value={values[f.key]}>
                                                            {values[f.key] || '(ikke sat)'}
                                                        </option>
                                                    )}
                                                    {Object.entries(f.options || {}).map(([k, label]) => (
                                                        <option key={k} value={k}>
                                                            {label}
                                                        </option>
                                                    ))}
                                                </Select>
                                            ) : (
                                                <TextInput
                                                    inputMode={f.type === 'number' ? 'numeric' : undefined}
                                                    value={values[f.key] ?? ''}
                                                    onChange={(e) => set(f.key, e.currentTarget.value)}
                                                />
                                            )}
                                        </Field>
                                    ))}
                            </Grid>
                        </SectionCard>
                        {data.other.length > 0 && (
                            <SectionCard icon={<FontAwesomeIcon icon={faSlidersH} />} title={'Andre indstillinger'}>
                                <Grid $min={260}>
                                    {data.other.map((o) => (
                                        <Field key={o.key}>
                                            <span>
                                                <Mono>{o.key}</Mono>
                                            </span>
                                            <TextInput
                                                value={
                                                    o.locked
                                                        ? o.key.includes('password')
                                                            ? '••••••'
                                                            : o.value
                                                        : values[o.key] ?? ''
                                                }
                                                disabled={o.locked}
                                                title={o.locked ? 'Styres af panelet' : undefined}
                                                onChange={(e) => set(o.key, e.currentTarget.value)}
                                            />
                                        </Field>
                                    ))}
                                </Grid>
                            </SectionCard>
                        )}
                        <Can action={'file.update'}>
                            <Row>
                                <Btn $variant={'primary'} disabled={!!busy || count === 0}>
                                    {busy === 'save'
                                        ? 'Gemmer…'
                                        : count
                                        ? `Gem ${count} ændring${count === 1 ? '' : 'er'}`
                                        : 'Ingen ændringer'}
                                </Btn>
                                {count > 0 && (
                                    <Btn type={'button'} onClick={() => apply(data)}>
                                        Fortryd
                                    </Btn>
                                )}
                            </Row>
                        </Can>
                    </form>
                )}
            </Page>
        </ServerContentBlock>
    );
};
