import styled from 'styled-components/macro';
import tw from 'twin.macro';

export default styled.div<{ $hoverable?: boolean }>`
    ${tw`flex rounded no-underline text-neutral-200 items-center bg-neutral-700 p-4 border border-transparent transition-colors duration-150 overflow-hidden`};

    ${(props) => props.$hoverable !== false && tw`hover:border-neutral-500`};

    html[data-nodexa-site-managed='1'] & {
        border-color: var(--nodexa-panel-border);
        border-radius: 12px;
    }

    ${(props) =>
        props.$hoverable !== false &&
        `html[data-nodexa-site-managed='1'] &:hover {
            border-color: color-mix(in srgb, var(--nodexa-panel-accent) 45%, var(--nodexa-panel-border));
        }`}

    & .icon {
        ${tw`rounded-full w-16 flex items-center justify-center bg-neutral-500 p-3`};
    }
`;
