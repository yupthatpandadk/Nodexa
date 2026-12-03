import React from 'react';
import styled from 'styled-components/macro';
import { Card, CardHead } from '@/components/server/v3ui';

interface ChartBlockProps {
    title: string;
    legend?: React.ReactNode;
    children: React.ReactNode;
}

const Body = styled.div`
    padding: 12px 12px 10px;
`;

export default ({ title, legend, children }: ChartBlockProps) => (
    <Card>
        <CardHead style={{ minHeight: 46, padding: '10px 16px' }}>
            <h2>{title}</h2>
            {legend && <div style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 12 }}>{legend}</div>}
        </CardHead>
        <Body>{children}</Body>
    </Card>
);
