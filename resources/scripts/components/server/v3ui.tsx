import React from 'react';
import styled, { css } from 'styled-components/macro';
import { Field as FormikField, FieldProps } from 'formik';

/*
 * Shared Nodexa V3 building blocks for the server pages (console, files,
 * databases). Colours come from the active site theme (--nodexa-panel-*),
 * with the Ember palette as fallback, exactly like the panel shell.
 */

export const c = {
    bg: 'var(--nodexa-panel-bg, #09090b)',
    surface: 'var(--nodexa-panel-surface, #0c0c0f)',
    card: 'var(--nodexa-panel-card, #111114)',
    border: 'var(--nodexa-panel-border, #23232a)',
    accent: 'var(--nodexa-panel-accent, #f97316)',
    onAccent: 'var(--nx-on-accent, #0b0b0d)',
    text: '#fafafa',
    muted: '#a1a1aa',
    dim: '#71717a',
    good: '#22c55e',
    warn: '#f59e0b',
    bad: '#ef4444',
};

export const mix = (color: string, percent: number, base: string = c.card) =>
    `color-mix(in srgb, ${color} ${percent}%, ${base})`;

export type Tone = 'accent' | 'good' | 'warn' | 'bad' | 'mute';

export const toneColor = (tone: Tone = 'accent'): string =>
    tone === 'good' ? c.good : tone === 'warn' ? c.warn : tone === 'bad' ? c.bad : tone === 'mute' ? c.muted : c.accent;

export const Page = styled.div`
    display: grid;
    gap: 14px;
    min-width: 0;
    color: ${c.text};
`;

export const Card = styled.section`
    min-width: 0;
    border-radius: 16px;
    border: 1px solid ${c.border};
    background: linear-gradient(180deg, ${mix('#ffffff', 3)}, ${c.card});
    overflow: hidden;
`;

export const CardHead = styled.div`
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-height: 54px;
    padding: 12px 18px;
    border-bottom: 1px solid ${c.border};

    & h2 {
        margin: 0;
        font-size: 15px;
        font-weight: 600;
        letter-spacing: -0.01em;
        color: ${c.text};
    }

    & small {
        color: ${c.dim};
        font-size: 12px;
    }
`;

export const CardBody = styled.div`
    padding: 16px 18px;
`;

export const IconBadge = styled.span<{ $tone?: Tone; $size?: number }>`
    width: ${({ $size }) => $size || 40}px;
    height: ${({ $size }) => $size || 40}px;
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: ${({ $size }) => Math.round(($size || 40) * 0.28)}px;
    color: ${({ $tone }) => toneColor($tone)};
    background: ${({ $tone }) => mix(toneColor($tone), 15)};
    font-size: ${({ $size }) => Math.round(($size || 40) * 0.4)}px;
`;

export const Pill = styled.span<{ $tone?: Tone; $pulse?: boolean }>`
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 600;
    line-height: 1.4;
    white-space: nowrap;
    color: ${({ $tone }) => toneColor($tone)};
    background: ${({ $tone }) => mix(toneColor($tone), 13)};
    border: 1px solid ${({ $tone }) => mix(toneColor($tone), 30)};

    &::before {
        content: '';
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: currentColor;
        ${({ $pulse }) =>
            $pulse &&
            css`
                animation: nxPulse 1.4s ease-in-out infinite;
            `}
    }

    @keyframes nxPulse {
        50% {
            opacity: 0.35;
        }
    }
`;

const btnBase = css`
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 38px;
    padding: 0 15px;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
    text-decoration: none;
    transition: background 0.15s ease, border-color 0.15s ease, opacity 0.15s ease, transform 0.15s ease;

    &:disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }

    &:not(:disabled):active {
        transform: translateY(1px);
    }
`;

export const btnStyles = {
    primary: css`
        ${btnBase};
        color: ${c.onAccent};
        background: ${c.accent};
        border: 1px solid ${c.accent};
        &:not(:disabled):hover {
            background: ${mix(c.accent, 86, '#ffffff')};
        }
    `,
    soft: css`
        ${btnBase};
        color: ${c.text};
        background: ${mix('#ffffff', 5)};
        border: 1px solid ${c.border};
        &:not(:disabled):hover {
            border-color: ${mix(c.accent, 55, c.border)};
            background: ${mix('#ffffff', 8)};
        }
    `,
    danger: css`
        ${btnBase};
        color: #fecaca;
        background: ${mix(c.bad, 16)};
        border: 1px solid ${mix(c.bad, 40)};
        &:not(:disabled):hover {
            background: ${mix(c.bad, 26)};
        }
    `,
    good: css`
        ${btnBase};
        color: #04120a;
        background: ${c.good};
        border: 1px solid ${c.good};
        &:not(:disabled):hover {
            background: ${mix(c.good, 86, '#ffffff')};
        }
    `,
};

