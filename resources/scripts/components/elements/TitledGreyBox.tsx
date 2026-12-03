import React, { memo } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { IconProp } from '@fortawesome/fontawesome-svg-core';
import tw from 'twin.macro';
import styled from 'styled-components/macro';
import isEqual from 'react-fast-compare';

interface Props {
    icon?: IconProp;
    title: string | React.ReactNode;
    className?: string;
    children: React.ReactNode;
}

const Box = styled.div`
    border-radius: 14px;
    overflow: hidden;
    border: 1px solid var(--nodexa-panel-border, #23232a);
    background: var(--nodexa-panel-card, #111114);

    html[data-nodexa-site-managed='1'] & {
        border: 1px solid var(--nodexa-panel-border);
        border-radius: 12px;
        overflow: hidden;
        box-shadow: none;

        & > :first-child {
            border-color: var(--nodexa-panel-border);
        }
    }
`;

const TitledGreyBox = ({ icon, title, children, className }: Props) => (
    <Box className={className}>
        <div
            css={tw`p-3`}
            style={{
                background: 'color-mix(in srgb, #ffffff 4%, var(--nodexa-panel-card, #111114))',
                borderBottom: '1px solid var(--nodexa-panel-border, #23232a)',
            }}
        >
            {typeof title === 'string' ? (
                <p css={tw`text-sm uppercase`}>
                    {icon && <FontAwesomeIcon icon={icon} css={tw`mr-2 text-neutral-300`} />}
                    {title}
                </p>
            ) : (
                title
            )}
        </div>
        <div css={tw`p-3`}>{children}</div>
    </Box>
);

export default memo(TitledGreyBox, isEqual);
