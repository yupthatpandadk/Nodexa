import styled, { css } from 'styled-components/macro';
import tw from 'twin.macro';

export interface Props {
    isLight?: boolean;
    hasError?: boolean;
}

const light = css<Props>`
    ${tw`bg-white border-neutral-200 text-neutral-800`};
    &:focus {
        ${tw`border-primary-400`}
    }

    &:disabled {
        ${tw`bg-neutral-100 border-neutral-200`};
    }
`;

const checkboxStyle = css<Props>`
    ${tw`cursor-pointer appearance-none inline-block align-middle select-none flex-shrink-0 w-4 h-4`};
    border: 1.5px solid #52525b;
    border-radius: 5px;
    background-color: transparent;
    color: var(--nodexa-panel-accent, #f97316);
    color-adjust: exact;
    background-origin: border-box;
    transition: all 75ms linear, box-shadow 25ms linear;

    &:checked {
        ${tw`border-transparent bg-no-repeat bg-center`};
        background-image: url("data:image/svg+xml,%3csvg viewBox='0 0 16 16' fill='white' xmlns='http://www.w3.org/2000/svg'%3e%3cpath d='M5.707 7.293a1 1 0 0 0-1.414 1.414l2 2a1 1 0 0 0 1.414 0l4-4a1 1 0 0 0-1.414-1.414L7 8.586 5.707 7.293z'/%3e%3c/svg%3e");
        background-color: currentColor;
        background-size: 100% 100%;
    }

    &:hover:not(:disabled) {
        border-color: #a1a1aa;
    }

    &:focus {
        outline: none;
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--nodexa-panel-accent, #f97316) 25%, transparent);
    }
`;

const inputStyle = css<Props>`
    // Reset to normal styling.
    resize: none;
    ${tw`appearance-none outline-none w-full min-w-0`};
    ${tw`text-sm transition-all duration-150 shadow-none focus:ring-0`};
    padding: 11px 13px;
    border-radius: 10px;
    border: 1px solid var(--nodexa-panel-border, #23232a);
    background: var(--nodexa-panel-bg, #09090b);
    color: #fafafa;

    &::placeholder {
        color: #71717a;
    }

    &:hover:not(:disabled):not(:read-only) {
        border-color: color-mix(in srgb, #ffffff 18%, var(--nodexa-panel-border, #23232a));
    }

    & + .input-help {
        margin-top: 6px;
        font-size: 12px;
        line-height: 1.45;
        color: ${(props) => (props.hasError ? '#fca5a5' : '#a1a1aa')};
    }

    &:required,
    &:invalid {
        ${tw`shadow-none`};
    }

    &:not(:disabled):not(:read-only):focus {
        border-color: var(--nodexa-panel-accent, #f97316);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--nodexa-panel-accent, #f97316) 22%, transparent);
        ${(props) => props.hasError && 'border-color: #f87171; box-shadow: 0 0 0 3px rgba(248, 113, 113, 0.2);'};
    }

    &:disabled {
        ${tw`opacity-75`};
    }

    ${(props) => props.isLight && light};
    ${(props) => props.hasError && 'border-color: #f87171;'};
`;

const Input = styled.input<Props>`
    &:not([type='checkbox']):not([type='radio']) {
        ${inputStyle};
    }

    &[type='checkbox'],
    &[type='radio'] {
        ${checkboxStyle};

        &[type='radio'] {
            ${tw`rounded-full`};
        }
    }
`;
const Textarea = styled.textarea<Props>`
    ${inputStyle}
`;

export { Textarea };
export default Input;