export const Btn = styled.button<{ $variant?: keyof typeof btnStyles; $icon?: boolean; $block?: boolean }>`
    ${({ $variant }) => btnStyles[$variant || 'soft']};
    ${({ $icon }) =>
        $icon &&
        css`
            width: 38px;
            padding: 0;
        `};
    ${({ $block }) =>
        $block &&
        css`
            width: 100%;
        `};
`;

export const Muted = styled.p`
    margin: 0;
    color: ${c.muted};
    font-size: 13px;
`;

export const Empty = styled.div`
    display: grid;
    place-items: center;
    gap: 10px;
    padding: 42px 18px;
    text-align: center;
    color: ${c.muted};
    font-size: 14px;
`;

export const Notice = styled.div<{ $tone?: Tone }>`
    display: flex;
    gap: 10px;
    align-items: flex-start;
    padding: 12px 14px;
    border-radius: 12px;
    font-size: 13px;
    color: ${({ $tone }) => ($tone === 'bad' ? '#fecaca' : $tone === 'good' ? '#bbf7d0' : '#fde68a')};
    background: ${({ $tone }) => mix(toneColor($tone || 'warn'), 12)};
    border: 1px solid ${({ $tone }) => mix(toneColor($tone || 'warn'), 35)};
`;

export const Meter = styled.div<{ $value: number }>`
    height: 5px;
    margin-top: 9px;
    border-radius: 999px;
    background: ${mix('#ffffff', 7)};
    overflow: hidden;

    &::after {
        content: '';
        display: block;
        height: 100%;
        width: ${({ $value }) => Math.max(0, Math.min(100, $value))}%;
        border-radius: inherit;
        background: ${({ $value }) => ($value > 90 ? c.bad : $value > 75 ? c.warn : c.accent)};
        transition: width 0.4s ease, background 0.3s ease;
    }
`;

export const Field = styled.label`
    display: grid;
    align-content: start;
    gap: 6px;
    min-width: 0;

    & > span {
        font-size: 12px;
        font-weight: 600;
        color: ${c.muted};
    }
`;

export const inputStyles = css`
    width: 100%;
    box-sizing: border-box;
    height: 40px;
    padding: 0 12px;
    border-radius: 10px;
    border: 1px solid ${c.border};
    background: ${c.bg};
    color: ${c.text};
    font-size: 13px;
    outline: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;

    &:focus {
        border-color: ${c.accent};
        box-shadow: 0 0 0 3px ${mix(c.accent, 22, 'transparent')};
    }

    &::placeholder {
        color: ${c.dim};
    }
`;

export const TextInput = styled.input`
    ${inputStyles};
`;

export const TextArea = styled.textarea`
    ${inputStyles};
    height: auto;
    min-height: 110px;
    padding: 10px 12px;
    line-height: 1.5;
    resize: vertical;
`;

const FieldHelp = styled.small<{ $error?: boolean }>`
    font-size: 12px;
    line-height: 1.45;
    color: ${({ $error }) => ($error ? '#fca5a5' : c.dim)};
`;

/**
 * A labelled input bound to Formik, in the V3 style. Shows the validation
 * error once the field has been touched, otherwise the description.
 */
export const FormField = ({
    name,
    label,
    description,
    multiline,
    ...props
}: {
    name: string;
    label: string;
    description?: React.ReactNode;
    multiline?: boolean;
} & Omit<React.InputHTMLAttributes<HTMLInputElement>, 'name'>) => (
    <FormikField name={name}>
        {({ field, meta }: FieldProps) => {
            const error = meta.touched && meta.error ? String(meta.error) : null;
            const id = props.id || `field-${name}`;
            const invalid = error ? { ...props.style, borderColor: '#f87171' } : props.style;
            return (
                <Field htmlFor={id}>
                    <span>{label}</span>
                    {multiline ? (
                        <TextArea
                            id={id}
                            {...field}
                            placeholder={props.placeholder}
                            style={invalid}
                            aria-invalid={!!error}
                        />
                    ) : (
                        <TextInput id={id} {...field} {...props} style={invalid} aria-invalid={!!error} />
                    )}
                    {error ? (
                        <FieldHelp $error>{error.charAt(0).toUpperCase() + error.slice(1)}</FieldHelp>
                    ) : description ? (
                        <FieldHelp>{description}</FieldHelp>
                    ) : null}
                </Field>
            );
        }}
    </FormikField>
);

