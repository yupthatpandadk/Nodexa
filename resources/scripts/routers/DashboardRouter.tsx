import React from 'react';
import { Route, Switch } from 'react-router-dom';
import DashboardContainer from '@/components/dashboard/DashboardContainer';
import { NotFound } from '@/components/elements/ScreenBlock';
import TransitionRouter from '@/TransitionRouter';
import { useLocation } from 'react-router';
import Spinner from '@/components/elements/Spinner';
import routes from '@/routers/routes';
import PanelShell, { ShellLink, ShellNav, SideHeading } from '@/components/layout/PanelShell';
import {
    faCreditCard,
    faHome,
    faKey,
    faLifeRing,
    faList,
    faServer,
    faShoppingCart,
    faTerminal,
    faUserCircle,
} from '@fortawesome/free-solid-svg-icons';

const accountIcons: Record<string, ShellLink['icon']> = {
    '/': faUserCircle,
    '/api': faKey,
    '/ssh': faTerminal,
    '/activity': faList,
};

const accountLabels: Record<string, string> = {
    '/': 'Min konto',
    '/api': 'API-nøgler',
    '/ssh': 'SSH-nøgler',
    '/activity': 'Aktivitet',
};

export default () => {
    const location = useLocation();
    const onAccount = location.pathname.startsWith('/account');

    const accountLinks: ShellLink[] = routes.account
        .filter((route) => !!route.name)
        .map(({ path, name, exact = false }) => ({
            to: `/account/${path}`.replace('//', '/'),
            label: accountLabels[path] || name || path,
            icon: accountIcons[path] || faUserCircle,
            exact,
        }));

    const sidebar = (
        <>
            <ShellNav links={[{ to: '/panel', label: 'Mine servere', icon: faServer, exact: true }]} />
            <SideHeading>Konto</SideHeading>
            <ShellNav links={accountLinks} />
            <SideHeading>Kundeområde</SideHeading>
            <ShellNav
                links={[
                    { to: '/client', label: 'Oversigt', icon: faHome, external: true },
                    { to: '/client/billing', label: 'Fakturaer', icon: faCreditCard, external: true },
                    { to: '/client/tickets', label: 'Support', icon: faLifeRing, external: true },
                    { to: '/hosting', label: 'Bestil ny service', icon: faShoppingCart, external: true },
                ]}
            />
        </>
    );

    const crumb = onAccount ? (
        <>
            Konto / <b>{accountLinks.find((l) => location.pathname === l.to)?.label || 'Min konto'}</b>
        </>
    ) : (
        <b>Mine servere</b>
    );

    return (
        <PanelShell sidebar={sidebar} crumb={crumb}>
            <TransitionRouter>
                <React.Suspense fallback={<Spinner centered />}>
                    <Switch location={location}>
                        <Route path={['/', '/panel']} exact>
                            <DashboardContainer />
                        </Route>
                        {routes.account.map(({ path, component: Component }) => (
                            <Route key={path} path={`/account/${path}`.replace('//', '/')} exact>
                                <Component />
                            </Route>
                        ))}
                        <Route path={'*'}>
                            <NotFound />
                        </Route>
                    </Switch>
                </React.Suspense>
            </TransitionRouter>
        </PanelShell>
    );
};
