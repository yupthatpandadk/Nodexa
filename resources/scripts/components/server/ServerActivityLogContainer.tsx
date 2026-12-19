import React, { useEffect, useMemo, useState } from 'react';
import styled from 'styled-components/macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { IconDefinition } from '@fortawesome/fontawesome-svg-core';
import {
    faArchive,
    faCalendarAlt,
    faChevronDown,
    faCog,
    faDatabase,
    faEye,
    faEyeSlash,
    faFileAlt,
    faHistory,
    faKey,
    faNetworkWired,
    faPowerOff,
    faServer,
    faTerminal,
    faUsers,
} from '@fortawesome/free-solid-svg-icons';
import { format, isToday, isYesterday } from 'date-fns';
import { da } from 'date-fns/locale';
import { useActivityLogs } from '@/api/server/activity';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import { useFlashKey } from '@/plugins/useFlash';
import FlashMessageRender from '@/components/FlashMessageRender';
import Spinner from '@/components/elements/Spinner';
import PaginationFooter from '@/components/elements/table/PaginationFooter';
import { ActivityLogFilters } from '@/api/account/activity';
import useLocationHash from '@/plugins/useLocationHash';
import Translate from '@/components/elements/Translate';
import Tooltip from '@/components/elements/tooltip/Tooltip';
import Avatar from '@/components/Avatar';
import ActivityLogMetaButton from '@/components/elements/activity/ActivityLogMetaButton';
import { wrapProperties } from '@/components/elements/activity/ActivityLogEntry';
import { ActivityLog } from '@definitions/user';
import { Btn, c, Card, Empty, IconBadge, Page, PageHeader, Tone } from '@/components/server/v3ui';

/* ------------------------------------------------------------------ categories */

interface Category {
    key: string;
    label: string;
    prefix: string;
    icon: IconDefinition;
    tone: Tone;
}

const CATEGORIES: Category[] = [
    { key: 'power', label: 'Strøm', prefix: 'server:power', icon: faPowerOff, tone: 'good' },
    { key: 'console', label: 'Konsol', prefix: 'server:console', icon: faTerminal, tone: 'accent' },
    { key: 'file', label: 'Filer', prefix: 'server:file', icon: faFileAlt, tone: 'accent' },
    { key: 'sftp', label: 'SFTP', prefix: 'server:sftp', icon: faKey, tone: 'accent' },
    { key: 'backup', label: 'Backups', prefix: 'server:backup', icon: faArchive, tone: 'warn' },
    { key: 'database', label: 'Databaser', prefix: 'server:database', icon: faDatabase, tone: 'accent' },
    { key: 'schedule', label: 'Planlægning', prefix: 'server:schedule', icon: faCalendarAlt, tone: 'accent' },
    { key: 'allocation', label: 'Netværk', prefix: 'server:allocation', icon: faNetworkWired, tone: 'accent' },
    { key: 'subuser', label: 'Brugere', prefix: 'server:subuser', icon: faUsers, tone: 'accent' },
    { key: 'settings', label: 'Indstillinger', prefix: 'server:settings', icon: faCog, tone: 'mute' },
];

const categoryOf = (event: string): Category => {
    if (event.startsWith('server:task')) return CATEGORIES.find((x) => x.key === 'schedule')!;
    if (event.startsWith('server:startup') || event === 'server:reinstall')
        return CATEGORIES.find((x) => x.key === 'settings')!;
    if (event === 'server:power.stop' || event === 'server:power.kill') return { ...CATEGORIES[0], tone: 'bad' };
    if (event.endsWith('.delete') || event.includes('.delete_')) {
        const base = CATEGORIES.find((x) => event.startsWith(x.prefix));
        return base ? { ...base, tone: 'bad' } : { key: 'other', label: '', prefix: '', icon: faServer, tone: 'bad' };
    }
    return (
        CATEGORIES.find((x) => event.startsWith(x.prefix)) || {
            key: 'other',
            label: 'Andet',
            prefix: '',
            icon: faServer,
            tone: 'mute',
        }
    );
};

/* ------------------------------------------------------------------ helpers */

const maskIp = (ip: string) =>
    ip.includes(':') ? ip.split(':').slice(0, 2).join(':') + ':••••' : ip.split('.').slice(0, 2).join('.') + '.•••.•••';

const dayLabel = (date: Date) =>
    isToday(date) ? 'I dag' : isYesterday(date) ? 'I går' : format(date, 'EEEE d. MMMM', { locale: da });

/** Collapses runs of the same event by the same person into one row. */
const collapse = (items: ActivityLog[]): ActivityLog[][] =>
    items.reduce<ActivityLog[][]>((runs, item) => {
        const last = runs[runs.length - 1];
        const head = last?.[0];
        if (
            head &&
            head.event === item.event &&
            head.relationships.actor?.uuid === item.relationships.actor?.uuid &&
            dayLabel(head.timestamp) === dayLabel(item.timestamp)
        ) {
            last.push(item);
        } else {
            runs.push([item]);
        }
        return runs;
    }, []);

