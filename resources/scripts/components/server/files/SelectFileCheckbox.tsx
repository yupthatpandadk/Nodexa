import React from 'react';
import { ServerContext } from '@/state/server';
import styled from 'styled-components/macro';
import styles from './style.module.css';

export const FileActionCheckbox = styled.input`
    && {
        width: 17px;
        height: 17px;
        margin: 0;
        border-radius: 5px;
        border: 1.5px solid #52525b;
        background-color: transparent;
        color: var(--nodexa-panel-accent, #f97316);
        cursor: pointer;
        appearance: none;
        display: inline-grid;
        place-content: center;
        transition: border-color 0.12s ease, background-color 0.12s ease;

        &:hover {
            border-color: #a1a1aa;
        }

        &:checked {
            border-color: var(--nodexa-panel-accent, #f97316);
            background-color: var(--nodexa-panel-accent, #f97316);
        }

        &:checked::after {
            content: '';
            width: 9px;
            height: 5px;
            margin-top: -2px;
            border-left: 2px solid var(--nx-on-accent, #0b0b0d);
            border-bottom: 2px solid var(--nx-on-accent, #0b0b0d);
            transform: rotate(-45deg);
        }

        &:focus-visible {
            outline: 2px solid var(--nodexa-panel-accent, #f97316);
            outline-offset: 2px;
        }
    }
`;

export default ({ name }: { name: string }) => {
    const isChecked = ServerContext.useStoreState((state) => state.files.selectedFiles.indexOf(name) >= 0);
    const appendSelectedFile = ServerContext.useStoreActions((actions) => actions.files.appendSelectedFile);
    const removeSelectedFile = ServerContext.useStoreActions((actions) => actions.files.removeSelectedFile);

    return (
        <label className={styles.check}>
            <FileActionCheckbox
                name={'selectedFiles'}
                value={name}
                checked={isChecked}
                type={'checkbox'}
                aria-label={`Vælg ${name}`}
                onChange={(e: React.ChangeEvent<HTMLInputElement>) => {
                    if (e.currentTarget.checked) {
                        appendSelectedFile(name);
                    } else {
                        removeSelectedFile(name);
                    }
                }}
            />
        </label>
    );
};
