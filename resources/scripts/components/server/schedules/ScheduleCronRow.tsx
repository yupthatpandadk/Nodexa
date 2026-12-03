import React from 'react';
import { Schedule } from '@/api/server/schedules/getServerSchedules';
import styled from 'styled-components/macro';
import { c } from '@/components/server/v3ui';

interface Props {
    cron: Schedule['cron'];
    className?: string;
}

const Row = styled.div`
    display: flex;
    gap: 6px;

    & > div {
        min-width: 52px;
        padding: 6px 8px;
        border-radius: 9px;
        text-align: center;
        background: ${c.bg};
        border: 1px solid ${c.border};
    }

    & b {
        display: block;
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 13px;
        font-weight: 600;
        color: ${c.text};
    }

    & small {
        display: block;
        margin-top: 1px;
        font-size: 10px;
        font-weight: 600;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: ${c.dim};
        white-space: nowrap;
    }
`;

const parts: [keyof Schedule['cron'], string][] = [
    ['minute', 'Minut'],
    ['hour', 'Time'],
    ['dayOfMonth', 'Dag'],
    ['month', 'Måned'],
    ['dayOfWeek', 'Ugedag'],
];

const ScheduleCronRow = ({ cron, className }: Props) => (
    <Row className={className}>
        {parts.map(([key, label]) => (
            <div key={key}>
                <b>{cron[key]}</b>
                <small>{label}</small>
            </div>
        ))}
    </Row>
);

export default ScheduleCronRow;