export const FormStack = styled.div`
    display: grid;
    gap: 16px;
`;

/* ------------------------------------------------------------------ page header */

const HeaderBox = styled.div`
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 18px;
    border-radius: 16px;
    border: 1px solid ${c.border};
    background: radial-gradient(120% 140% at 0% 0%, color-mix(in srgb, ${c.accent} 12%, transparent), transparent 55%),
        ${c.card};

    @media (min-width: 768px) {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        padding: 20px 22px;
    }

    & .who {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
    }

    & h1 {
        margin: 0;
        font-size: 20px;
        font-weight: 700;
        letter-spacing: -0.02em;
        color: ${c.text};
    }

    & p {
        margin: 3px 0 0;
        font-size: 13px;
        color: ${c.muted};
    }

    & .actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
    }

    & .actions > button {
        flex: 1;
    }

    @media (min-width: 768px) {
        & .actions > button {
            flex: none;
        }
    }
`;

interface PageHeaderProps {
    icon: React.ReactNode;
    title: string;
    subtitle?: React.ReactNode;
    children?: React.ReactNode;
}

export const PageHeader = ({ icon, title, subtitle, children }: PageHeaderProps) => (
    <HeaderBox>
        <div className={'who'}>
            <IconBadge $size={46}>{icon}</IconBadge>
            <div style={{ minWidth: 0 }}>
                <h1>{title}</h1>
                {subtitle && <p>{subtitle}</p>}
            </div>
        </div>
        {children && <div className={'actions'}>{children}</div>}
    </HeaderBox>
);

/* ------------------------------------------------------------------ rows */

export const RowCard = styled.div<{ $clickable?: boolean }>`
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px 16px;
    padding: 14px 16px;
    border-radius: 14px;
    border: 1px solid ${c.border};
    background: ${c.card};
    color: ${c.text};
    text-decoration: none;
    cursor: ${({ $clickable }) => ($clickable ? 'pointer' : 'default')};
    transition: border-color 0.15s ease, transform 0.15s ease;

    &:hover {
        border-color: color-mix(in srgb, ${c.accent} 40%, ${c.border});
    }

    & .grow {
        flex: 1;
        min-width: 0;
    }

    & .title {
        display: block;
        font-size: 15px;
        font-weight: 600;
        color: ${c.text};
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    & .sub {
        display: block;
        margin-top: 2px;
        font-size: 12px;
        color: ${c.dim};
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
`;

export const MetaItem = ({ label, children }: { label: string; children: React.ReactNode }) => (
    <div style={{ minWidth: 0, textAlign: 'left' }}>
        <div
            style={{ fontSize: 11, fontWeight: 600, letterSpacing: '.06em', textTransform: 'uppercase', color: c.dim }}
        >
            {label}
        </div>
        <div style={{ marginTop: 3, fontSize: 13, color: c.text, whiteSpace: 'nowrap' }}>{children}</div>
    </div>
);

/* ------------------------------------------------------------------ dialogs */

export const ToggleBox = styled.div`
    margin-top: 14px;
    padding: 14px 16px;
    border-radius: 12px;
    border: 1px solid ${c.border};
    background: ${c.bg};
`;

const DialogHeadBox = styled.div`
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;

    & h2 {
        margin: 0;
        font-size: 18px;
        font-weight: 700;
        color: ${c.text};
    }

    & p {
        margin: 2px 0 0;
        font-size: 13px;
        color: ${c.muted};
    }
`;

export const DialogTitle = ({
    icon,
    title,
    subtitle,
    children,
}: {
    icon: React.ReactNode;
    title: React.ReactNode;
    subtitle?: React.ReactNode;
    children?: React.ReactNode;
}) => (
    <DialogHeadBox>
        <IconBadge $size={42}>{icon}</IconBadge>
        <div style={{ minWidth: 0, flex: 1 }}>
            <h2>{title}</h2>
            {subtitle && <p>{subtitle}</p>}
        </div>
        {children}
    </DialogHeadBox>
);

export const DialogActions = styled.div`
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 22px;

    & > button {
        flex: 1;
    }

    @media (min-width: 640px) {
        & > button {
            flex: none;
        }
    }
`;

/* ------------------------------------------------------------------ pick list (replaces native <select>) */

