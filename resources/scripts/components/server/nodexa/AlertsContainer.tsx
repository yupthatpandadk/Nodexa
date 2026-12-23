import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faBell } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import { Btn, Field, Muted, Page, PageHeader, SectionCard, TextInput } from '@/components/server/v3ui';
import { AlertSettings, deleteAlerts, getAlerts, saveAlerts, testAlerts } from '@/api/server/nodexa';
import { Check, FlashNotice, Row, Tag, useFlash, useServerUuid } from './shared';

export default () => {
    const uuid = useServerUuid();
    const [data, setData] = useState<AlertSettings | null>(null);
    const [webhook, setWebhook] = useState('');
    const [events, setEvents] = useState<string[]>(['crash', 'offline', 'online', 'memory', 'backup_failed']);
    const { flash, busy, run } = useFlash();

    const apply = (d: AlertSettings) => {
        setData(d);
        if (d.alerts) setEvents(d.alerts.events);
        setWebhook('');
    };

    useEffect(() => {
        run('load', () => getAlerts(uuid)).then((d) => d && apply(d));
    }, [uuid]);

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        run(
            'save',
            () => saveAlerts(uuid, webhook, events),
            () => 'Gemt. Der er sendt en besked til kanalen.'
        ).then((d) => d && apply(d));
    };

    const toggle = (key: string, on: boolean) =>
        setEvents((list) => (on ? [...list, key] : list.filter((k) => k !== key)));

    return (
        <ServerContentBlock title={'Discord-advarsler'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faBell} />}
                    title={'Discord-advarsler'}
                    subtitle={
                        'Få besked i din Discord, når serveren crasher, går ned, kommer op igen eller mangler RAM.'
                    }
                >
                    {data?.alerts && <Tag $tone={'good'}>Slået til</Tag>}
                </PageHeader>
                <FlashNotice flash={flash} />
                {!data ? (
                    <Spinner centered />
                ) : (
                    <SectionCard icon={<FontAwesomeIcon icon={faBell} />} title={'Indstillinger'}>
                        <form onSubmit={save} style={{ display: 'grid', gap: 14 }}>
                            <Field>
                                <span>Discord-webhook</span>
                                <TextInput
                                    type={'url'}
                                    value={webhook}
                                    autoComplete={'off'}
                                    placeholder={
                                        data.alerts
                                            ? 'Gemt · lad stå tom for at beholde'
                                            : 'https://discord.com/api/webhooks/…'
                                    }
                                    onChange={(e) => setWebhook(e.currentTarget.value)}
                                />
                            </Field>
                            <Muted style={{ margin: 0 }}>
                                I Discord: Kanalindstillinger → Integrationer → Webhooks → Ny webhook → Kopiér
                                webhook-URL.
                            </Muted>
                            <div style={{ display: 'grid', gap: 4 }}>
                                {Object.entries(data.events).map(([key, label]) => (
                                    <Check key={key} checked={events.includes(key)} onChange={(on) => toggle(key, on)}>
                                        {label}
                                    </Check>
                                ))}
                            </div>
                            <Muted style={{ margin: 0 }}>
                                Stop og genstart fra panelet og planlagte genstarter giver ikke en advarsel.
                            </Muted>
                            <Row>
                                <Btn $variant={'primary'} disabled={!!busy}>
                                    {busy === 'save' ? 'Gemmer…' : 'Gem'}
                                </Btn>
                                {data.alerts && (
                                    <>
                                        <Btn
                                            type={'button'}
                                            disabled={!!busy}
                                            onClick={() =>
                                                run(
                                                    'test',
                                                    () => testAlerts(uuid),
                                                    (m) => m
                                                )
                                            }
                                        >
                                            Send test
                                        </Btn>
                                        <Btn
                                            type={'button'}
                                            $variant={'danger'}
                                            disabled={!!busy}
                                            onClick={() =>
                                                window.confirm('Slå advarsler fra?') &&
                                                run(
                                                    'delete',
                                                    () => deleteAlerts(uuid),
                                                    () => 'Advarsler er slået fra.'
                                                ).then((d) => d && apply(d))
                                            }
                                        >
                                            Slå fra
                                        </Btn>
                                    </>
                                )}
                            </Row>
                        </form>
                    </SectionCard>
                )}
            </Page>
        </ServerContentBlock>
    );
};
