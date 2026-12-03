import styled from 'styled-components/macro';
import tw from 'twin.macro';

const Label = styled.label<{ isLight?: boolean }>`
    ${tw`block mb-1 sm:mb-2`};
    font-size: 12px;
    font-weight: 600;
    color: #d4d4d8;
    ${(props) => props.isLight && tw`text-neutral-700`};
`;

export default Label;
