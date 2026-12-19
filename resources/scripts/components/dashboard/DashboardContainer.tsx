import React, { useEffect, useState } from 'react';
import { Server } from '@/api/server/getServer';
import getServers from '@/api/getServers';
import ServerRow from '@/components/dashboard/ServerRow';
import Spinner from '@/components/elements/Spinner';
import PageContentBlock from '@/components/elements/PageContentBlock';
import useFlash from '@/plugins/useFlash';
import { useStoreState } from 'easy-peasy';
import { usePersistedState } from '@/plugins/usePersistedState';
import Switch from '@/components/elements/Switch';
import useSWR from 'swr';
import { PaginatedResult } from '@/api/http';
import Pagination from '@/components/elements/Pagination';
import { useLocation } from 'react-router-dom';
import styled from 'styled-components/macro';

const DashboardShell = styled.div`
    display: grid;
    gap: 20px;
`;
const Head = styled.div`
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 16px;
    & h1 {
        margin: 0;
        font-size: clamp(24px, 3vw, 30px);
        font-weight: 700;
        letter-spacing: -0.025em;
        color: #fafafa;
    }
    & p {
        margin: 6px 0 0;
        font-size: 14px;
        color: #a1a1aa;
    }
`;
const OrderLink = styled.a`
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 44px;
    padding: 0 18px;
    border-radius: 10px;
    background: var(--nodexa-panel-accent, #f97316);
    color: #1c0a00;
    font-weight: 700;
    font-size: 14px;
    text-decoration: none;
    &:hover {
        filter: brightness(1.08);
    }
`;
const Stats = styled.div`
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    gap: 14px;
`;
const StatCard = styled.div`
    padding: 18px 20px;
    border-radius: 16px;
    border: 1px solid var(--nodexa-panel-border, #23232a);
    background: radial-gradient(
            120% 90% at 100% 0%,
            color-mix(in srgb, var(--nodexa-panel-accent, #f97316) 13%, transparent),
            transparent 55%
        ),
        var(--nodexa-panel-card, #111114);
    & span {
        display: block;
        font-size: 13px;
        color: #d4d4d8;
    }
    & strong {
        display: block;
        margin-top: 8px;
        font-size: 26px;
        font-weight: 700;
        color: #fafafa;
    }
`;
const Toolbar = styled.div`
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    & h2 {
        margin: 0;
        font-size: 15px;
        font-weight: 600;
        color: #fafafa;
    }
`;
const Grid = styled.div`
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(320px, 100%), 1fr));
    gap: 14px;
`;
const EmptyState = styled.div`
    padding: 44px 20px;
    border-radius: 16px;
    border: 1px dashed #3f3f46;
    text-align: center;
    & h2 {
        margin: 0 0 6px;
        font-size: 17px;
        color: #fafafa;
    }
    & p {
        margin: 0 auto;
        max-width: 420px;
        font-size: 14px;
        color: #a1a1aa;
    }
`;
const AdminFilter = styled.label`
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 12px;
    color: #a1a1aa;
`;

export default () => {
    const { search } = useLocation();
    const defaultPage = Number(new URLSearchParams(search).get('page') || '1');

    const [page, setPage] = useState(!isNaN(defaultPage) && defaultPage > 0 ? defaultPage : 1);
    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const uuid = useStoreState((state) => state.user.data!.uuid);
    const rootAdmin = useStoreState((state) => state.user.data!.rootAdmin);
    const [showOnlyAdmin, setShowOnlyAdmin] = usePersistedState(`${uuid}:show_all_servers`, false);

    const { data: servers, error } = useSWR<PaginatedResult<Server>>(
        ['/api/client/servers', showOnlyAdmin && rootAdmin, page],
        () => getServers({ page, type: showOnlyAdmin && rootAdmin ? 'admin' : undefined })
    );

    useEffect(() => {
        setPage(1);
    }, [showOnlyAdmin]);

    useEffect(() => {
        if (!servers) return;
        if (servers.pagination.currentPage > 1 && !servers.items.length) {
            setPage(1);
        }
    }, [servers?.pagination.currentPage]);

    useEffect(() => {
        // Don't use react-router to handle changing this part of the URL, otherwise it
        // triggers a needless re-render. We just want to track this in the URL incase the
        // user refreshes the page.
        const dashboardPath = window.location.pathname.startsWith('/panel') ? '/panel' : '/';
        window.history.replaceState(null, document.title, `${dashboardPath}${page <= 1 ? '' : `?page=${page}`}`);
    }, [page]);

    useEffect(() => {
        if (error) clearAndAddHttpError({ key: 'dashboard', error });
        if (!error) clearFlashes('dashboard');
    }, [error]);

    return (
        <PageContentBlock title={'Mine servere'} showFlashKey={'dashboard'}>
            <DashboardShell>
                <Head>
                    <div>
                        <h1>Mine servere</h1>
                        <p>Konsol, filer, backups og indstillinger for alle dine servere.</p>
                    </div>
                    <OrderLink href={'/hosting'}>Bestil ny server</OrderLink>
                </Head>

                <Stats>
                    <StatCard>
                        <span>{showOnlyAdmin && rootAdmin ? 'Servere på platformen' : 'Dine servere'}</span>
                        <strong>{servers ? servers.pagination.total : '—'}</strong>
                    </StatCard>
                    <StatCard>
                        <span>Viser side</span>
                        <strong>
                            {servers
                                ? `${servers.pagination.currentPage} af ${Math.max(1, servers.pagination.totalPages)}`
                                : '—'}
                        </strong>
                    </StatCard>
                    <StatCard>
                        <span>Konto</span>
                        <strong style={{ fontSize: 18, marginTop: 14 }}>{rootAdmin ? 'Administrator' : 'Kunde'}</strong>
                    </StatCard>
                </Stats>

                <Toolbar>
                    <h2>{showOnlyAdmin && rootAdmin ? 'Alle servere på platformen' : 'Alle dine servere'}</h2>
                    {rootAdmin && (
                        <AdminFilter>
                            {showOnlyAdmin ? 'Viser alle servere' : 'Kun dine servere'}
                            <Switch
                                name={'show_all_servers'}
                                defaultChecked={showOnlyAdmin}
                                onChange={() => setShowOnlyAdmin((s) => !s)}
                            />
                        </AdminFilter>
                    )}
                </Toolbar>

                {!servers ? (
                    <Spinner centered size={'large'} />
                ) : (
                    <Pagination data={servers} onPageSelect={setPage}>
                        {({ items }) =>
                            items.length > 0 ? (
                                <Grid>
                                    {items.map((server) => (
                                        <ServerRow key={server.uuid} server={server} />
                                    ))}
                                </Grid>
                            ) : (
                                <EmptyState>
                                    <h2>{showOnlyAdmin ? 'Ingen andre servere' : 'Ingen servere endnu'}</h2>
                                    <p>
                                        {showOnlyAdmin
                                            ? 'Der er ingen andre servere at vise.'
                                            : 'Når din første server er oprettet, vises den her med status og forbrug.'}
                                    </p>
                                </EmptyState>
                            )
                        }
                    </Pagination>
                )}
            </DashboardShell>
        </PageContentBlock>
    );
};
