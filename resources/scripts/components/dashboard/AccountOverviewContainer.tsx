import React from 'react';
import { useLocation, Link } from 'react-router-dom';
import styled from 'styled-components/macro';
import tw from 'twin.macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { IconDefinition } from '@fortawesome/fontawesome-svg-core';
import {
    faArrowRight,
    faCalendarAlt,
    faCamera,
    faCheckCircle,
    faCode,
    faEnvelope,
    faExclamationTriangle,
    faHistory,
    faKey,
    faLock,
    faShieldAlt,
    faStar,
} from '@fortawesome/free-solid-svg-icons';
import PageContentBlock from '@/components/elements/PageContentBlock';
import FlashMessageRender from '@/components/FlashMessageRender';
import MessageBox from '@/components/MessageBox';
import Avatar from '@/components/Avatar';
import UpdatePasswordForm from '@/components/dashboard/forms/UpdatePasswordForm';
import UpdateEmailAddressForm from '@/components/dashboard/forms/UpdateEmailAddressForm';
import ConfigureTwoFactorForm from '@/components/dashboard/forms/ConfigureTwoFactorForm';
import { useStoreState } from '@/state/hooks';

const accent = 'var(--nodexa-panel-accent, #f97316)';
const border = 'var(--nodexa-panel-border, #23232a)';
const card = 'var(--nodexa-panel-card, #111114)';
const surface = 'var(--nodexa-panel-surface, #0c0c0f)';
const good = '#4ade80';
const warn = '#facc15';
const onAccent = 'rgb(var(--nodexa-react-on-accent, 28 10 0))';

const Shell = styled.div`
    display: grid;
    gap: 18px;
    margin-top: 6px;
`;

const Head = styled.div`
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 14px;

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

const PrimaryLink = styled.a`
    display: inline-flex;
    align-items: center;
    gap: 9px;
    height: 44px;
    padding: 0 17px;
    border-radius: 10px;
    background: ${accent};
    color: ${onAccent};
    font-size: 14px;
    font-weight: 700;
    text-decoration: none;

    &:hover {
        filter: brightness(1.08);
    }
`;

const Hero = styled.section`
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: clamp(14px, 2.4vw, 24px);
    padding: clamp(18px, 3vw, 26px);
    border: 1px solid ${border};
    border-radius: 18px;
    background: radial-gradient(110% 120% at 100% 0%, color-mix(in srgb, ${accent} 16%, transparent), transparent 58%),
        ${card};

    @media (max-width: 900px) {
        grid-template-columns: auto minmax(0, 1fr);
    }

    @media (max-width: 560px) {
        grid-template-columns: minmax(0, 1fr);
    }
