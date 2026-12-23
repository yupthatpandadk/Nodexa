import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faBroom } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import { Btn, Field, Muted, Notice, Page, PageHeader, SectionCard, TextInput } from '@/components/server/v3ui';
import { deleteWipes, getWipes, saveWipes, wipeNow, WipeSettings } from '@/api/server/nodexa';
import { Check, FlashNotice, Grid, Row, Select, Tag, useFlash, useServerUuid } from './shared';

export default () => {
    const uuid = useServerUuid();
    const [data, setData] = useState<WipeSettings | null>(null);
    const [mode, setMode] = useState('weekly');
    const [weekday, setWeekday] = useState(4);
    const [time, setTime] = useState('20:00');
    const [blueprints, setBlueprints] = useState(false);
    const [newSeed, setNewSeed] = useState(true);
    const [enabled, setEnabled] = useState(true);
    const { flash, busy, run } = useFlash();

    const apply = (d: WipeSettings) => {
        setData(d);
        if (d.wipe) {
            setMode(d.wipe.mode);
            setWeekday(d.wipe.weekday);
            setTime(d.wipe.time);
            setBlueprints(d.wipe.blueprints);
            setNewSeed(d.wipe.new_seed);
            setEnabled(d.wipe.enabled);
        }
    };

    useEffect(() => {
        run('load', () => getWipes(uuid)).then((d) => d && apply(d));
    }, [uuid]);

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        run(
            'save',
            () => saveWipes(uuid, { mode, weekday, time, blueprints, new_seed: newSeed, enabled }),
            (r) => (r.wipe?.next_at && enabled ? `Gemt. Næste wipe: ${r.wipe.next_at}.` : 'Gemt.')
        ).then((d) => d && apply(d));
    };

    const now = () => {
        if (
            !window.confirm(
                `Wipe serveren nu? Kortet${blueprints ? ' og alle blueprints' : ''} slettes, og serveren genstarter.`
            )
        )
            return;
        run(
            'now',
            () => wipeNow(uuid, blueprints, newSeed),
            (r) => r.message
        ).then((d) => d && apply(d));
    };

    const w = data?.wipe;

    return (
        <ServerContentBlock title={'Wipes'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faBroom} />}
                    title={'Wipe-planlægger'}
                    subtitle={
                        'Wipe kortet automatisk hver uge, hver anden uge eller ved force wipe, med nyt seed og valgfri blueprint-wipe.'
                    }
                >
                    {w?.enabled && w.next_at && <Tag $tone={'good'}>Næste: {w.next_at}</Tag>}
                </PageHeader>
                <FlashNotice flash={flash} />
                {!data ? (
                    <Spinner centered />
                ) : (
                    <>
                        {w?.state === 'stopping' && <Notice $tone={'accent'}>Et wipe kører lige nu…</Notice>}
                        {w?.last_at && (
                            <Notice $tone={w.last_result?.startsWith('Fejlede') ? 'bad' : 'mute'}>
                                Sidste wipe {w.last_at}: {w.last_result}
                            </Notice>
                        )}
                        <SectionCard icon={<FontAwesomeIcon icon={faBroom} />} title={'Plan'}>
                            <form onSubmit={save} style={{ display: 'grid', gap: 14 }}>
                                <Grid $min={200}>
                                    <Field>
                                        <span>Hvor tit</span>
                                        <Select value={mode} onChange={(e) => setMode(e.currentTarget.value)}>
                                            {Object.entries(data.modes).map(([k, label]) => (
                                                <option key={k} value={k}>
                                                    {label}
                                                </option>
                                            ))}
                                        </Select>
                                    </Field>
                                    {mode !== 'force' && (
                                        <Field>
                                            <span>Dag</span>
                                            <Select
                                                value={weekday}
                                                onChange={(e) => setWeekday(Number(e.currentTarget.value))}
                                            >
                                                {Object.entries(data.days).map(([k, label]) => (
                                                    <option key={k} value={k}>
                                                        {label}
                                                    </option>
                                                ))}
                                            </Select>
                                        </Field>
                                    )}
                                    <Field>
                                        <span>Tidspunkt (dansk tid)</span>
                                        <TextInput
                                            type={'time'}
                                            value={time}
                                            onChange={(e) => setTime(e.currentTarget.value)}
                                        />
                                    </Field>
                                </Grid>
                                {mode === 'force' && (
                                    <Muted style={{ margin: 0 }}>
                                        Facepunch udgiver force wipe første torsdag i måneden kl. 20:00 dansk tid. Vælg
                                        et tidspunkt lidt efter, så serveren har hentet opdateringen.
                                    </Muted>
                                )}
                                <div style={{ display: 'grid', gap: 2 }}>
                                    <Check checked={newSeed} onChange={setNewSeed}>
                                        Nyt tilfældigt seed (nyt kort)
                                    </Check>
                                    <Check checked={blueprints} onChange={setBlueprints}>
                                        Wipe også blueprints
                                    </Check>
                                    <Check checked={enabled} onChange={setEnabled}>
                                        Slået til
                                    </Check>
                                </div>
                                <Row>
                                    <Can action={'schedule.update'}>
                                        <Btn $variant={'primary'} disabled={!!busy}>
                                            {busy === 'save' ? 'Gemmer…' : 'Gem plan'}
                                        </Btn>
                                    </Can>
                                    <Can action={['control.stop', 'control.start', 'file.delete']}>
                                        <Btn
                                            type={'button'}
                                            $variant={'danger'}
                                            disabled={!!busy || w?.state === 'stopping'}
                                            onClick={now}
                                        >
                                            {busy === 'now' ? 'Starter…' : 'Wipe nu'}
                                        </Btn>
                                    </Can>
                                    {w && (
                                        <Can action={'schedule.delete'}>
                                            <Btn
                                                type={'button'}
                                                disabled={!!busy}
                                                onClick={() =>
                                                    window.confirm('Fjern wipe-planen?') &&
                                                    run(
                                                        'delete',
                                                        () => deleteWipes(uuid),
                                                        () => 'Planen er fjernet.'
                                                    ).then((d) => d && apply(d))
                                                }
                                            >
                                                Fjern plan
                                            </Btn>
                                        </Can>
                                    )}
                                </Row>
                                <Muted style={{ margin: 0 }}>
                                    Serveren får en besked i chatten, stopper, kort- og save-filerne slettes, og den
                                    starter igen. Nyt seed kræver, at WORLD_SEED kan ændres under Opstart.
                                </Muted>
                            </form>
                        </SectionCard>
                    </>
                )}
            </Page>
        </ServerContentBlock>
    );
};
