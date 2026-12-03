import React from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { IconDefinition } from '@fortawesome/free-solid-svg-icons';
import styled from 'styled-components/macro';
import CopyOnClick from '@/components/elements/CopyOnClick';
import { c, IconBadge, Meter, Tone } from '@/components/server/v3ui';

interface StatBlockProps {
    title: string;
    copyOnClick?: string;
    tone?: Tone;
    icon: IconDefinition;
    /** 0–100: draws a usage bar under the value. */
    usage?: number | null;
    children: React.ReactNode;
    className?: string;
}

const Tile = styled.div<{ $copy: boolean }>`
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
    height: 100%;
    box-sizing: border-box;
    padding: 14px 16px;
    border-radius: 14px;
    border: 1px solid ${c.border};
    background: ${c.card};
    cursor: ${({ $copy }) => ($copy ? 'copy' : 'default')};
    transition: border-color 0.15s ease;

    &:hover {
        border-color: color-mix(in srgb, ${c.accent} 40%, ${c.border});
    }

    & .label {
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: ${c.dim};
    }

    & .value {
        margin-top: 3px;
        font-size: 15px;
        font-weight: 600;
        color: ${c.text};
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    & .value small {
        margin-left: 4px;
        font-size: 12px;
        font-weight: 500;
        color: ${c.dim};
    }
`;

export default ({ title, copyOnClick, icon, tone, usage, className, children }: StatBlockProps) => (
    <CopyOnClick text={copyOnClick}>
        <Tile className={className} $copy={!!copyOnClick}>
            <IconBadge $tone={tone} $size={38}>
                <FontAwesomeIcon icon={icon} />
            </IconBadge>
            <div style={{ minWidth: 0, flex: 1 }}>
                <div className={'label'}>{title}</div>
                <div className={'value'}>{children}</div>
                {usage !== undefined && usage !== null && <Meter $value={usage} />}
            </div>
        </Tile>
    </CopyOnClick>
);
