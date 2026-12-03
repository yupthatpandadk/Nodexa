import React from 'react';
import styled from 'styled-components/macro';
import { c } from '@/components/server/v3ui';

const Grid = styled.div`
    display: grid;
    gap: 12px;
    width: 100%;
    margin-top: 14px;
    grid-template-columns: minmax(0, 1fr);

    @media (min-width: 768px) {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    & h4 {
        margin: 0 0 6px;
        font-size: 12px;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: ${c.dim};
    }

    & .row {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        padding: 8px 10px;
        border-radius: 8px;
        font-size: 13px;
        color: ${c.muted};
    }

    & .row:nth-child(even) {
        background: color-mix(in srgb, #ffffff 4%, transparent);
    }

    & code {
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        color: ${c.text};
        white-space: nowrap;
    }
`;

const examples: [string, string][] = [
    ['*/5 * * * *', 'hvert 5. minut'],
    ['0 * * * *', 'hver hele time'],
    ['0 4 * * *', 'hver nat kl. 04:00'],
    ['0 8-12 * * *', 'hver time kl. 8–12'],
    ['0 6 * * 1', 'mandag kl. 06:00'],
    ['0 3 1 * *', 'den 1. i måneden kl. 03:00'],
];

const characters: [string, string][] = [
    ['*', 'alle værdier'],
    [',', 'flere værdier, fx 1,15'],
    ['-', 'interval, fx 8-12'],
    ['/', 'hver n., fx */10'],
    ['0-6', 'ugedag (0 = søndag)'],
];

export default () => (
    <Grid>
        <div>
            <h4>Eksempler (minut time dag måned ugedag)</h4>
            {examples.map(([cron, text]) => (
                <div className={'row'} key={cron}>
                    <code>{cron}</code>
                    <span>{text}</span>
                </div>
            ))}
        </div>
        <div>
            <h4>Tegn</h4>
            {characters.map(([cron, text]) => (
                <div className={'row'} key={cron}>
                    <code>{cron}</code>
                    <span>{text}</span>
                </div>
            ))}
        </div>
    </Grid>
);
