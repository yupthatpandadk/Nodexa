import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArchive } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import {
    Btn,
    Field,
    Muted,
    Notice,
    Page,
    PageHeader,
    SectionCard,
    TextArea,
    TextInput,
} from '@/components/server/v3ui';
import { AutoBackupSettings, deleteAutoBackups, getAutoBackups, saveAutoBackups } from '@/api/server/nodexa';
import { Check, FlashNotice, Grid, Row, Select, Tag, useFlash, useServerUuid } from './shared';

export default () => {
    const uuid = useServerUuid();
    const [data, setData] = useState<AutoBackupSettings | null>(null);
    const [time, setTime] = useState('04:00');
    const [day, setDay] = useState('*');
    const [ignored, setIgnored] = useState('');
    const [active, setActive] = useState(true);
    const [onlyOnline, setOnlyOnline] = useState(false);
    const { flash, busy, run } = useFlash();

    const apply = (d: AutoBackupSettings) => {
        setData(d);
        if (d.backup) {
            setTime(d.backup.time);
            setDay(d.backup.day);
            setIgnored(d.backup.ignored);
            setActive(d.backup.active);
            setOnlyOnline(d.backup.only_when_online);
        }
    };

    useEffect(() => {
        run('load', () => getAutoBackups(uuid)).then((d) => d && apply(d));
    }, [uuid]);

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        run(
            'save',
            () => saveAutoBackups(uuid, { time, day, ignored, active, only_when_online: onlyOnline }),
            (r) => (r.backup?.next_run_at && active ? `Gemt. Næste backup: ${r.backup.next_run_at}.` : 'Gemt.')
        ).then((d) => d && apply(d));
    };

    const b = data?.backup;

    return (
        <ServerContentBlock title={'Automatisk backup'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faArchive} />}
                    title={'Automatisk backup'}
                    subtitle={
                        'Tag en backup hver dag eller på faste dage. Når pladsen er brugt, erstattes den ældste backup.'
                    }
                >
                    {b?.active && <Tag $tone={'good'}>Slået til</Tag>}
                </PageHeader>
                <FlashNotice flash={flash} />
                {!data ? (
                    <Spinner centered />
                ) : data.limit < 1 ? (
                    <Notice $tone={'warn'}>Din pakke har ingen backups. Opgrader for at få automatiske backups.</Notice>
                ) : (
                    <SectionCard icon={<FontAwesomeIcon icon={faArchive} />} title={'Plan'}>
                        <form onSubmit={save} style={{ display: 'grid', gap: 14 }}>
                            <Grid $min={200}>
                                <Field>
                                    <span>Hvornår</span>
                                    <Select value={day} onChange={(e) => setDay(e.currentTarget.value)}>
                                        {Object.entries(data.days).map(([k, label]) => (
                                            <option key={k} value={k}>
                                                {label}
                                            </option>
                                        ))}
                                    </Select>
                                </Field>
                                <Field>
                                    <span>Tidspunkt (dansk tid)</span>
                                    <TextInput
                                        type={'time'}
                                        value={time}
                                        onChange={(e) => setTime(e.currentTarget.value)}
                                    />
                                </Field>
                            </Grid>
                            <Field>
                                <span>Udelad filer (én pr. linje, valgfri)</span>
                                <TextArea
                                    rows={3}
                                    value={ignored}
                                    placeholder={'fx logs\n*.log\ncache'}
                                    onChange={(e) => setIgnored(e.currentTarget.value)}
                                />
                            </Field>
                            <div style={{ display: 'grid', gap: 2 }}>
                                <Check checked={onlyOnline} onChange={setOnlyOnline}>
                                    Kun når serveren kører
                                </Check>
                                <Check checked={active} onChange={setActive}>
                                    Slået til
                                </Check>
                            </div>
                            {b && (
                                <Muted style={{ margin: 0 }}>
                                    {b.last_run_at ? `Sidst kørt ${b.last_run_at}. ` : ''}
                                    {b.next_run_at && b.active ? `Næste ${b.next_run_at}.` : ''} Du har plads til{' '}
                                    {data.limit} backup{data.limit === 1 ? '' : 's'}.
                                </Muted>
                            )}
                            <Row>
                                <Can action={['schedule.update', 'backup.create']}>
                                    <Btn $variant={'primary'} disabled={!!busy}>
                                        {busy === 'save' ? 'Gemmer…' : 'Gem'}
                                    </Btn>
                                </Can>
                                {b && (
                                    <Can action={'schedule.delete'}>
                                        <Btn
                                            type={'button'}
                                            $variant={'danger'}
                                            disabled={!!busy}
                                            onClick={() =>
                                                window.confirm(
                                                    'Stop de automatiske backups? Dine backups bliver ikke slettet.'
                                                ) &&
                                                run(
                                                    'delete',
                                                    () => deleteAutoBackups(uuid),
                                                    () => 'Automatiske backups er slået fra.'
                                                ).then((d) => d && apply(d))
                                            }
                                        >
                                            Slå fra
                                        </Btn>
                                    </Can>
                                )}
                            </Row>
                        </form>
                    </SectionCard>
                )}
            </Page>
        </ServerContentBlock>
    );
};
