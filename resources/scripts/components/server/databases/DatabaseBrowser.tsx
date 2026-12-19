import React, { useEffect, useRef, useState } from 'react';
import http from '@/api/http';
import { ServerContext } from '@/state/server';
import { ServerDatabase } from '@/api/server/databases/getServerDatabases';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArrowLeft, faChevronDown, faDatabase, faSearch, faTable } from '@fortawesome/free-solid-svg-icons';
import { Btn, c as pal, IconBadge, mix } from '@/components/server/v3ui';

const RAISE = mix('#ffffff', 5);
const ACCENT_SOFT = mix(pal.accent, 16);

interface Props {
    database: ServerDatabase;
    onBack: () => void;
}
interface TableInfo {
    name: string;
    rows: number;
    engine?: string;
}
interface Column {
    Field: string;
    Type: string;
    Null: string;
    Key: string;
    Default: any;
    Extra: string;
}

export default ({ database, onBack }: Props) => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const [tables, setTables] = useState<TableInfo[]>([]);
    const [table, setTable] = useState('');
    const [rows, setRows] = useState<any[]>([]);
    const [columns, setColumns] = useState<Column[]>([]);
    const [primaryKeys, setPrimaryKeys] = useState<string[]>([]);
    const primary = primaryKeys.length > 0;
    const [page, setPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [perPage, setPerPage] = useState(25);
    const [rowsError, setRowsError] = useState('');
    const [rowsLoading, setRowsLoading] = useState(false);
    const rowRequest = useRef(0);
    const rowKeys = (row: any) =>
        primaryKeys.reduce<Record<string, any>>((keys, key) => {
            keys[key] = row[key];
            return keys;
        }, Object.create(null));
    const [appliedSearch, setAppliedSearch] = useState('');
    const [search, setSearch] = useState('');
    const [loading, setLoading] = useState(true);
    const [mode, setMode] = useState<'browse' | 'sql' | 'import'>('browse');
    const [sql, setSql] = useState('SELECT * FROM ');
    const [sqlResult, setSqlResult] = useState<any>(null);
    const [sqlError, setSqlError] = useState('');
    const [runningSql, setRunningSql] = useState(false);
    const [importing, setImporting] = useState(false);
    const [tablesError, setTablesError] = useState('');
    const [editingRow, setEditingRow] = useState<any | null>(null);
    const [editValues, setEditValues] = useState<Record<string, string>>({});
    const [savingEdit, setSavingEdit] = useState(false);
    const [mobile, setMobile] = useState(() => window.innerWidth <= 768);
    const [tableFilter, setTableFilter] = useState('');
    const [tablesOpen, setTablesOpen] = useState(true);
    const showTables = !mobile || tablesOpen || !table;
    const visibleTables = tables.filter((t) => t.name.toLowerCase().includes(tableFilter.trim().toLowerCase()));
    const totalRows = tables.reduce((sum, t) => sum + (Number(t.rows) || 0), 0);

    useEffect(() => {
        const onResize = () => setMobile(window.innerWidth <= 768);
        window.addEventListener('resize', onResize);
        return () => window.removeEventListener('resize', onResize);
    }, []);

    const base = `/api/client/servers/${uuid}/databases/${database.id}/browser`;
    const loadTables = () => {
        setLoading(true);
        setTablesError('');
        http.get(`${base}/tables`)
            .then((r) => setTables(Array.isArray(r.data?.data) ? r.data.data : []))
            .catch((e: any) => {
                setTables([]);
                setTablesError(e?.response?.data?.message || e?.response?.data?.error || 'Kunne ikke hente tabeller.');
            })
            .finally(() => setLoading(false));
    };
    const loadRows = (name = table, nextPage = page, query = appliedSearch, size = perPage) => {
        if (!name) return;
        const request = ++rowRequest.current;
        setRowsLoading(true);
        setRowsError('');
        http.get(`${base}/tables/${encodeURIComponent(name)}`, {
            params: { search: query, page: nextPage, per_page: size },
        })
            .then((r) => {
                if (request !== rowRequest.current) return;
                const meta = r.data.meta || {};
                setRows(r.data.data || []);
                setColumns(meta.columns || []);
                setPrimaryKeys(meta.primary_keys || (meta.primary_key ? [meta.primary_key] : []));
                setPage(meta.page || 1);
                setTotal(meta.total || 0);
            })
            .catch((e) => {
                if (request !== rowRequest.current) return;
                setRows([]);
                setColumns([]);
                setPrimaryKeys([]);
                setTotal(0);
                setRowsError(e?.response?.data?.error || e?.response?.data?.message || 'Kunne ikke hente tabeldata.');
            })
            .finally(() => {
                if (request === rowRequest.current) setRowsLoading(false);
            });
    };
    useEffect(loadTables, []);
    useEffect(() => {
        setRows([]);
        setColumns([]);
        setPrimaryKeys([]);
        setTotal(0);
        setPage(1);
        setEditingRow(null);
        setSearch('');
        setAppliedSearch('');
        if (table) loadRows(table, 1, '');
        return () => {
            rowRequest.current++;
        };
    }, [table, base]);
    const searchRows = () => {
        setAppliedSearch(search);
        loadRows(table, 1, search);
    };

    const runSql = async () => {
        if (!sql.trim()) return;
        setRunningSql(true);
        setSqlError('');
        setSqlResult(null);
        try {
            const r = await http.post(`${base}/sql`, { sql });
            setSqlResult(r.data);
            loadTables();
        } catch (e: any) {
            setSqlError(e?.response?.data?.error || e?.response?.data?.message || 'SQL kunne ikke køres.');
        } finally {
            setRunningSql(false);
        }
    };
    const importSql = async (file?: File) => {
        if (!file) return;
        setImporting(true);
        setSqlError('');
        setSqlResult(null);
        const form = new FormData();
        form.append('file', file);
        try {
            const r = await http.post(`${base}/import`, form, { headers: { 'Content-Type': 'multipart/form-data' } });
            setSqlResult(r.data);
            loadTables();
        } catch (e: any) {
            setSqlError(e?.response?.data?.error || e?.response?.data?.message || 'SQL-filen kunne ikke importeres.');
        } finally {
            setImporting(false);
        }
    };

    const edit = (row: any) => {
        if (!primary) return alert('Tabellen har ingen primary key og kan derfor ikke redigeres sikkert.');
        const values: Record<string, string> = {};
        columns.forEach((c) => {
            values[c.Field] = String(row[c.Field] ?? '');
        });
        setEditValues(values);
        setEditingRow(row);
    };
    const saveEdit = async () => {
        if (!editingRow || !primary) return;

        // Only submit fields the user actually changed. Converting every NULL
        // value to an empty string made MySQL reject otherwise unrelated rows
        // (for example nullable numeric/date columns in strict SQL mode).
        const values: Record<string, string> = {};
        columns.forEach((column) => {
            const original = editingRow[column.Field];
            const current = editValues[column.Field] ?? '';
            const originalForInput = String(original ?? '');

            if (current !== originalForInput) {
                values[column.Field] = current;
            }
        });

        if (Object.keys(values).length === 0) {
            setEditingRow(null);
            return;
        }

        setSavingEdit(true);
        try {
            await http.put(base + '/tables/' + encodeURIComponent(table) + '/rows', {
                keys: rowKeys(editingRow),
                values,
            });
            setEditingRow(null);
            loadRows();
        } catch (e: any) {
            alert(e?.response?.data?.error || e?.response?.data?.message || 'Ændringerne kunne ikke gemmes.');
        } finally {
            setSavingEdit(false);
        }
    };
    const remove = async (row: any) => {
        if (!primary || !window.confirm('Slet denne række permanent?')) return;
        try {
            await http.delete(`${base}/tables/${encodeURIComponent(table)}/rows`, { data: { keys: rowKeys(row) } });
            loadRows();
        } catch (e: any) {
            setRowsError(e?.response?.data?.error || e?.response?.data?.message || 'Rækken kunne ikke slettes.');
        }
    };
    const add = async () => {
        const values: any = {};
        for (const c of columns) {
            if (c.Extra?.includes('auto_increment')) continue;
            const v = window.prompt(c.Field, String(c.Default ?? ''));
            if (v === null) return;
            values[c.Field] = v;
        }
        try {
            await http.post(`${base}/tables/${encodeURIComponent(table)}/rows`, { values });
            loadRows();
        } catch (e: any) {
            setRowsError(e?.response?.data?.error || e?.response?.data?.message || 'Rækken kunne ikke oprettes.');
        }
    };

    return (
        <div style={{ display: 'grid', gap: 16 }}>
            {editingRow && (
                <div
                    onClick={() => !savingEdit && setEditingRow(null)}
                    style={{
                        position: 'fixed',
                        inset: 0,
                        zIndex: 10000,
                        background: 'rgba(0,0,0,.72)',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        padding: 16,
                    }}
                >
                    <div
                        onClick={(e) => e.stopPropagation()}
                        style={{
                            width: 'min(760px,100%)',
                            maxHeight: mobile ? '92vh' : '86vh',
                            overflow: 'auto',
                            background: `${pal.card}`,
                            border: `1px solid ${pal.border}`,
                            borderRadius: 16,
                            boxShadow: '0 24px 80px rgba(0,0,0,.55)',
                        }}
                    >
                        <div style={{ padding: '18px 20px', borderBottom: `1px solid ${pal.border}` }}>
                            <div style={{ fontSize: 18, fontWeight: 800, color: '#fff' }}>Rediger række</div>
                            <div style={{ marginTop: 4, fontSize: 12, color: '#a1a1aa' }}>
                                Rediger alle felter på én gang og gem derefter ændringerne.
                            </div>
                        </div>
                        <div
                            style={{
                                padding: mobile ? 14 : 20,
                                display: 'grid',
                                gridTemplateColumns: mobile ? 'minmax(0,1fr)' : 'repeat(auto-fit,minmax(220px,1fr))',
                                gap: 14,
                            }}
                        >
                            {columns.map((c) => (
                                <label key={c.Field} style={{ display: 'grid', gap: 6, minWidth: 0 }}>
                                    <span style={{ color: '#e4e4e7', fontSize: 12, fontWeight: 700 }}>
                                        {c.Field} <small style={{ color: '#71717a', fontWeight: 400 }}>{c.Type}</small>
                                    </span>
                                    <input
                                        value={editValues[c.Field] ?? ''}
                                        onChange={(e) => {
                                            const value = e.currentTarget.value;
                                            setEditValues((v) => ({ ...v, [c.Field]: value }));
                                        }}
                                        disabled={c.Extra?.includes('auto_increment')}
                                        style={{
                                            width: '100%',
                                            boxSizing: 'border-box',
                                            background: `${pal.bg}`,
                                            border: `1px solid ${pal.border}`,
                                            borderRadius: 9,
                                            padding: '10px 11px',
                                            color: '#fff',
                                            opacity: c.Extra?.includes('auto_increment') ? 0.6 : 1,
                                        }}
                                    />
                                </label>
                            ))}
                        </div>
                        <div style={{ padding: '14px 20px 20px', display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
                            <button
                                disabled={savingEdit}
                                onClick={() => setEditingRow(null)}
                                style={{
                                    background: `${RAISE}`,
                                    border: `1px solid ${pal.border}`,
                                    borderRadius: 9,
                                    padding: '10px 16px',
                                    color: '#e4e4e7',
                                }}
                            >
                                Annuller
                            </button>
                            <button
                                disabled={savingEdit}
                                onClick={saveEdit}
                                style={{
                                    background: `${pal.accent}`,
                                    border: `1px solid ${pal.accent}`,
                                    borderRadius: 9,
                                    padding: '10px 18px',
                                    color: '#fff',
                                    fontWeight: 800,
                                }}
                            >
                                {savingEdit ? 'Gemmer…' : 'Gem alle ændringer'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
            <div
                style={{
                    background: `linear-gradient(180deg, ${RAISE}, ${pal.card})`,
                    border: `1px solid ${pal.border}`,
                    borderRadius: 16,
                    padding: mobile ? 16 : 18,
                    display: 'flex',
                    alignItems: 'center',
                    gap: 14,
                    flexWrap: 'wrap',
                }}
            >
                <Btn $variant={'soft'} onClick={onBack}>
                    <FontAwesomeIcon icon={faArrowLeft} /> Databaser
                </Btn>
                <IconBadge $size={42}>
                    <FontAwesomeIcon icon={faDatabase} />
                </IconBadge>
                <div style={{ minWidth: 0, flex: 1 }}>
                    <div
                        style={{
                            fontSize: 20,
                            fontWeight: 700,
                            color: '#fafafa',
                            letterSpacing: '-0.01em',
                            overflow: 'hidden',
                            textOverflow: 'ellipsis',
                            whiteSpace: 'nowrap',
                        }}
                    >
                        {database.name}
                    </div>
                    <div style={{ color: '#71717a', fontSize: 12, marginTop: 2 }}>
                        {database.connectionString} · {tables.length} tabeller
                    </div>
                </div>
            </div>
            <div
                style={{
                    display: 'grid',
                    gridTemplateColumns: mobile ? 'minmax(0,1fr)' : 'minmax(200px,260px) minmax(0,1fr)',
                    gap: 16,
                    minWidth: 0,
                    alignItems: 'start',
                }}
            >
                <aside
                    style={{
                        background: pal.card,
                        border: `1px solid ${pal.border}`,
                        borderRadius: 16,
                        minWidth: 0,
                        display: 'flex',
                        flexDirection: 'column',
                        overflow: 'hidden',
                        ...(mobile ? {} : { position: 'sticky', top: 76, maxHeight: 'calc(100vh - 110px)' }),
                    }}
                >
                    <button
                        type='button'
                        onClick={() => mobile && setTablesOpen((o) => !o)}
                        style={{
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'space-between',
                            gap: 8,
                            padding: '12px 14px',
                            background: 'transparent',
                            border: 0,
                            borderBottom: `1px solid ${pal.border}`,
                            color: '#fafafa',
                            cursor: mobile ? 'pointer' : 'default',
                            textAlign: 'left',
                        }}
                    >
                        <span style={{ minWidth: 0 }}>
                            <span style={{ display: 'block', fontWeight: 700, fontSize: 14 }}>
                                {mobile && table ? table : 'Tabeller'}
                            </span>
                            <span style={{ display: 'block', fontSize: 11, color: '#71717a', marginTop: 1 }}>
                                {mobile && table
                                    ? 'Tryk for at skifte tabel'
                                    : `${tables.length} tabeller · ${totalRows.toLocaleString('da-DK')} rækker`}
                            </span>
                        </span>
                        {mobile && (
                            <FontAwesomeIcon
                                icon={faChevronDown}
                                style={{ color: '#71717a', transform: showTables ? 'rotate(180deg)' : undefined }}
                            />
                        )}
                    </button>
                    {showTables && (
                        <>
                            <div style={{ padding: 10, borderBottom: `1px solid ${pal.border}` }}>
                                <div style={{ position: 'relative' }}>
                                    <FontAwesomeIcon
                                        icon={faSearch}
                                        style={{
                                            position: 'absolute',
                                            left: 11,
                                            top: '50%',
                                            transform: 'translateY(-50%)',
                                            fontSize: 12,
                                            color: '#71717a',
                                        }}
                                    />
                                    <input
                                        value={tableFilter}
                                        onChange={(e) => setTableFilter(e.target.value)}
                                        placeholder='Find tabel…'
                                        aria-label='Find tabel'
                                        style={{
                                            width: '100%',
                                            boxSizing: 'border-box',
                                            height: 36,
                                            padding: '0 10px 0 30px',
                                            borderRadius: 9,
                                            border: `1px solid ${pal.border}`,
                                            background: pal.bg,
                                            color: '#fafafa',
                                            fontSize: 13,
                                            outline: 'none',
                                        }}
                                    />
                                </div>
                            </div>
                            <div
                                style={{ overflowY: 'auto', padding: 6, maxHeight: mobile ? 300 : undefined, flex: 1 }}
                            >
                                {loading && tables.length === 0 && (
                                    <div style={{ padding: 8, color: '#a1a1aa', fontSize: 12 }}>Indlæser tabeller…</div>
                                )}
                                {tablesError && (
                                    <div
                                        style={{
                                            margin: 6,
                                            padding: 9,
                                            borderRadius: 8,
                                            background: '#3a1420',
                                            border: '1px solid #7f1d35',
                                            color: '#fecdd3',
                                            fontSize: 11,
                                            wordBreak: 'break-word',
                                        }}
                                    >
                                        {tablesError}
                                        <button
                                            onClick={loadTables}
                                            style={{
                                                display: 'block',
                                                marginTop: 7,
                                                background: RAISE,
                                                border: `1px solid ${pal.border}`,
                                                borderRadius: 7,
                                                padding: '6px 9px',
                                                color: '#fff',
                                            }}
                                        >
                                            Prøv igen
                                        </button>
                                    </div>
                                )}
                                {!loading && !tablesError && tables.length === 0 && (
                                    <div style={{ padding: 8, color: '#a1a1aa', fontSize: 12 }}>
                                        Ingen tabeller i databasen.
                                    </div>
                                )}
                                {!loading && tables.length > 0 && visibleTables.length === 0 && (
                                    <div style={{ padding: 8, color: '#a1a1aa', fontSize: 12 }}>
                                        Ingen tabeller matcher.
                                    </div>
                                )}
                                {visibleTables.map((t) => {
                                    const on = table === t.name;
                                    return (
                                        <button
                                            key={t.name}
                                            onClick={() => {
                                                if (t.name !== table) {
                                                    rowRequest.current++;
                                                    setRows([]);
                                                    setColumns([]);
                                                    setPrimaryKeys([]);
                                                    setTable(t.name);
                                                    setMode('browse');
                                                }
                                                if (mobile) setTablesOpen(false);
                                            }}
                                            title={t.name}
                                            style={{
                                                width: '100%',
                                                display: 'flex',
                                                alignItems: 'center',
                                                justifyContent: 'space-between',
                                                gap: 8,
                                                textAlign: 'left',
                                                padding: '7px 10px',
                                                borderRadius: 8,
                                                border: 0,
                                                background: on ? ACCENT_SOFT : 'transparent',
                                                color: on ? '#fafafa' : '#d4d4d8',
                                                fontSize: 13,
                                                fontWeight: on ? 600 : 400,
                                                cursor: 'pointer',
                                            }}
                                        >
                                            <span
                                                style={{ display: 'flex', alignItems: 'center', gap: 8, minWidth: 0 }}
                                            >
                                                <FontAwesomeIcon
                                                    icon={faTable}
                                                    style={{
                                                        fontSize: 11,
                                                        color: on ? pal.accent : '#52525b',
                                                        flex: 'none',
                                                    }}
                                                />
                                                <span
                                                    style={{
                                                        overflow: 'hidden',
                                                        textOverflow: 'ellipsis',
                                                        whiteSpace: 'nowrap',
                                                    }}
                                                >
                                                    {t.name}
                                                </span>
                                            </span>
                                            <span
                                                style={{
                                                    flex: 'none',
                                                    fontSize: 11,
                                                    color: '#71717a',
                                                    fontVariantNumeric: 'tabular-nums',
                                                }}
                                            >
                                                {Number(t.rows).toLocaleString('da-DK')}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </>
                    )}
                </aside>
                <main
                    style={{
                        background: `${pal.card}`,
                        border: `1px solid ${pal.border}`,
                        borderRadius: 16,
                        padding: mobile ? 10 : 14,
                        minWidth: 0,
                        width: '100%',
                        boxSizing: 'border-box',
                    }}
                >
                    <div
                        style={{
                            display: 'grid',
                            gridTemplateColumns: mobile ? 'repeat(3,minmax(0,1fr))' : 'repeat(3,max-content)',
                            gap: 8,
                            marginBottom: 14,
                            width: '100%',
                        }}
                    >
                        <button
                            onClick={() => setMode('browse')}
                            style={{
                                background: mode === 'browse' ? `${pal.accent}` : `${RAISE}`,
                                border: `1px solid ${pal.border}`,
                                borderRadius: 9,
                                padding: mobile ? '9px 6px' : '9px 13px',
                                color: '#fff',
                                fontSize: mobile ? 11 : 13,
                                whiteSpace: 'nowrap',
                            }}
                        >
                            Tabeldata
                        </button>
                        <button
                            onClick={() => setMode('sql')}
                            style={{
                                background: mode === 'sql' ? `${pal.accent}` : `${RAISE}`,
                                border: `1px solid ${pal.border}`,
                                borderRadius: 9,
                                padding: mobile ? '9px 6px' : '9px 13px',
                                color: '#fff',
                                fontSize: mobile ? 11 : 13,
                                whiteSpace: 'nowrap',
                            }}
                        >
                            SQL Editor
                        </button>
                        <button
                            onClick={() => setMode('import')}
                            style={{
                                background: mode === 'import' ? `${pal.accent}` : `${RAISE}`,
                                border: `1px solid ${pal.border}`,
                                borderRadius: 9,
                                padding: mobile ? '9px 6px' : '9px 13px',
                                color: '#fff',
                                fontSize: mobile ? 11 : 13,
                                whiteSpace: 'nowrap',
                            }}
                        >
                            Importér .sql
                        </button>
                    </div>
                    {mode === 'sql' ? (
                        <div>
                            <div style={{ color: '#fff', fontWeight: 700, fontSize: 16, marginBottom: 8 }}>
                                SQL Editor
                            </div>
                            <textarea
                                value={sql}
                                onChange={(e) => setSql(e.target.value)}
                                spellCheck={false}
                                style={{
                                    width: '100%',
                                    minHeight: 220,
                                    resize: 'vertical',
                                    boxSizing: 'border-box',
                                    background: `${pal.bg}`,
                                    border: `1px solid ${pal.border}`,
                                    borderRadius: 10,
                                    padding: 14,
                                    color: '#e4e4e7',
                                    fontFamily: 'monospace',
                                    fontSize: 13,
                                }}
                            />
                            <div style={{ display: 'flex', gap: 8, marginTop: 10 }}>
                                <button
                                    disabled={runningSql}
                                    onClick={runSql}
                                    style={{
                                        background: `${pal.accent}`,
                                        border: 0,
                                        borderRadius: 9,
                                        padding: '10px 16px',
                                        color: '#fff',
                                    }}
                                >
                                    {runningSql ? 'Kører…' : '▶ Kør SQL'}
                                </button>
                                <button
                                    onClick={() => setSql('')}
                                    style={{
                                        background: `${RAISE}`,
                                        border: `1px solid ${pal.border}`,
                                        borderRadius: 9,
                                        padding: '10px 16px',
                                        color: '#fff',
                                    }}
                                >
                                    Ryd
                                </button>
                            </div>
                            {sqlError && (
                                <div
                                    style={{
                                        marginTop: 12,
                                        padding: 12,
                                        borderRadius: 9,
                                        background: '#3a1420',
                                        border: '1px solid #7f1d35',
                                        color: '#fecdd3',
                                        whiteSpace: 'pre-wrap',
                                    }}
                                >
                                    {sqlError}
                                </div>
                            )}
                            {sqlResult && (
                                <div
                                    style={{
                                        marginTop: 12,
                                        padding: 12,
                                        borderRadius: 9,
                                        background: `${pal.bg}`,
                                        border: `1px solid ${pal.border}`,
                                        color: '#d4d4d8',
                                        overflowX: 'auto',
                                    }}
                                >
                                    <b style={{ color: '#86efac' }}>SQL udført</b> ·{' '}
                                    {sqlResult.meta?.affected_rows ?? 0} påvirket · {sqlResult.meta?.duration_ms ?? 0}{' '}
                                    ms
                                    {sqlResult.data?.length > 0 && (
                                        <table
                                            style={{
                                                width: '100%',
                                                marginTop: 12,
                                                borderCollapse: 'collapse',
                                                fontSize: 12,
                                            }}
                                        >
                                            <thead>
                                                <tr>
                                                    {Object.keys(sqlResult.data[0]).map((k) => (
                                                        <th
                                                            key={k}
                                                            style={{
                                                                textAlign: 'left',
                                                                padding: 8,
                                                                borderBottom: `1px solid ${pal.border}`,
                                                            }}
                                                        >
                                                            {k}
                                                        </th>
                                                    ))}
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {sqlResult.data.map((r: any, i: number) => (
                                                    <tr key={i}>
                                                        {Object.keys(r).map((k) => (
                                                            <td
                                                                key={k}
                                                                style={{
                                                                    padding: 8,
                                                                    borderBottom: `1px solid ${pal.border}`,
                                                                    whiteSpace: 'nowrap',
                                                                }}
                                                            >
                                                                {r[k] === null ? 'NULL' : String(r[k])}
                                                            </td>
                                                        ))}
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    )}
                                </div>
                            )}
                        </div>
                    ) : mode === 'import' ? (
                        <div>
                            <div style={{ color: '#fff', fontWeight: 700, fontSize: 16 }}>Importér SQL-fil</div>
                            <div style={{ color: '#a1a1aa', fontSize: 12, margin: '6px 0 16px' }}>
                                Vælg en .sql-fil på op til 10 MB. Den køres kun mod denne database.
                            </div>
                            <label
                                style={{
                                    display: 'block',
                                    padding: 28,
                                    border: `1px dashed ${pal.border}`,
                                    borderRadius: 12,
                                    textAlign: 'center',
                                    color: '#e4e4e7',
                                    background: `${pal.bg}`,
                                    cursor: 'pointer',
                                }}
                            >
                                {importing ? 'Importerer…' : 'Vælg .sql-fil'}
                                <input
                                    disabled={importing}
                                    type='file'
                                    accept='.sql,text/sql,application/sql'
                                    onChange={(e) => importSql(e.target.files?.[0])}
                                    style={{ display: 'none' }}
                                />
                            </label>
                            {sqlError && (
                                <div
                                    style={{
                                        marginTop: 12,
                                        padding: 12,
                                        borderRadius: 9,
                                        background: '#3a1420',
                                        border: '1px solid #7f1d35',
                                        color: '#fecdd3',
                                        whiteSpace: 'pre-wrap',
                                    }}
                                >
                                    {sqlError}
                                </div>
                            )}
                            {sqlResult && (
                                <div
                                    style={{
                                        marginTop: 12,
                                        padding: 12,
                                        borderRadius: 9,
                                        background: '#0b2a21',
                                        border: '1px solid #166534',
                                        color: '#bbf7d0',
                                    }}
                                >
                                    Import gennemført{sqlResult.meta?.filename ? ' · ' + sqlResult.meta.filename : ''}
                                    {(sqlResult.meta?.duration_ms ?? null) !== null
                                        ? ' · ' + sqlResult.meta.duration_ms + ' ms'
                                        : ''}
                                </div>
                            )}
                        </div>
                    ) : !table ? (
                        <div
                            style={{
                                padding: '48px 16px',
                                display: 'grid',
                                placeItems: 'center',
                                gap: 10,
                                textAlign: 'center',
                                color: '#a1a1aa',
                                fontSize: 14,
                            }}
                        >
                            <IconBadge $tone={'mute'} $size={48}>
                                <FontAwesomeIcon icon={faTable} />
                            </IconBadge>
                            {loading
                                ? 'Indlæser…'
                                : mobile
                                ? 'Vælg en tabel ovenfor, eller brug SQL Editor.'
                                : 'Vælg en tabel til venstre, eller brug SQL Editor.'}
                        </div>
                    ) : (
                        <>
                            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginBottom: 12 }}>
                                <input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    onKeyDown={(e) => e.key === 'Enter' && searchRows()}
                                    placeholder='Søg i tabellen…'
                                    style={{
                                        flex: 1,
                                        minWidth: 180,
                                        background: `${pal.bg}`,
                                        border: `1px solid ${pal.border}`,
                                        borderRadius: 9,
                                        padding: '10px 12px',
                                        color: '#fff',
                                    }}
                                />
                                <button
                                    onClick={searchRows}
                                    style={{
                                        background: `${pal.accent}`,
                                        border: 0,
                                        borderRadius: 9,
                                        padding: '10px 15px',
                                        color: '#fff',
                                    }}
                                >
                                    Søg
                                </button>
                                <button
                                    onClick={add}
                                    disabled={rowsLoading || !columns.length}
                                    style={{
                                        background: `${pal.accent}`,
                                        border: 0,
                                        borderRadius: 9,
                                        padding: '10px 15px',
                                        color: '#fff',
                                    }}
                                >
                                    + Ny række
                                </button>
                            </div>
                            {rowsError && (
                                <div
                                    role='alert'
                                    style={{
                                        padding: 10,
                                        color: '#fecdd3',
                                        background: '#3a1420',
                                        borderRadius: 8,
                                        marginBottom: 10,
                                    }}
                                >
                                    {rowsError}
                                </div>
                            )}
                            {rowsLoading && <div style={{ padding: 8, color: '#a1a1aa' }}>Indlæser rækker…</div>}
                            {!rowsLoading && !rowsError && !rows.length && (
                                <div style={{ padding: 8, color: '#a1a1aa' }}>Ingen rækker fundet.</div>
                            )}
                            <div style={{ overflowX: 'auto' }}>
                                <table
                                    style={{
                                        width: '100%',
                                        borderCollapse: 'collapse',
                                        fontSize: 12,
                                        color: '#d4d4d8',
                                    }}
                                >
                                    <thead>
                                        <tr>
                                            {columns.map((c) => (
                                                <th
                                                    key={c.Field}
                                                    style={{
                                                        textAlign: 'left',
                                                        padding: 10,
                                                        borderBottom: `1px solid ${pal.border}`,
                                                    }}
                                                >
                                                    {c.Field}
                                                    <small style={{ display: 'block', opacity: 0.45 }}>{c.Type}</small>
                                                </th>
                                            ))}
                                            <th />
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rows.map((row, i) => (
                                            <tr key={i}>
                                                {columns.map((c) => (
                                                    <td
                                                        key={c.Field}
                                                        style={{
                                                            padding: 10,
                                                            borderBottom: `1px solid ${pal.border}`,
                                                            whiteSpace: 'nowrap',
                                                            maxWidth: 240,
                                                            overflow: 'hidden',
                                                            textOverflow: 'ellipsis',
                                                        }}
                                                    >
                                                        {row[c.Field] === null ? <i>NULL</i> : String(row[c.Field])}
                                                    </td>
                                                ))}
                                                <td
                                                    style={{
                                                        whiteSpace: 'nowrap',
                                                        padding: '7px 8px',
                                                        borderBottom: `1px solid ${pal.border}`,
                                                    }}
                                                >
                                                    <div
                                                        style={{
                                                            display: 'flex',
                                                            gap: 6,
                                                            alignItems: 'center',
                                                            justifyContent: 'flex-end',
                                                        }}
                                                    >
                                                        <button
                                                            onClick={() => edit(row)}
                                                            title='Rediger række'
                                                            aria-label='Rediger række'
                                                            disabled={!primary || rowsLoading}
                                                            style={{
                                                                display: 'inline-flex',
                                                                alignItems: 'center',
                                                                justifyContent: 'center',
                                                                gap: 6,
                                                                minWidth: 74,
                                                                height: 32,
                                                                padding: '0 10px',
                                                                borderRadius: 8,
                                                                border: `1px solid ${pal.accent}`,
                                                                background: `${ACCENT_SOFT}`,
                                                                color: `${pal.accent}`,
                                                                fontSize: 11,
                                                                fontWeight: 700,
                                                                cursor: primary ? 'pointer' : 'not-allowed',
                                                                opacity: primary ? 1 : 0.45,
                                                            }}
                                                        >
                                                            <span style={{ fontSize: 13 }}>✎</span>
                                                            <span>Rediger</span>
                                                        </button>
                                                        <button
                                                            onClick={() => remove(row)}
                                                            title='Slet række'
                                                            aria-label='Slet række'
                                                            disabled={!primary || rowsLoading}
                                                            style={{
                                                                display: 'inline-flex',
                                                                alignItems: 'center',
                                                                justifyContent: 'center',
                                                                gap: 6,
                                                                minWidth: 62,
                                                                height: 32,
                                                                padding: '0 10px',
                                                                borderRadius: 8,
                                                                border: '1px solid #7f1d1d',
                                                                background: '#3a1420',
                                                                color: '#fecaca',
                                                                fontSize: 11,
                                                                fontWeight: 700,
                                                                cursor: primary ? 'pointer' : 'not-allowed',
                                                                opacity: primary ? 1 : 0.45,
                                                            }}
                                                        >
                                                            <span style={{ fontSize: 13 }}>🗑</span>
                                                            <span>Slet</span>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <div
                                style={{
                                    display: 'flex',
                                    alignItems: 'center',
                                    justifyContent: 'space-between',
                                    flexWrap: 'wrap',
                                    gap: 8,
                                    marginTop: 12,
                                    color: '#d4d4d8',
                                    fontSize: 12,
                                }}
                            >
                                <span>
                                    {total ? (page - 1) * perPage + 1 : 0}–{Math.min(page * perPage, total)} af {total}{' '}
                                    rækker
                                </span>
                                <select
                                    aria-label='Rækker pr. side'
                                    value={perPage}
                                    disabled={rowsLoading}
                                    onChange={(e) => {
                                        const size = Number(e.target.value);
                                        setPerPage(size);
                                        loadRows(table, 1, appliedSearch, size);
                                    }}
                                    style={{
                                        background: `${RAISE}`,
                                        color: '#fff',
                                        padding: '6px 28px 6px 10px',
                                        borderRadius: 8,
                                        border: `1px solid ${pal.border}`,
                                    }}
                                >
                                    {[10, 25, 50, 100].map((size) => (
                                        <option key={size} value={size}>
                                            {size} pr. side
                                        </option>
                                    ))}
                                </select>
                                <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                                    <Btn
                                        $variant={'soft'}
                                        style={{ height: 32 }}
                                        disabled={rowsLoading || page <= 1}
                                        onClick={() => loadRows(table, page - 1)}
                                    >
                                        ← Forrige
                                    </Btn>
                                    <span>
                                        Side {page} / {Math.max(1, Math.ceil(total / perPage))}
                                    </span>
                                    <Btn
                                        $variant={'soft'}
                                        style={{ height: 32 }}
                                        disabled={rowsLoading || page * perPage >= total}
                                        onClick={() => loadRows(table, page + 1)}
                                    >
                                        Næste →
                                    </Btn>
                                </div>
                            </div>
                        </>
                    )}
                </main>
            </div>
        </div>
    );
};