const readShowIps = () => {
    try {
        return window.localStorage.getItem('nodexa:activity:ips') === '1';
    } catch {
        return false;
    }
};

/* ------------------------------------------------------------------ styles */

const Toolbar = styled.div`
    display: flex;
    gap: 8px;
    overflow-x: auto;
    padding-bottom: 2px;
    scrollbar-width: none;

    &::-webkit-scrollbar {
        display: none;
    }
`;

const Chip = styled.button<{ $active: boolean }>`
    flex: none;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    height: 34px;
    padding: 0 13px;
    border-radius: 999px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
    transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    color: ${({ $active }) => ($active ? c.onAccent : c.muted)};
    background: ${({ $active }) => ($active ? c.accent : c.card)};
    border: 1px solid ${({ $active }) => ($active ? c.accent : c.border)};

    &:hover {
        color: ${({ $active }) => ($active ? c.onAccent : c.text)};
    }

    & svg {
        font-size: 11px;
    }
`;

const Day = styled.div`
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px 18px 8px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: ${c.dim};

    &::after {
        content: '';
        flex: 1;
        height: 1px;
        background: ${c.border};
    }
`;

const Row = styled.div`
    display: flex;
    gap: 14px;
    padding: 12px 18px;
    transition: background 0.12s ease;

    &:hover {
        background: color-mix(in srgb, #ffffff 2.5%, transparent);
    }

    & .main {
        flex: 1;
        min-width: 0;
    }

    & .text {
        margin: 0;
        font-size: 14px;
        line-height: 1.45;
        color: #d4d4d8;
        word-break: break-word;
    }

    & .text strong {
        color: ${c.text};
        font-weight: 600;
        word-break: break-all;
    }

    & .meta {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 4px 10px;
        margin-top: 5px;
        font-size: 12px;
        color: ${c.dim};
    }

    & .who {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        color: ${c.muted};
        font-weight: 600;
    }

    & .who span.av {
        width: 16px;
        height: 16px;
        border-radius: 5px;
        overflow: hidden;
        display: inline-block;
    }

    & .tag {
        padding: 1px 7px;
        border-radius: 6px;
        font-size: 11px;
        font-weight: 600;
        color: ${c.muted};
        background: ${c.bg};
        border: 1px solid ${c.border};
    }

    & .time {
        flex: none;
        align-self: flex-start;
        margin-top: 2px;
        font-size: 12px;
        font-variant-numeric: tabular-nums;
        color: ${c.dim};
    }

    & .more {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 0;
        border: 0;
        background: none;
        color: ${c.accent};
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
    }

    & .sub {
        margin: 8px 0 0;
        padding: 0 0 0 12px;
        list-style: none;
        border-left: 2px solid ${c.border};
        display: grid;
        gap: 6px;
        font-size: 13px;
        color: ${c.muted};
    }

    & .sub strong {
        color: #d4d4d8;
        font-weight: 600;
        word-break: break-all;
    }
`;

/* ------------------------------------------------------------------ entry */

