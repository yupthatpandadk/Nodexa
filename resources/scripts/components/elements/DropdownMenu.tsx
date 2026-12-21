import React, { createRef } from 'react';
import styled from 'styled-components/macro';
import tw from 'twin.macro';
import Fade from '@/components/elements/Fade';

interface Props {
    children: React.ReactNode;
    renderToggle: (onClick: (e: React.MouseEvent<any, MouseEvent>) => void) => React.ReactChild;
}

export const DropdownButtonRow = styled.button<{ danger?: boolean }>`
    ${tw`p-2 flex items-center rounded w-full text-neutral-500`};
    transition: 150ms all ease;

    &:hover {
        ${(props) => (props.danger ? tw`text-red-700 bg-red-100` : tw`text-neutral-700 bg-neutral-100`)};
    }
`;

interface State {
    posX: number;
    visible: boolean;
}

class DropdownMenu extends React.PureComponent<Props, State> {
    menu = createRef<HTMLDivElement>();
    root = createRef<HTMLDivElement>();

    state: State = {
        posX: 0,
        visible: false,
    };

    componentWillUnmount() {
        this.removeListeners();
    }

    componentDidUpdate(prevProps: Readonly<Props>, prevState: Readonly<State>) {
        const menu = this.menu.current;

        if (this.state.visible && !prevState.visible) {
            // Capture runs before React's opening handler. A bubble listener added
            // during that handler can otherwise dismiss the very same event.
            document.addEventListener('click', this.windowListener, true);
            document.addEventListener('contextmenu', this.contextMenuListener, true);
            document.addEventListener('keydown', this.keyListener);
        }

        if (this.state.visible && menu && (!prevState.visible || this.state.posX !== prevState.posX)) {
            menu.style.left = `${Math.round(this.state.posX - menu.clientWidth)}px`;
        }

        if (!this.state.visible && prevState.visible) {
            this.removeListeners();
        }
    }

    removeListeners = () => {
        document.removeEventListener('click', this.windowListener, true);
        document.removeEventListener('contextmenu', this.contextMenuListener, true);
        document.removeEventListener('keydown', this.keyListener);
    };

    onClickHandler = (e: React.MouseEvent<any, MouseEvent>) => {
        e.preventDefault();
        if (this.state.visible) {
            this.setState({ visible: false });
        } else {
            this.triggerMenu(e.clientX);
        }
    };

    contextMenuListener = () => this.setState({ visible: false });

    keyListener = (e: KeyboardEvent) => {
        if (e.key === 'Escape' && this.state.visible) {
            this.setState({ visible: false });
        }
    };

    windowListener = (e: MouseEvent) => {
        const root = this.root.current;

        if (e.button === 2 || !this.state.visible || !root) {
            return;
        }

        // Let the toggle and menu's own click handlers decide when to close.
        if (!root.contains(e.target as Node)) {
            this.setState({ visible: false });
        }
    };

    // Context clicks always open (or reposition) rather than toggle.
    triggerMenu = (posX: number) => this.setState({ posX, visible: true });

    render() {
        return (
            <div ref={this.root}>
                {this.props.renderToggle(this.onClickHandler)}
                <Fade timeout={150} in={this.state.visible} unmountOnExit>
                    <div
                        ref={this.menu}
                        onClick={(e) => {
                            e.stopPropagation();
                            this.setState({ visible: false });
                        }}
                        style={{ width: '12rem' }}
                        css={tw`absolute bg-white p-2 rounded border border-neutral-700 shadow-lg text-neutral-500 z-50`}
                    >
                        {this.props.children}
                    </div>
                </Fade>
            </div>
        );
    }
}

export default DropdownMenu;
