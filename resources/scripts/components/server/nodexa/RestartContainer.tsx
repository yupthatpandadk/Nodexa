import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faClock } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import { Btn, Field, Muted, Page, PageHeader, SectionCard, TextInput } from '@/components/server/v3ui';
import { deleteRestart, getRestart, RestartSettings, saveRestart } from '@/api/server/nodexa';
import { FlashNotice, Grid, Row, Tag, useFlash, useServerUuid } from './shared';

export default () => {
    const uuid = useServerUuid();
    const [loaded, setLoaded] = useState(false);
    const [current, setCurrent] = useState<RestartSettings | null>(null);
    const [options, setOptions] = useState<number[]>([15, 10, 5, 1]);
    const [time, setTime] = useState('05:00');
    const [warnings, setWarnings] = useState<number[]>([10, 5, 1]);
    const [command, setCommand] = useState('say');
    const [message, setMessage] = useState('Serveren genstarter om {minutter} min.');
    const [active, setActive] = useState(true);
    const { flash, busy, run } = useFlash();

    const apply = (r: RestartSettings | null) => {
        setCurrent(r);
        if (r) {
            setTime(r.time);
            setWarnings(r.warnings);
            setCommand(r.command);
            setMessage(r.message);
            setActive(r.active);
        }
    };

    useEffect(() => {
        run('load', () => getRestart(uuid)).then((d) => {
            if (d) {
                setOptions(d.warnings);
                setMessage(d.default_message);
                apply(d.restart);
            }
            setLoaded(true);
        });
    }, [uuid]);

    const toggle = (m: number) => setWarnings((w) => (w.includes(m) ? w.filter((x) => x !== m) : [...w, m]));

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        run(
            'save',
            () => saveRestart(uuid, { time, warnings, command, message, active }),
            () => (active ? `Serveren genstarter hver dag kl. ${time}.` : 'Gemt, men slået fra.')
        ).then((r) => r !== undefined && apply(r));
    };

    const remove = () => {
        if (!window.confirm('Fjern den daglige genstart?')) return;
        run(
            'delete',
            () => deleteRestart(uuid),
            () => 'Den daglige genstart er fjernet.'
        ).then(() => setCurrent(null));
    };

    const example = message.replace('{minutter}', String([...warnings].sort((a, b) => b - a)[0] || 5));

    return (
        <ServerContentBlock title={'Genstarter'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faClock} />}
                    title={'Planlagte genstarter'}
                    subtitle={'Genstart serveren hver dag på samme tid, med en advarsel til spillerne først.'}
                >
                    {current && (
                        <Tag $tone={current.active ? 'good' : 'mute'}>
                            {current.active ? `Næste: ${current.next_run_at || current.time}` : 'Slået fra'}
                        </Tag>
                    )}
                </PageHeader>
                <FlashNotice flash={flash} />
                {!loaded ? (
                    <Spinner centered />
                ) : (
                    <SectionCard
                        icon={<FontAwesomeIcon icon={faClock} />}
                        title={'Daglig genstart'}
                        subtitle={'Dansk tid'}
                    >
                        <form onSubmit={save} style={{ display: 'grid', gap: 16 }}>
                            <Grid $min={200}>
                                <Field>
                                    <span>Tidspunkt</span>
                                    <TextInput
                                        type={'time'}
                                        value={time}
                                        onChange={(e) => setTime(e.currentTarget.value)}
                                        required
                                    />
                                </Field>
                                <Field>
                                    <span>Kommando til beskeden</span>
                                    <TextInput
                                        value={command}
                                        onChange={(e) => setCommand(e.currentTarget.value)}
                                        maxLength={40}
                                    />
                                </Field>
                            </Grid>
                            <Field>
                                <span>Advarsler før genstart</span>
                                <Row>
                                    {options.map((m) => (
                                        <label
                                            key={m}
                                            style={{
                                                display: 'flex',
                                                gap: 6,
                                                alignItems: 'center',
                                                minHeight: 40,
                                                cursor: 'pointer',
                                            }}
                                        >
                                            <input
                                                type={'checkbox'}
                                                checked={warnings.includes(m)}
                                                onChange={() => toggle(m)}
                                            />
                                            {m} min.
                                        </label>
                                    ))}
                                </Row>
                            </Field>
                            <Field>
                                <span>Besked</span>
                                <TextInput
                                    value={message}
                                    onChange={(e) => setMessage(e.currentTarget.value)}
                                    maxLength={200}
                                />
                            </Field>
                            {warnings.length > 0 && (
                                <Muted>
                                    Spillerne ser fx: <i>{example}</i>
                                </Muted>
                            )}
                            <label style={{ display: 'flex', gap: 8, alignItems: 'center', cursor: 'pointer' }}>
                                <input
                                    type={'checkbox'}
                                    checked={active}
                                    onChange={(e) => setActive(e.currentTarget.checked)}
                                />
                                Slået til
                            </label>
                            <Muted>
                                Genstarten kører kun, når serveren er tændt. Den ligger også under Planlægning, hvor du
                                kan se den.
                            </Muted>
                            <Can action={['schedule.create', 'schedule.update']} matchAny>
                                <Row>
                                    <Btn $variant={'primary'} type={'submit'} disabled={!!busy}>
                                        {busy === 'save' ? 'Gemmer…' : 'Gem'}
                                    </Btn>
                                    {current && (
                                        <Btn type={'button'} $variant={'danger'} disabled={!!busy} onClick={remove}>
                                            Fjern
                                        </Btn>
                                    )}
                                </Row>
                            </Can>
                        </form>
                    </SectionCard>
                )}
            </Page>
        </ServerContentBlock>
    );
};