const PickBox = styled.div`
    position: relative;

    & > button {
        ${inputStyles};
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        text-align: left;
        cursor: pointer;
    }

    & > button:disabled {
        cursor: not-allowed;
        opacity: 0.6;
    }

    & ul {
        position: absolute;
        z-index: 40;
        left: 0;
        right: 0;
        top: calc(100% + 6px);
        max-height: 280px;
        overflow-y: auto;
        margin: 0;
        padding: 6px;
        list-style: none;
        border-radius: 12px;
        border: 1px solid ${c.border};
        background: ${c.surface};
        box-shadow: 0 18px 50px rgba(0, 0, 0, 0.55);
    }

    & li button {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 9px 10px;
        border: 0;
        border-radius: 8px;
        background: transparent;
        color: ${c.text};
        font-size: 13px;
        text-align: left;
        cursor: pointer;
    }

    & li button:hover,
    & li button:focus-visible {
        background: color-mix(in srgb, #ffffff 6%, transparent);
        outline: none;
    }

    & li button[aria-selected='true'] {
        color: ${c.accent};
        font-weight: 600;
        background: color-mix(in srgb, ${c.accent} 12%, transparent);
    }
`;

export interface PickOption {
    value: string;
    label: string;
}

export const PickList = ({
    value,
    options,
    onChange,
    disabled,
    label,
}: {
    value: string;
    options: PickOption[];
    onChange: (value: string) => void;
    disabled?: boolean;
    label?: string;
}) => {
    const [open, setOpen] = React.useState(false);
    const ref = React.useRef<HTMLDivElement>(null);
    const current = options.find((o) => o.value === value);

    React.useEffect(() => {
        if (!open) return;
        const close = (e: MouseEvent | TouchEvent) => {
            if (ref.current && !ref.current.contains(e.target as Node)) setOpen(false);
        };
        const esc = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false);
        document.addEventListener('mousedown', close);
        document.addEventListener('touchstart', close);
        document.addEventListener('keydown', esc);
        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('touchstart', close);
            document.removeEventListener('keydown', esc);
        };
    }, [open]);

    return (
        <PickBox ref={ref}>
            <button
                type={'button'}
                disabled={disabled}
                aria-haspopup={'listbox'}
                aria-expanded={open}
                aria-label={label}
                onClick={() => setOpen(!open)}
            >
                <span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                    {current?.label ?? value}
                </span>
                <svg
                    width={12}
                    height={12}
                    viewBox={'0 0 20 20'}
                    fill={'currentColor'}
                    style={{ flex: 'none', color: c.muted, transform: open ? 'rotate(180deg)' : undefined }}
                >
                    <path
                        d={
                            'M5.3 7.3a1 1 0 0 1 1.4 0L10 10.6l3.3-3.3a1 1 0 1 1 1.4 1.4l-4 4a1 1 0 0 1-1.4 0l-4-4a1 1 0 0 1 0-1.4z'
                        }
                    />
                </svg>
            </button>
            {open && (
                <ul role={'listbox'}>
                    {options.map((o) => (
                        <li key={o.value}>
                            <button
                                type={'button'}
                                role={'option'}
                                aria-selected={o.value === value}
                                onClick={() => {
                                    setOpen(false);
                                    if (o.value !== value) onChange(o.value);
                                }}
                            >
                                <span>{o.label}</span>
                                {o.value === value && (
                                    <svg width={14} height={14} viewBox={'0 0 20 20'} fill={'currentColor'}>
                                        <path
                                            d={
                                                'M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0z'
                                            }
                                        />
                                    </svg>
                                )}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </PickBox>
    );
};

/* ------------------------------------------------------------------ section card */

export const SectionCard = ({
    icon,
    title,
    subtitle,
    tone,
    children,
    className,
}: {
    icon: React.ReactNode;
    title: string;
    subtitle?: React.ReactNode;
    tone?: Tone;
    children: React.ReactNode;
    className?: string;
}) => (
    <Card className={className} style={{ position: 'relative' }}>
        <CardHead style={{ justifyContent: 'flex-start', gap: 12, padding: '14px 18px' }}>
            <IconBadge $tone={tone} $size={36}>
                {icon}
            </IconBadge>
            <div style={{ minWidth: 0 }}>
                <h2>{title}</h2>
                {subtitle && <div style={{ fontSize: 12, color: c.dim, marginTop: 1 }}>{subtitle}</div>}
            </div>
        </CardHead>
        <CardBody>{children}</CardBody>
    </Card>
);

export const InfoRow = styled.div`
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 0;
    font-size: 13px;
    color: ${c.muted};
    border-bottom: 1px solid ${c.border};

    &:last-child {
        border-bottom: 0;
        padding-bottom: 0;
    }

    &:first-child {
        padding-top: 0;
    }

    & code {
        padding: 4px 8px;
        border-radius: 7px;
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 12px;
        color: ${c.text};
        background: ${c.bg};
        border: 1px solid ${c.border};
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        min-width: 0;
    }
`;
