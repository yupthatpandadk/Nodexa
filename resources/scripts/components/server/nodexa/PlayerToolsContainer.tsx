import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faUserPlus } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Can from '@/components/elements/Can';
import { Btn, Field, Muted, Notice, Page, PageHeader, RowCard, SectionCard, TextInput } from '@/components/server/v3ui';
import getFileContents from '@/api/server/files/getFileContents';
import { sendServerCommand } from '@/api/server/nodexa';
import { FlashNotice, Row, Tag, useFlash, useServerRunning, useServerUuid } from './shared';

type ListKey = 'whitelist' | 'ops' | 'bans';

const LISTS: Record<
    ListKey,
    { title: string; file: string; add: string; remove: string; addLabel: string; empty: string }
> = {
    whitelist: {
        title: 'Whitelist',
        file: 'whitelist.json',
        add: 'whitelist add',
        remove: 'whitelist remove',
        addLabel: 'Tilføj',
        empty: 'Ingen på whitelisten.',
    },
    ops: {
        title: 'Operatører',
        file: 'ops.json',
        add: 'op',
        remove: 'deop',
        addLabel: 'Gør til operatør',
        empty: 'Ingen operatører.',
    },
    bans: {
        title: 'Bans',
        file: 'banned-players.json',
        add: 'ban',
        remove: 'pardon',
        addLabel: 'Ban',
        empty: 'Ingen er bannet.',
    },
};

const NAME = /^[A-Za-z0-9_]{3,16}$/;

interface Entry {
    name: string;
    detail?: string;
}

const readList = async (uuid: string, file: string): Promise<Entry[]> => {
    try {
        const json = JSON.parse(await getFileContents(uuid, '/' + file));
        return Array.isArray(json)
            ? json
                  .filter((e) => e && typeof e.name === 'string')
                  .map((e) => ({
                      name: e.name,
                      detail: e.reason ? `Grund: ${e.reason}` : e.level ? `Niveau ${e.level}` : undefined,
                  }))
            : [];
    } catch {
        return [];
    }
};

export default () => {
    const uuid = useServerUuid();
    const running = useServerRunning();
    const [lists, setLists] = useState<Record<ListKey, Entry[]>>({ whitelist: [], ops: [], bans: [] });
    const [names, setNames] = useState<Record<ListKey, string>>({ whitelist: '', ops: '', bans: '' });
    const [whitelistOn, setWhitelistOn] = useState<boolean | null>(null);
    const { flash, setFlash, busy, run } = useFlash();

    const refresh = async () => {
        const [whitelist, ops, bans] = await Promise.all(
            (Object.keys(LISTS) as ListKey[]).map((k) => readList(uuid, LISTS[k].file))
        );
        setLists({ whitelist, ops, bans });
        try {
            const props = await getFileContents(uuid, '/server.properties');
            const m = props.match(/^white-list\s*=\s*(\w+)/m);
            setWhitelistOn(m ? m[1] === 'true' : null);
        } catch {
            setWhitelistOn(null);
        }
    };

    useEffect(() => {
        refresh();
    }, [uuid]);

    const command = (key: string, cmd: string, ok: string) =>
        run(
            key,
            async () => {
                await sendServerCommand(uuid, cmd);
                // The server writes the file a moment after the command.
                await new Promise((r) => setTimeout(r, 1500));
                await refresh();
            },
            () => ok
        );

    const add = (key: ListKey) => (e: React.FormEvent) => {
        e.preventDefault();
        const name = names[key].trim();
        if (!NAME.test(name)) {
            setFlash({ tone: 'bad', text: 'Et Minecraft-navn er 3–16 tegn: bogstaver, tal og _.' });
            return;
        }
        command(`add:${key}`, `${LISTS[key].add} ${name}`, `${name} er tilføjet.`).then(() =>
            setNames((n) => ({ ...n, [key]: '' }))
        );
    };

    return (
        <ServerContentBlock title={'Spillerværktøjer'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faUserPlus} />}
                    title={'Spillerværktøjer'}
                    subtitle={'Whitelist, operatører og bans uden at skrive kommandoer.'}
                >
                    {whitelistOn !== null && (
                        <Can action={'control.console'}>
                            <Btn
                                disabled={!running || !!busy}
                                onClick={() =>
                                    command(
                                        'wl',
                                        `whitelist ${whitelistOn ? 'off' : 'on'}`,
                                        `Whitelisten er slået ${whitelistOn ? 'fra' : 'til'}.`
                                    )
                                }
                            >
                                Whitelist: {whitelistOn ? 'til' : 'fra'}
                            </Btn>
                        </Can>
                    )}
                </PageHeader>
                {!running && <Notice>Serveren skal køre for at ændre listerne. Du kan stadig se dem.</Notice>}
                <FlashNotice flash={flash} />
                {(Object.keys(LISTS) as ListKey[]).map((key) => (
                    <SectionCard
                        key={key}
                        icon={<FontAwesomeIcon icon={faUserPlus} />}
                        title={LISTS[key].title}
                        subtitle={`${lists[key].length} i ${LISTS[key].file}`}
                    >
                        <div style={{ display: 'grid', gap: 10 }}>
                            <Can action={'control.console'}>
                                <form onSubmit={add(key)}>
                                    <Row>
                                        <Field style={{ flex: '1 1 220px' }}>
                                            <span>Spillernavn</span>
                                            <TextInput
                                                value={names[key]}
                                                onChange={(e) => {
                                                    const v = e.currentTarget.value;
                                                    setNames((n) => ({ ...n, [key]: v }));
                                                }}
                                                placeholder={'fx Notch'}
                                                maxLength={16}
                                            />
                                        </Field>
                                        <Btn
                                            $variant={key === 'bans' ? 'danger' : 'primary'}
                                            type={'submit'}
                                            disabled={!running || !!busy || !names[key].trim()}
                                        >
                                            {LISTS[key].addLabel}
                                        </Btn>
                                    </Row>
                                </form>
                            </Can>
                            {lists[key].length === 0 ? (
                                <Muted>{LISTS[key].empty}</Muted>
                            ) : (
                                lists[key].map((entry) => (
                                    <RowCard key={entry.name}>
                                        <img
                                            src={`https://mc-heads.net/avatar/${encodeURIComponent(entry.name)}/32`}
                                            alt={''}
                                            width={32}
                                            height={32}
                                            style={{ borderRadius: 6 }}
                                            loading={'lazy'}
                                        />
                                        <div className={'grow'}>
                                            <span className={'title'}>{entry.name}</span>
                                            {entry.detail && <span className={'sub'}>{entry.detail}</span>}
                                        </div>
                                        {key === 'ops' && <Tag $tone={'warn'}>OP</Tag>}
                                        <Can action={'control.console'}>
                                            <Btn
                                                disabled={!running || !!busy}
                                                onClick={() =>
                                                    command(
                                                        `rm:${key}:${entry.name}`,
                                                        `${LISTS[key].remove} ${entry.name}`,
                                                        `${entry.name} er fjernet.`
                                                    )
                                                }
                                            >
                                                {key === 'bans' ? 'Ophæv ban' : 'Fjern'}
                                            </Btn>
                                        </Can>
                                    </RowCard>
                                ))
                            )}
                        </div>
                    </SectionCard>
                ))}
            </Page>
        </ServerContentBlock>
    );
};
