import React, { useEffect, useRef, useState } from 'react';
import http from '@/api/http';
import { ServerContext } from '@/state/server';
import { ServerDatabase } from '@/api/server/databases/getServerDatabases';

interface Props { database: ServerDatabase; onBack: () => void; }
interface TableInfo { name: string; rows: number; engine?: string; }
interface Column { Field: string; Type: string; Null: string; Key: string; Default: any; Extra: string; }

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
    const rowKeys = (row: any) => primaryKeys.reduce<Record<string, any>>((keys, key) => { keys[key] = row[key]; return keys; }, Object.create(null));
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
    const [mutationBusy, setMutationBusy] = useState(false);
    const mutationLock = useRef(false);
    const beginMutation = () => {
        if (mutationLock.current) return false;
        mutationLock.current = true;
        setMutationBusy(true);
        return true;
    };
    const endMutation = () => { mutationLock.current = false; setMutationBusy(false); };
    const [mobile, setMobile] = useState(() => window.innerWidth <= 768);

    useEffect(() => {
        const onResize = () => setMobile(window.innerWidth <= 768);
        window.addEventListener('resize', onResize);
        return () => window.removeEventListener('resize', onResize);
    }, []);

    const base = `/api/client/servers/${uuid}/databases/${database.id}/browser`;
    const currentContext = useRef('');
    currentContext.current = base + '/' + table;
    useEffect(() => () => { currentContext.current = ''; }, []);
    const loadTables = () => {
        setLoading(true);
        setTablesError('');
        http.get(`${base}/tables`)
            .then(r => setTables(Array.isArray(r.data?.data) ? r.data.data : []))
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
        http.get(`${base}/tables/${encodeURIComponent(name)}`, { params: { search: query, page: nextPage, per_page: size } })
            .then(r => {
                if (request !== rowRequest.current) return;
                const meta = r.data.meta || {};
                setRows(r.data.data || []);
                setColumns(meta.columns || []);
                setPrimaryKeys(meta.primary_keys || (meta.primary_key ? [meta.primary_key] : []));
                setPage(meta.page || 1);
                setTotal(meta.total || 0);
            })
            .catch(e => {
                if (request !== rowRequest.current) return;
                setRows([]); setColumns([]); setPrimaryKeys([]); setTotal(0);
                setRowsError(e?.response?.data?.error || e?.response?.data?.message || 'Kunne ikke hente tabeldata.');
            })
            .finally(() => { if (request === rowRequest.current) setRowsLoading(false); });
    };
    useEffect(loadTables, []);
    useEffect(() => {
        setRows([]); setColumns([]); setPrimaryKeys([]); setTotal(0); setPage(1);
        setEditingRow(null); setSearch(''); setAppliedSearch('');
        if (table) loadRows(table, 1, '');
        return () => { rowRequest.current++; };
    }, [table, base]);
    const searchRows = () => { if (mutationLock.current) return; setAppliedSearch(search); loadRows(table, 1, search); };

    const runSql = async () => {
        if (!sql.trim() || !beginMutation()) return;
        setRunningSql(true); setSqlError(''); setSqlResult(null);
        try {
            const r = await http.post(`${base}/sql`, { sql });
            setSqlResult(r.data);
            loadTables();
        } catch (e: any) {
            setSqlError(e?.response?.data?.error || e?.response?.data?.message || 'SQL kunne ikke køres.');
        } finally { setRunningSql(false); endMutation(); }
    };
    const importSql = async (file?: File) => {
        if (!file || !beginMutation()) return;
        setImporting(true); setSqlError(''); setSqlResult(null);
        const form = new FormData(); form.append('file', file);
        try {
            const r = await http.post(`${base}/import`, form, { headers: { 'Content-Type': 'multipart/form-data' } });
            setSqlResult(r.data); loadTables();
        } catch (e: any) {
            setSqlError(e?.response?.data?.error || e?.response?.data?.message || 'SQL-filen kunne ikke importeres.');
        } finally { setImporting(false); endMutation(); }
    };

    const edit = (row: any) => {
        if (!primary) return alert('Tabellen har ingen primary key og kan derfor ikke redigeres sikkert.');
        const values: Record<string, string> = Object.create(null);
        columns.forEach(c => { values[c.Field] = row[c.Field] == null ? '' : String(row[c.Field]); });
        setEditValues(values);
        setEditingRow(row);
    };
    const saveEdit = async () => {
        if (!editingRow || !primary || rowsLoading || mutationLock.current) return;

        // Only submit fields the user actually changed. Converting every NULL
        // value to an empty string made MySQL reject otherwise unrelated rows
        // (for example nullable numeric/date columns in strict SQL mode).
        const values: Record<string, string> = Object.create(null);
        columns.forEach(column => {
            const original = editingRow[column.Field];
            const current = editValues[column.Field] ?? '';
            const originalForInput = original == null ? '' : String(original);

            if (current !== originalForInput) {
                values[column.Field] = current;
            }
        });

        if (Object.keys(values).length === 0) {
            setEditingRow(null);
            return;
        }

        if (!beginMutation()) return;
        const context = currentContext.current;
        setSavingEdit(true);
        try {
            await http.put(base + '/tables/' + encodeURIComponent(table) + '/rows', {
                keys: rowKeys(editingRow),
                values,
            });
            if (currentContext.current === context) { setEditingRow(null); loadRows(); }
        } catch (e: any) {
            alert(e?.response?.data?.error || e?.response?.data?.message || 'Ændringerne kunne ikke gemmes.');
        } finally { setSavingEdit(false); endMutation(); }
    };
    const remove = async (row: any) => {
        if (!primary || rowsLoading || mutationLock.current || !window.confirm('Slet denne række permanent?') || !beginMutation()) return;
        const context = currentContext.current;
        try {
            await http.delete(`${base}/tables/${encodeURIComponent(table)}/rows`, { data: { keys: rowKeys(row) } });
            if (currentContext.current === context) loadRows();
        } catch (e: any) {
            if (currentContext.current === context) setRowsError(e?.response?.data?.error || e?.response?.data?.message || 'Rækken kunne ikke slettes.');
        } finally { endMutation(); }
    };
    const add = async () => {
        if (rowsLoading || mutationLock.current) return;
        const values: Record<string, string> = Object.create(null);
        for (const c of columns) {
            if (c.Extra?.includes('auto_increment')) continue;
            const v = window.prompt(c.Field, c.Default == null ? '' : String(c.Default));
            if (v === null) return;
            values[c.Field] = v;
        }
        if (!beginMutation()) return;
        const context = currentContext.current;
        try {
            await http.post(`${base}/tables/${encodeURIComponent(table)}/rows`, { values });
            if (currentContext.current === context) loadRows();
        } catch (e: any) {
            if (currentContext.current === context) setRowsError(e?.response?.data?.error || e?.response?.data?.message || 'Rækken kunne ikke oprettes.');
        } finally { endMutation(); }
    };

    return <div style={{display:'grid',gap:16}}>
        {editingRow && <div onClick={()=>!savingEdit&&setEditingRow(null)} style={{position:'fixed',inset:0,zIndex:10000,background:'rgba(2,6,23,.78)',display:'flex',alignItems:'center',justifyContent:'center',padding:16}}><div onClick={e=>e.stopPropagation()} style={{width:'min(760px,100%)',maxHeight:mobile?'92vh':'86vh',overflow:'auto',background:'#101c2d',border:'1px solid #30445e',borderRadius:16,boxShadow:'0 24px 80px rgba(0,0,0,.55)'}}><div style={{padding:'18px 20px',borderBottom:'1px solid #243650'}}><div style={{fontSize:18,fontWeight:800,color:'#fff'}}>Rediger række</div><div style={{marginTop:4,fontSize:12,color:'#8294ad'}}>Rediger alle felter på én gang og gem derefter ændringerne.</div></div><div style={{padding:mobile?14:20,display:'grid',gridTemplateColumns:mobile?'minmax(0,1fr)':'repeat(auto-fit,minmax(220px,1fr))',gap:14}}>{columns.map(c=><label key={c.Field} style={{display:'grid',gap:6,minWidth:0}}><span style={{color:'#dbeafe',fontSize:12,fontWeight:700}}>{c.Field} <small style={{color:'#64748b',fontWeight:400}}>{c.Type}</small></span><input value={editValues[c.Field] ?? ''} onChange={e=>{ const value = e.currentTarget.value; setEditValues(v=>({...v,[c.Field]:value})); }} disabled={c.Extra?.includes('auto_increment')} style={{width:'100%',boxSizing:'border-box',background:'#0a1422',border:'1px solid #30445e',borderRadius:9,padding:'10px 11px',color:'#fff',opacity:c.Extra?.includes('auto_increment') ? .6 : 1}} /></label>)}</div><div style={{padding:'14px 20px 20px',display:'flex',justifyContent:'flex-end',gap:8}}><button disabled={savingEdit} onClick={()=>setEditingRow(null)} style={{background:'#18283d',border:'1px solid #30445e',borderRadius:9,padding:'10px 16px',color:'#dbeafe'}}>Annuller</button><button disabled={savingEdit} onClick={saveEdit} style={{background:'#2563eb',border:'1px solid #3b82f6',borderRadius:9,padding:'10px 18px',color:'#fff',fontWeight:800}}>{savingEdit?'Gemmer…':'Gem alle ændringer'}</button></div></div></div>}
        <div style={{background:'#101c2d',border:'1px solid #243650',borderRadius:16,padding:18}}>
            <button disabled={mutationBusy} onClick={onBack} style={{background:'#18283d',border:'1px solid #31445e',borderRadius:9,padding:'9px 13px',color:'#dbeafe'}}>← Databaser</button>
            <div style={{marginTop:14,fontSize:22,fontWeight:700,color:'#fff'}}>{database.name}</div>
            <div style={{color:'#8294ad',fontSize:12,marginTop:4}}>{database.connectionString} · Database Manager</div>
        </div>
        <div style={{display:'grid',gridTemplateColumns:mobile?'minmax(0,1fr)':'minmax(180px,240px) minmax(0,1fr)',gap:16,minWidth:0}}>
            <aside style={{background:'#101c2d',border:'1px solid #243650',borderRadius:16,padding:12,minWidth:0,maxHeight:mobile?320:'none',overflowY:mobile?'auto':'visible'}}>
                <div style={{fontWeight:700,color:'#fff',padding:8}}>Tabeller</div>
                {loading && tables.length === 0 && <div style={{padding:8,color:'#8294ad',fontSize:12}}>Indlæser tabeller…</div>}
                {tablesError && <div style={{margin:'6px 0',padding:9,borderRadius:8,background:'#3a1420',border:'1px solid #7f1d35',color:'#fecdd3',fontSize:11,wordBreak:'break-word'}}>{tablesError}<button onClick={loadTables} style={{display:'block',marginTop:7,background:'#18283d',border:'1px solid #30445e',borderRadius:7,padding:'6px 9px',color:'#fff'}}>Prøv igen</button></div>}
                {!loading && !tablesError && tables.length === 0 && <div style={{padding:8,color:'#8294ad',fontSize:12}}>Ingen tabeller fundet i databasen.</div>}
                {tables.map(t => <button key={t.name} disabled={mutationBusy} onClick={()=>{ if (t.name !== table) { rowRequest.current++; setRows([]); setColumns([]); setPrimaryKeys([]); setTable(t.name); } }} style={{width:'100%',textAlign:'left',marginTop:5,padding:10,borderRadius:9,border:'1px solid '+(table===t.name?'#22d3ee':'#26384f'),background:table===t.name?'#123149':'#0c1727',color:'#dbeafe'}}>{t.name}<small style={{display:'block',opacity:.55}}>{t.rows} rækker</small></button>)}
            </aside>
            <main style={{background:'#101c2d',border:'1px solid #243650',borderRadius:16,padding:mobile?10:14,minWidth:0,width:'100%',boxSizing:'border-box'}}>
                <div style={{display:'grid',gridTemplateColumns:mobile?'repeat(3,minmax(0,1fr))':'repeat(3,max-content)',gap:8,marginBottom:14,width:'100%'}}>
                    <button disabled={mutationBusy} onClick={()=>setMode('browse')} style={{background:mode==='browse'?'#0891b2':'#18283d',border:'1px solid #30445e',borderRadius:9,padding:mobile?'9px 6px':'9px 13px',color:'#fff',fontSize:mobile?11:13,whiteSpace:'nowrap'}}>Tabeldata</button>
                    <button disabled={mutationBusy} onClick={()=>setMode('sql')} style={{background:mode==='sql'?'#6d4aff':'#18283d',border:'1px solid #30445e',borderRadius:9,padding:mobile?'9px 6px':'9px 13px',color:'#fff',fontSize:mobile?11:13,whiteSpace:'nowrap'}}>SQL Editor</button>
                    <button disabled={mutationBusy} onClick={()=>setMode('import')} style={{background:mode==='import'?'#6d4aff':'#18283d',border:'1px solid #30445e',borderRadius:9,padding:mobile?'9px 6px':'9px 13px',color:'#fff',fontSize:mobile?11:13,whiteSpace:'nowrap'}}>Importér .sql</button>
                </div>
                {mode==='sql' ? <div>
                    <div style={{color:'#fff',fontWeight:700,fontSize:16,marginBottom:8}}>SQL Editor</div>
                    <textarea value={sql} onChange={e=>setSql(e.target.value)} spellCheck={false} style={{width:'100%',minHeight:220,resize:'vertical',boxSizing:'border-box',background:'#050b13',border:'1px solid #30445e',borderRadius:10,padding:14,color:'#dbeafe',fontFamily:'monospace',fontSize:13}} />
                    <div style={{display:'flex',gap:8,marginTop:10}}><button disabled={runningSql || mutationBusy} onClick={runSql} style={{background:'#6d4aff',border:0,borderRadius:9,padding:'10px 16px',color:'#fff'}}>{runningSql?'Kører…':'▶ Kør SQL'}</button><button onClick={()=>setSql('')} style={{background:'#18283d',border:'1px solid #30445e',borderRadius:9,padding:'10px 16px',color:'#fff'}}>Ryd</button></div>
                    {sqlError && <div style={{marginTop:12,padding:12,borderRadius:9,background:'#3a1420',border:'1px solid #7f1d35',color:'#fecdd3',whiteSpace:'pre-wrap'}}>{sqlError}</div>}
                    {sqlResult && <div style={{marginTop:12,padding:12,borderRadius:9,background:'#0a1724',border:'1px solid #28405d',color:'#cbd5e1',overflowX:'auto'}}><b style={{color:'#86efac'}}>SQL udført</b> · {sqlResult.meta?.affected_rows ?? 0} påvirket · {sqlResult.meta?.duration_ms ?? 0} ms{sqlResult.data?.length>0 && <table style={{width:'100%',marginTop:12,borderCollapse:'collapse',fontSize:12}}><thead><tr>{Object.keys(sqlResult.data[0]).map(k=><th key={k} style={{textAlign:'left',padding:8,borderBottom:'1px solid #30445e'}}>{k}</th>)}</tr></thead><tbody>{sqlResult.data.map((r:any,i:number)=><tr key={i}>{Object.keys(r).map(k=><td key={k} style={{padding:8,borderBottom:'1px solid #1c2b3f',whiteSpace:'nowrap'}}>{r[k]===null?'NULL':String(r[k])}</td>)}</tr>)}</tbody></table>}</div>}
                </div> : mode==='import' ? <div>
                    <div style={{color:'#fff',fontWeight:700,fontSize:16}}>Importér SQL-fil</div><div style={{color:'#8294ad',fontSize:12,margin:'6px 0 16px'}}>Vælg en .sql-fil på op til 10 MB. Den køres med denne databases bruger. Tag backup først: DDL kan gennemføre dele af importen, selv hvis en senere kommando fejler.</div>
                    <label style={{display:'block',padding:28,border:'1px dashed #3b526f',borderRadius:12,textAlign:'center',color:'#dbeafe',background:'#0a1422',cursor:'pointer'}}>{importing?'Importerer…':'Vælg .sql-fil'}<input disabled={importing || mutationBusy} type="file" accept=".sql,text/sql,application/sql" onChange={e=>importSql(e.target.files?.[0])} style={{display:'none'}} /></label>
                    {sqlError && <div style={{marginTop:12,padding:12,borderRadius:9,background:'#3a1420',border:'1px solid #7f1d35',color:'#fecdd3',whiteSpace:'pre-wrap'}}>{sqlError}</div>}
                    {sqlResult && <div style={{marginTop:12,padding:12,borderRadius:9,background:'#0b2a21',border:'1px solid #166534',color:'#bbf7d0'}}>Import gennemført{sqlResult.meta?.filename?' · '+sqlResult.meta.filename:''}{sqlResult.meta?.duration_ms!=null?' · '+sqlResult.meta.duration_ms+' ms':''}</div>}
                </div> : !table ? <div style={{padding:30,textAlign:'center',color:'#8294ad'}}>{loading?'Indlæser…':'Vælg en tabel til venstre'}</div> : <>
                    <div style={{display:'flex',gap:8,flexWrap:'wrap',marginBottom:12}}>
                        <input value={search} onChange={e=>setSearch(e.target.value)} onKeyDown={e=>e.key==='Enter'&&searchRows()} placeholder="Søg i tabellen…" style={{flex:1,minWidth:180,background:'#0a1422',border:'1px solid #30445e',borderRadius:9,padding:'10px 12px',color:'#fff'}} />
                        <button disabled={mutationBusy} onClick={searchRows} style={{background:'#0891b2',border:0,borderRadius:9,padding:'10px 15px',color:'#fff'}}>Søg</button>
                        <button onClick={add} disabled={mutationBusy || rowsLoading || !columns.length} style={{background:'#6d4aff',border:0,borderRadius:9,padding:'10px 15px',color:'#fff'}}>+ Ny række</button>
                    </div>
                    {rowsError && <div role="alert" style={{padding:10,color:'#fecdd3',background:'#3a1420',borderRadius:8,marginBottom:10}}>{rowsError}</div>}
                    {rowsLoading && <div style={{padding:8,color:'#8294ad'}}>Indlæser rækker…</div>}
                    {!rowsLoading && !rowsError && !rows.length && <div style={{padding:8,color:'#8294ad'}}>Ingen rækker fundet.</div>}
                    <div style={{overflowX:'auto'}}>
                        <table style={{width:'100%',borderCollapse:'collapse',fontSize:12,color:'#cbd5e1'}}>
                            <thead><tr>{columns.map(c=><th key={c.Field} style={{textAlign:'left',padding:10,borderBottom:'1px solid #30445e'}}>{c.Field}<small style={{display:'block',opacity:.45}}>{c.Type}</small></th>)}<th/></tr></thead>
                            <tbody>{rows.map((row,i)=><tr key={i}>{columns.map(c=><td key={c.Field} style={{padding:10,borderBottom:'1px solid #1c2b3f',whiteSpace:'nowrap',maxWidth:240,overflow:'hidden',textOverflow:'ellipsis'}}>{row[c.Field]===null?<i>NULL</i>:String(row[c.Field])}</td>)}<td style={{whiteSpace:'nowrap',padding:'7px 8px',borderBottom:'1px solid #1c2b3f'}}>
                                    <div style={{display:'flex',gap:6,alignItems:'center',justifyContent:'flex-end'}}>
                                        <button
                                            onClick={()=>edit(row)}
                                            title="Rediger række"
                                            aria-label="Rediger række"
                                            disabled={mutationBusy || !primary || rowsLoading}
                                            style={{display:'inline-flex',alignItems:'center',justifyContent:'center',gap:6,minWidth:74,height:32,padding:'0 10px',borderRadius:8,border:'1px solid #2563eb',background:'#172554',color:'#bfdbfe',fontSize:11,fontWeight:700,cursor:primary?'pointer':'not-allowed',opacity:primary?1:.45}}
                                        >
                                            <span style={{fontSize:13}}>✎</span><span>Rediger</span>
                                        </button>
                                        <button
                                            onClick={()=>remove(row)}
                                            title="Slet række"
                                            aria-label="Slet række"
                                            disabled={mutationBusy || !primary || rowsLoading}
                                            style={{display:'inline-flex',alignItems:'center',justifyContent:'center',gap:6,minWidth:62,height:32,padding:'0 10px',borderRadius:8,border:'1px solid #7f1d1d',background:'#3a1420',color:'#fecaca',fontSize:11,fontWeight:700,cursor:primary?'pointer':'not-allowed',opacity:primary?1:.45}}
                                        >
                                            <span style={{fontSize:13}}>🗑</span><span>Slet</span>
                                        </button>
                                    </div>
                                </td></tr>)}</tbody>
                        </table>
                    </div>
                    <div style={{display:'flex',alignItems:'center',justifyContent:'space-between',flexWrap:'wrap',gap:8,marginTop:12,color:'#cbd5e1',fontSize:12}}>
                        <span>{total ? (page - 1) * perPage + 1 : 0}–{Math.min(page * perPage, total)} af {total} rækker</span>
                        <select aria-label="Rækker pr. side" value={perPage} disabled={mutationBusy || rowsLoading} onChange={e=>{ const size = Number(e.target.value); setPerPage(size); loadRows(table, 1, appliedSearch, size); }} style={{background:'#18283d',color:'#fff',padding:6,borderRadius:6}}>{[1,10,25,50,100].map(size=><option key={size} value={size}>{size} pr. side</option>)}</select>
                        <div style={{display:'flex',gap:8,alignItems:'center'}}><button disabled={mutationBusy || rowsLoading || page <= 1} onClick={()=>loadRows(table,page-1)}>← Forrige</button><span>Side {page} / {Math.max(1,Math.ceil(total/perPage))}</span><button disabled={mutationBusy || rowsLoading || page * perPage >= total} onClick={()=>loadRows(table,page+1)}>Næste →</button></div>
                    </div>
                </>}
            </main>
        </div>
    </div>;
};
