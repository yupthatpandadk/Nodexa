import React, { forwardRef } from 'react';
import { Form } from 'formik';
import { Link } from 'react-router-dom';
import styled, { css } from 'styled-components/macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faBolt, faHdd, faShieldAlt, faSignal } from '@fortawesome/free-solid-svg-icons';
import FlashMessageRender from '@/components/FlashMessageRender';
import tw from 'twin.macro';
import { Btn, c, mix } from '@/components/server/v3ui';

/*
 * Shared frame for login, registration, password reset and the 2FA checkpoint,
 * in the Nodexa V3 style. Colours follow the active site theme.
 */

type Props = React.DetailedHTMLProps<React.FormHTMLAttributes<HTMLFormElement>, HTMLFormElement> & {
    title?: string;
    subtitle?: string;
};

const Shell = styled.div`
    width: min(1040px, calc(100% - 32px));
    margin: 0 auto;
    padding: 40px 0 24px;
    color: ${c.text};
`;

const Brand = styled.div`
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 10px;
    margin-bottom: 28px;
    text-align: center;

    & .mark {
        width: 52px;
        height: 52px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 15px;
        font-size: 22px;
        font-weight: 800;
        color: ${c.onAccent};
        background: ${c.accent};
        box-shadow: 0 12px 34px ${mix(c.accent, 40, 'transparent')};
    }

    & img {
        width: 60px;
        height: 60px;
        object-fit: contain;
    }

    & h1 {
        margin: 0;
        font-size: 26px;
        font-weight: 750;
        letter-spacing: -0.02em;
    }

    & p {
        margin: 0;
        font-size: 14px;
        color: ${c.muted};
    }
`;

const Card = styled.div`
    display: grid;
    grid-template-columns: minmax(0, 0.95fr) minmax(320px, 1.05fr);
    overflow: hidden;
    border-radius: 22px;
    border: 1px solid ${c.border};
    background: ${c.card};
    box-shadow: 0 30px 90px rgba(0, 0, 0, 0.45);

    @media (max-width: 820px) {
        grid-template-columns: 1fr;
    }
`;

const Aside = styled.div`
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 14px;
    padding: 40px;
    border-right: 1px solid ${c.border};
    background: radial-gradient(120% 90% at 0% 0%, ${mix(c.accent, 18, 'transparent')}, transparent 60%), ${c.surface};

    & .eyebrow {
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: ${c.accent};
    }

    & h2 {
        margin: 0;
        font-size: 28px;
        font-weight: 750;
        line-height: 1.15;
        letter-spacing: -0.02em;
    }

    & > p {
        margin: 0;
        font-size: 14px;
        line-height: 1.6;
        color: ${c.muted};
    }

    @media (max-width: 820px) {
        display: none;
    }
`;

const Features = styled.ul`
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin: 12px 0 0;
    padding: 0;
    list-style: none;

    & li {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 11px 12px;
        border-radius: 12px;
        border: 1px solid ${c.border};
        background: ${mix('#ffffff', 3, c.surface)};
        font-size: 13px;
        color: ${c.text};
    }

    & li svg {
        color: ${c.accent};
    }
`;

const Main = styled.div`
    padding: 40px;

    & > h2 {
        margin: 0;
        font-size: 22px;
        font-weight: 700;
        letter-spacing: -0.01em;
    }

    & > .lead {
        margin: 6px 0 26px;
        font-size: 14px;
        color: ${c.muted};
    }

    @media (max-width: 520px) {
        padding: 28px 22px;
    }
`;

const Footer = styled.p`
    margin: 22px 0 0;
    text-align: center;
    font-size: 12px;
    color: ${c.dim};
`;

/** Vertical stack of fields in an auth form. */
export const AuthStack = styled.div`
    display: grid;
    gap: 16px;
`;

/** Full-width submit button for auth forms. */
export const AuthSubmit = styled(Btn).attrs({ $variant: 'primary', $block: true, type: 'submit' })`
    height: 46px;
    margin-top: 6px;
    font-size: 14px;
`;

const linkStyles = css`
    font-size: 13px;
    font-weight: 500;
    color: ${c.muted};
    text-decoration: none;
    background: none;
    border: 0;
    padding: 0;
    cursor: pointer;

    &:hover {
        color: ${c.text};
    }
`;

export const AuthLink = styled(Link)`
    ${linkStyles};
`;

export const AuthTextButton = styled.button.attrs({ type: 'button' })`
    ${linkStyles};
`;

/** Centred row under the form for secondary links. */
export const AuthFooterRow = styled.div`
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 6px 18px;
    margin-top: 20px;
    font-size: 13px;
    color: ${c.muted};

    & a.accent {
        color: ${c.accent};
        font-weight: 600;
        text-decoration: none;
    }

    & a.accent:hover {
        text-decoration: underline;
    }
`;

const logo = () => document.querySelector<HTMLMetaElement>('meta[name="nodexa-logo"]')?.content;

export default forwardRef<HTMLFormElement, Props>(({ title, subtitle, ...props }, ref) => (
    <Shell>
        <Brand>
            {logo() ? <img src={logo()} alt={''} /> : <div className={'mark'}>N</div>}
            <h1>Nodexa</h1>
            <p>Din cloud. Dine servere. Ét kontrolpanel.</p>
        </Brand>
        <FlashMessageRender css={tw`mb-4`} />
        <Form {...props} ref={ref}>
            <Card>
                <Aside>
                    <span className={'eyebrow'}>Nodexa Cloud</span>
                    <h2>Alt samlet ét sted.</h2>
                    <p>Styr servere, filer, backups, databaser og netværk fra ét hurtigt og enkelt kontrolpanel.</p>
                    <Features>
                        <li>
                            <FontAwesomeIcon icon={faBolt} fixedWidth /> Hurtig adgang
                        </li>
                        <li>
                            <FontAwesomeIcon icon={faHdd} fixedWidth /> Automatiske backups
                        </li>
                        <li>
                            <FontAwesomeIcon icon={faShieldAlt} fixedWidth /> Sikker konto
                        </li>
                        <li>
                            <FontAwesomeIcon icon={faSignal} fixedWidth /> Live status
                        </li>
                    </Features>
                </Aside>
                <Main>
                    {title && <h2>{title}</h2>}
                    <p className={'lead'}>{subtitle || 'Fortsæt til dit Nodexa-kontrolpanel.'}</p>
                    {props.children}
                </Main>
            </Card>
        </Form>
        <Footer>&copy; {new Date().getFullYear()} Nodexa</Footer>
    </Shell>
));