const Entry = ({ run, showIps }: { run: ActivityLog[]; showIps: boolean }) => {
    const [open, setOpen] = useState(false);
    const activity = run[0];
    const actor = activity.relationships.actor;
    const category = categoryOf(activity.event);
    const via = activity.isApi ? 'API' : activity.event.startsWith('server:sftp.') ? 'SFTP' : null;

    return (
        <Row>
            <Tooltip placement={'top'} content={activity.event}>
                <IconBadge $tone={category.tone} $size={36}>
                    <FontAwesomeIcon icon={category.icon} />
                </IconBadge>
            </Tooltip>
            <div className={'main'}>
                <p className={'text'}>
                    <Translate
                        ns={'activity'}
                        values={wrapProperties(activity.properties)}
                        i18nKey={activity.event.replace(':', '.')}
                    />
                </p>
                <div className={'meta'}>
                    <Tooltip placement={'top'} content={actor?.email || 'Automatisk handling'}>
                        <span className={'who'}>
                            <span className={'av'}>
                                <Avatar name={actor?.uuid || 'system'} />
                            </span>
                            {actor?.username || 'System'}
                        </span>
                    </Tooltip>
                    {activity.ip && <span>{showIps ? activity.ip : maskIp(activity.ip)}</span>}
                    {via && <span className={'tag'}>via {via}</span>}
                    {run.length > 1 && (
                        <button type={'button'} className={'more'} onClick={() => setOpen(!open)}>
                            +{run.length - 1} lignende
                            <FontAwesomeIcon
                                icon={faChevronDown}
                                style={{ transform: open ? 'rotate(180deg)' : undefined, fontSize: 10 }}
                            />
                        </button>
                    )}
                </div>
                {open && (
                    <ul className={'sub'}>
                        {run.slice(1).map((item) => (
                            <li key={item.id}>
                                <span style={{ color: c.dim, marginRight: 8, fontVariantNumeric: 'tabular-nums' }}>
                                    {format(item.timestamp, 'HH:mm')}
                                </span>
                                <Translate
                                    ns={'activity'}
                                    values={wrapProperties(item.properties)}
                                    i18nKey={item.event.replace(':', '.')}
                                />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            {activity.hasAdditionalMetadata && <ActivityLogMetaButton meta={activity.properties} />}
            <Tooltip placement={'left'} content={format(activity.timestamp, 'd. MMMM yyyy HH:mm:ss', { locale: da })}>
                <span className={'time'}>{format(activity.timestamp, 'HH:mm')}</span>
            </Tooltip>
        </Row>
    );
};

/* ------------------------------------------------------------------ page */

export default () => {
    const { hash } = useLocationHash();
    const { clearAndAddHttpError } = useFlashKey('server:activity');
    const [filters, setFilters] = useState<ActivityLogFilters>({ page: 1, sorts: { timestamp: -1 } });
    const [showIps, setShowIps] = useState(readShowIps);

    const { data, isValidating, error } = useActivityLogs(filters, {
        revalidateOnMount: true,
        revalidateOnFocus: false,
    });

    useEffect(() => {
        setFilters((value) => ({ ...value, page: 1, filters: { ip: hash.ip, event: hash.event } }));
    }, [hash]);

    useEffect(() => {
        clearAndAddHttpError(error);
    }, [error]);

    const toggleIps = () => {
        setShowIps((value) => {
            try {
                window.localStorage.setItem('nodexa:activity:ips', value ? '0' : '1');
            } catch {
                // storage unavailable: keep the choice for this visit only
            }
            return !value;
        });
    };

    const active = filters.filters?.event || '';
    const pick = (prefix: string) =>
        setFilters((value) => ({ ...value, page: 1, filters: prefix ? { event: prefix } : {} }));

    const days = useMemo(() => {
        const groups: { label: string; runs: ActivityLog[][] }[] = [];
        collapse(data?.items || []).forEach((run) => {
            const label = dayLabel(run[0].timestamp);
            const last = groups[groups.length - 1];
            if (last && last.label === label) last.runs.push(run);
            else groups.push({ label, runs: [run] });
        });
        return groups;
    }, [data]);

    return (
        <ServerContentBlock title={'Aktivitet'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faHistory} />}
                    title={'Aktivitet'}
                    subtitle={'Alt, der er sket på serveren, og hvem der gjorde det.'}
                >
                    <Btn
                        $variant={'soft'}
                        type={'button'}
                        onClick={toggleIps}
                        title={'IP-adresser vises delvist skjult som standard'}
                    >
                        <FontAwesomeIcon icon={showIps ? faEyeSlash : faEye} /> {showIps ? 'Skjul IP' : 'Vis IP'}
                    </Btn>
                </PageHeader>

                <Toolbar>
                    <Chip $active={!active} onClick={() => pick('')}>
                        Alle
                    </Chip>
                    {CATEGORIES.map((cat) => (
                        <Chip key={cat.key} $active={active === cat.prefix} onClick={() => pick(cat.prefix)}>
                            <FontAwesomeIcon icon={cat.icon} /> {cat.label}
                        </Chip>
                    ))}
                </Toolbar>

                <FlashMessageRender byKey={'server:activity'} />

                {!data && isValidating ? (
                    <Spinner centered />
                ) : !data?.items.length ? (
                    <Card>
                        <Empty>
                            <IconBadge $tone={'mute'} $size={48}>
                                <FontAwesomeIcon icon={faHistory} />
                            </IconBadge>
                            {active ? 'Ingen aktivitet i denne kategori.' : 'Der er ingen aktivitet endnu.'}
                        </Empty>
                    </Card>
                ) : (
                    <Card style={{ paddingBottom: 6 }}>
                        {days.map((day) => (
                            <React.Fragment key={day.label}>
                                <Day>{day.label}</Day>
                                {day.runs.map((run) => (
                                    <Entry key={run[0].id} run={run} showIps={showIps} />
                                ))}
                            </React.Fragment>
                        ))}
                    </Card>
                )}
                {data && data.pagination.totalPages > 1 && (
                    <PaginationFooter
                        pagination={data.pagination}
                        onPageSelect={(page) => setFilters((value) => ({ ...value, page }))}
                    />
                )}
            </Page>
        </ServerContentBlock>
    );
};