`;

const AvatarWrap = styled.a`
    position: relative;
    display: block;
    width: 84px;
    height: 84px;
    padding: 3px;
    border-radius: 50%;
    background: linear-gradient(140deg, ${accent}, color-mix(in srgb, ${accent} 35%, #a855f7));

    & > span:first-child {
        display: block;
        overflow: hidden;
        width: 78px;
        height: 78px;
        border-radius: 50%;
        background: ${surface};
    }

    & .camera {
        position: absolute;
        right: -2px;
        bottom: -2px;
        display: grid;
        place-items: center;
        width: 30px;
        height: 30px;
        border: 3px solid ${card};
        border-radius: 50%;
        background: ${accent};
        color: ${onAccent};
        font-size: 12px;
        transition: transform 0.15s ease;
    }

    &:hover .camera {
        transform: scale(1.08);
    }
`;

const Identity = styled.div`
    min-width: 0;

    & h2 {
        margin: 0;
        font-size: clamp(20px, 2.4vw, 26px);
        font-weight: 700;
        letter-spacing: -0.02em;
        color: #fafafa;
        overflow-wrap: anywhere;
    }

    & > p {
        margin: 4px 0 0;
        font-size: 14px;
        color: #a1a1aa;
        overflow-wrap: anywhere;
    }
`;

const Chips = styled.ul`
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin: 12px 0 0;
    padding: 0;
    list-style: none;

    & li {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 10px;
        border: 1px solid ${border};
        border-radius: 999px;
        background: color-mix(in srgb, ${surface} 70%, transparent);
        font-size: 12px;
        font-weight: 600;
        color: #e4e4e7;
    }

    & svg {
        font-size: 11px;
        color: ${accent};
    }
`;

const Status = styled.div<{ $ok: boolean }>`
    display: flex;
    align-items: center;
    gap: 11px;
    max-width: 260px;
    padding: 13px 15px;
    border: 1px solid color-mix(in srgb, ${({ $ok }) => ($ok ? good : warn)} 32%, ${border});
    border-radius: 14px;
    background: ${surface};

    & .nx-acc-icon {
        display: grid;
        flex: 0 0 40px;
        place-items: center;
        height: 40px;
        border-radius: 11px;
        color: ${({ $ok }) => ($ok ? good : warn)};
        background: color-mix(in srgb, ${({ $ok }) => ($ok ? good : warn)} 14%, ${card});
    }

    & strong,
    & small {
        display: block;
    }

    & strong {
        font-size: 14px;
        color: #fafafa;
    }

    & small {
        margin-top: 1px;
        font-size: 12px;
        line-height: 1.35;
        color: #a1a1aa;
    }

    @media (max-width: 900px) {
        grid-column: 1 / -1;
        max-width: none;
    }
`;

const Columns = styled.div`
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 16px;
    align-items: start;

    & > div {
        display: grid;
        gap: 16px;
    }

    @media (max-width: 900px) {
        grid-template-columns: minmax(0, 1fr);
    }
`;

const Card = styled.section`
    position: relative;
    border: 1px solid ${border};
    border-radius: 16px;
    background: ${card};
`;

const CardHead = styled.header`
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 18px;
    border-bottom: 1px solid ${border};

    & .nx-acc-icon {
        display: grid;
        flex: 0 0 36px;
        place-items: center;
        height: 36px;
        border-radius: 10px;
        color: ${accent};
        background: color-mix(in srgb, ${accent} 13%, ${card});
        font-size: 14px;
    }

    & h2 {
        margin: 0;
        font-size: 15px;
        font-weight: 650;
        color: #fafafa;
    }

    & p {
        margin: 2px 0 0;
        font-size: 12.5px;
        color: #a1a1aa;
    }

    & .badge {
        margin-left: auto;
        flex: none;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 9px;
        border-radius: 7px;
        font-size: 11.5px;
        font-weight: 650;
    }

    & .badge::before {
        content: '';
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: currentColor;
    }

    & .badge.good {
        color: ${good};
        background: color-mix(in srgb, ${good} 14%, ${card});
    }

    & .badge.warn {
        color: ${warn};
        background: color-mix(in srgb, ${warn} 13%, ${card});
    }
`;

const CardBody = styled.div`
    padding: 18px;

    & label {
        color: #d4d4d8;
    }

    & form > div + div {
        margin-top: 16px;
    }
`;

const Tools = styled.nav`
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;

    & a {
        display: flex;
        align-items: center;
        gap: 12px;
        min-height: 68px;
        padding: 12px 14px;
        border: 1px solid ${border};
        border-radius: 14px;
        background: ${card};
        text-decoration: none;
        transition: border-color 0.15s ease, transform 0.15s ease;
    }

    & a:hover {
        border-color: color-mix(in srgb, ${accent} 45%, ${border});
        transform: translateY(-1px);
    }

    & .nx-acc-icon {
        display: grid;
        flex: 0 0 36px;
        place-items: center;
        height: 36px;
        border-radius: 10px;
        color: ${accent};
        background: color-mix(in srgb, ${accent} 13%, ${card});
    }

    & .copy {
        flex: 1;
        min-width: 0;
    }

    & strong,
    & small {
        display: block;
    }

    & strong {
        font-size: 14px;
        color: #fafafa;
    }

    & small {
        font-size: 12px;
        color: #a1a1aa;
    }

    & .arrow {
        font-size: 12px;
        color: #71717a;
    }

    @media (max-width: 700px) {
        grid-template-columns: minmax(0, 1fr);
    }
`;

const Section = ({
    icon,
    title,
    description,
    badge,
    flashKey,
    children,
}: {
    icon: IconDefinition;
    title: string;
    description: string;
    badge?: { text: string; ok: boolean };
    flashKey?: string;
    children: React.ReactNode;
}) => (
    <Card>
        <CardHead>
            <span className={'nx-acc-icon'}>
                <FontAwesomeIcon icon={icon} />
            </span>
            <div>
                <h2>{title}</h2>
                <p>{description}</p>
            </div>
            {badge && <span className={`badge ${badge.ok ? 'good' : 'warn'}`}>{badge.text}</span>}
        </CardHead>
        <CardBody>
            {flashKey && <FlashMessageRender byKey={flashKey} css={tw`mb-4`} />}
            {children}
        </CardBody>
    </Card>
);

const formatDate = (date?: Date) => {
    if (!date || isNaN(date.getTime())) return null;

    try {
        return date.toLocaleDateString('da-DK', { day: 'numeric', month: 'short', year: 'numeric' });
    } catch {
        return date.toISOString().slice(0, 10);
    }
};

export default () => {
    const { state } = useLocation<undefined | { twoFactorRedirect?: boolean }>();
    const user = useStoreState((s) => s.user.data!);
    const profileUrl = '/client/profile';
    const since = formatDate(user.createdAt);

    return (
        <PageContentBlock title={'Min konto'}>
            <Shell>
                <Head>
                    <div>
                        <h1>Min konto</h1>
                        <p>Adgangskode, e-mail og login-sikkerhed for din Nodexa-konto.</p>
                    </div>
                    <PrimaryLink href={profileUrl}>
                        <FontAwesomeIcon icon={faCamera} /> Profil og billede
                    </PrimaryLink>
                </Head>

                {state?.twoFactorRedirect && (
                    <MessageBox title={'2FA er påkrævet'} type={'error'}>
                        Din konto skal have tofaktorgodkendelse slået til, før du kan fortsætte.
                    </MessageBox>
                )}

                <Hero aria-label={'Din konto'}>
                    <AvatarWrap href={profileUrl} title={'Skift profilbillede'}>
                        <span>
                            <Avatar.User size={78} />
                        </span>
                        <span className={'camera'} aria-hidden>
                            <FontAwesomeIcon icon={faCamera} />
                        </span>
                    </AvatarWrap>
                    <Identity>
                        <h2>{user.name || user.username}</h2>
                        <p>
                            @{user.username} · {user.email}
                        </p>
                        <Chips>
                            {since && (
                                <li>
                                    <FontAwesomeIcon icon={faCalendarAlt} /> Oprettet {since}
                                </li>
                            )}
                            {user.rootAdmin && (
                                <li>
                                    <FontAwesomeIcon icon={faStar} /> Administrator
                                </li>
                            )}
                        </Chips>
                    </Identity>
                    <Status $ok={user.useTotp}>
                        <span className={'nx-acc-icon'}>
                            <FontAwesomeIcon icon={user.useTotp ? faCheckCircle : faExclamationTriangle} />
                        </span>
                        <span>
                            <strong>{user.useTotp ? 'Godt beskyttet' : 'Kan forbedres'}</strong>
                            <small>
                                {user.useTotp ? '2FA er slået til på din konto' : 'Slå 2FA til for at sikre din konto'}
                            </small>
                        </span>
                    </Status>
                </Hero>

                <Columns>
                    <div>
                        <Section
                            icon={faLock}
                            title={'Adgangskode'}
                            description={'Skift den adgangskode, du logger ind med.'}
                            flashKey={'account:password'}
                        >
                            <UpdatePasswordForm />
                        </Section>
                    </div>
                    <div>
                        <Section
                            icon={faShieldAlt}
                            title={'Tofaktorgodkendelse'}
                            description={'En ekstra kode fra din telefon ved login.'}
                            badge={{ text: user.useTotp ? 'Aktiveret' : 'Ikke aktiveret', ok: user.useTotp }}
                        >
                            <ConfigureTwoFactorForm />
                        </Section>
                        <Section
                            icon={faEnvelope}
                            title={'E-mailadresse'}
                            description={'Bruges til login, fakturaer og beskeder fra os.'}
                            flashKey={'account:email'}
                        >
                            <UpdateEmailAddressForm />
                        </Section>
                    </div>
                </Columns>

                <Tools aria-label={'Kontoværktøjer'}>
                    <Link to={'/account/api'}>
                        <span className={'nx-acc-icon'}>
                            <FontAwesomeIcon icon={faCode} />
                        </span>
                        <span className={'copy'}>
                            <strong>API-nøgler</strong>
                            <small>Adgang for scripts og værktøjer</small>
                        </span>
                        <FontAwesomeIcon className={'arrow'} icon={faArrowRight} />
                    </Link>
                    <Link to={'/account/ssh'}>
                        <span className={'nx-acc-icon'}>
                            <FontAwesomeIcon icon={faKey} />
                        </span>
                        <span className={'copy'}>
                            <strong>SSH-nøgler</strong>
                            <small>Log ind på SFTP uden adgangskode</small>
                        </span>
                        <FontAwesomeIcon className={'arrow'} icon={faArrowRight} />
                    </Link>
                    <Link to={'/account/activity'}>
                        <span className={'nx-acc-icon'}>
                            <FontAwesomeIcon icon={faHistory} />
                        </span>
                        <span className={'copy'}>
                            <strong>Aktivitetslog</strong>
                            <small>Logins og ændringer på kontoen</small>
                        </span>
                        <FontAwesomeIcon className={'arrow'} icon={faArrowRight} />
                    </Link>
                </Tools>
            </Shell>
        </PageContentBlock>
    );
};
