import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faSlidersH } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import { Btn, Field, Muted, Notice, Page, PageHeader, SectionCard, TextInput } from '@/components/server/v3ui';
import { FiveMConfig, getFiveMConfig, saveFiveMConfig } from '@/api/server/nodexa';
import { FlashNotice, Grid, Select, useFlash, useServerUuid } from './shared';

const HELP: Record<string, string> = {
    sv_licenseKey: 'Lav en gratis nøgle på portal.cfx.re.',
    sv_maxclients: '1–48 uden OneSync, op til 2048 med.',
    tags: 'Kommasepareret, fx roleplay, danish',
    locale: 'fx da-DK',
    sv_enforceGameBuild: 'fx 3095. Tom = standard.',
};

export default () => {
    const uuid = useServerUuid();
    const [cfg, setCfg] = useState<FiveMConfig | null>(null);
    const [values, setValues] = useState<Record<string, string>>({});
    const { flash, busy, run } = useFlash();

    const apply = (c: FiveMConfig) => {
        setCfg(c);
        setValues(Object.fromEntries(Object.entries(c.values).map(([k, v]) => [k, v ?? ''])));
    };

    useEffect(() => {
        run('load', () => getFiveMConfig(uuid)).then((c) => c && apply(c));
    }, [uuid]);

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        run(
            'save',
            () => saveFiveMConfig(uuid, values),
            () => 'server.cfg er gemt. Genstart serveren.'
        ).then((c) => c && apply(c));
    };

    const set = (key: string, value: string) => setValues((v) => ({ ...v, [key]: value }));

    return (
        <ServerContentBlock title={'server.cfg'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faSlidersH} />}
                    title={'server.cfg'}
                    subtitle={
                        cfg
                            ? `De vigtigste indstillinger i ${cfg.path}. Resten kan du rette i File Manager.`
                            : undefined
                    }
                />
                <FlashNotice flash={flash} />
                {!cfg ? (
                    busy === 'load' ? (
                        <Spinner centered />
                    ) : null
                ) : (
                    <>
                        {cfg.problems.length > 0 && (
                            <div style={{ display: 'grid', gap: 8 }}>
                                {cfg.problems.map((p, i) => (
                                    <Notice key={i} $tone={p.level === 'bad' ? 'bad' : 'warn'}>
                                        {p.text}
                                    </Notice>
                                ))}
                            </div>
                        )}
                        <SectionCard icon={<FontAwesomeIcon icon={faSlidersH} />} title={'Indstillinger'}>
                            <form onSubmit={save} style={{ display: 'grid', gap: 16 }}>
                                <Grid $min={240}>
                                    {Object.entries(cfg.labels).map(([key, label]) => (
                                        <Field key={key}>
                                            <span>{label}</span>
                                            {key === 'onesync' ? (
                                                <Select
                                                    value={values[key] || ''}
                                                    onChange={(e) => set(key, e.currentTarget.value)}
                                                >
                                                    <option value={''}>Ikke sat</option>
                                                    <option value={'on'}>on</option>
                                                    <option value={'legacy'}>legacy</option>
                                                    <option value={'off'}>off</option>
                                                </Select>
                                            ) : (
                                                <TextInput
                                                    value={values[key] || ''}
                                                    onChange={(e) => set(key, e.currentTarget.value)}
                                                    type={
                                                        key === 'sv_licenseKey' || key === 'steam_webApiKey'
                                                            ? 'password'
                                                            : key === 'sv_maxclients'
                                                            ? 'number'
                                                            : 'text'
                                                    }
                                                    autoComplete={'off'}
                                                    maxLength={300}
                                                />
                                            )}
                                            {cfg.startup[key] ? (
                                                <Muted style={{ fontSize: 12 }}>
                                                    Startindstillingen {cfg.startup[key]} bestemmer den. Ret den under
                                                    Opstart.
                                                </Muted>
                                            ) : (
                                                HELP[key] && <Muted style={{ fontSize: 12 }}>{HELP[key]}</Muted>
                                            )}
                                        </Field>
                                    ))}
                                </Grid>
                                <Can action={'file.update'}>
                                    <div>
                                        <Btn $variant={'primary'} type={'submit'} disabled={!!busy}>
                                            {busy === 'save' ? 'Gemmer…' : 'Gem server.cfg'}
                                        </Btn>
                                    </div>
                                </Can>
                            </form>
                        </SectionCard>
                    </>
                )}
            </Page>
        </ServerContentBlock>
    );
};
