import React, { useCallback, useRef } from 'react';
import tw from 'twin.macro';
import styled from 'styled-components/macro';
import CSSTransition, { CSSTransitionProps } from 'react-transition-group/CSSTransition';

interface Props extends Omit<CSSTransitionProps, 'timeout' | 'classNames'> {
    timeout: number;
}

const Container = styled.div<{ timeout: number }>`
    .fade-enter,
    .fade-exit,
    .fade-appear {
        will-change: opacity;
    }

    .fade-enter,
    .fade-appear {
        ${tw`opacity-0`};

        &.fade-enter-active,
        &.fade-appear-active {
            ${tw`opacity-100 transition-opacity ease-in`};
            transition-duration: ${(props) => props.timeout}ms;
        }
    }

    .fade-exit {
        ${tw`opacity-100`};

        &.fade-exit-active {
            ${tw`opacity-0 transition-opacity ease-in`};
            transition-duration: ${(props) => props.timeout}ms;
        }
    }
`;

type RefElement = React.ReactElement & { ref?: React.Ref<HTMLElement> };

// The transition gets a ref to its child instead of using findDOMNode, which is
// deprecated in React 18. A ref the child already has keeps working.
const Fade: React.FC<Props> = ({ timeout, children, ...props }) => {
    const nodeRef = useRef<HTMLElement | null>(null);
    const child = React.Children.only(children) as RefElement;
    const childRef = child.ref;

    const setRef = useCallback(
        (node: HTMLElement | null) => {
            nodeRef.current = node;
            if (typeof childRef === 'function') {
                childRef(node);
            } else if (childRef) {
                (childRef as React.MutableRefObject<HTMLElement | null>).current = node;
            }
        },
        [childRef]
    );

    return (
        <Container timeout={timeout}>
            <CSSTransition nodeRef={nodeRef} timeout={timeout} classNames={'fade'} {...props}>
                {React.cloneElement(child, { ref: setRef })}
            </CSSTransition>
        </Container>
    );
};
Fade.displayName = 'Fade';

export default Fade;
