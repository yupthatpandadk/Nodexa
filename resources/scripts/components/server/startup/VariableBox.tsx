import React, { memo, useState } from 'react';
import { ServerEggVariable } from '@/api/server/types';
import styled from 'styled-components/macro';
import { c, Pill, PickList, TextInput } from '@/components/server/v3ui';
import { usePermissions } from '@/plugins/usePermissions';
import InputSpinner from '@/components/elements/InputSpinner';
import Switch from '@/components/elements/Switch';
import { debounce } from 'debounce';
import updateStartupVariable from '@/api/server/updateStartupVariable';
import useFlash from '@/plugins/useFlash';
import FlashMessageRender from '@/components/FlashMessageRender';
import getServerStartup from '@/api/swr/getServerStartup';
import isEqual from 'react-fast-compare';
import { ServerContext } from '@/state/server';

interface Props {
    variable: ServerEggVariable;
}

const Box = styled.div`
    display: grid;
    gap: 10px;
    align-content: start;
    padding: 16px;
    border-radius: 14px;
    border: 1px solid ${c.border};
    background: ${c.card};

    & .head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    & .name {
        font-size: 14px;
        font-weight: 600;
        color: ${c.text};
    }

    & .desc {
        margin: 0;
        font-size: 12px;
        line-height: 1.5;
        color: ${c.muted};
        word-break: break-word;
    }

    & .env {
        justify-self: start;
        padding: 2px 7px;
        border-radius: 6px;
        font-size: 11px;
        color: ${c.dim};
        background: ${c.bg};
    }
`;

const VariableBox = ({ variable }: Props) => {
    const FLASH_KEY = `server:startup:${variable.envVariable}`;

    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const [loading, setLoading] = useState(false);
    const [canEdit] = usePermissions(['startup.update']);
    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const { mutate } = getServerStartup(uuid);

    const setVariableValue = debounce((value: string) => {
        setLoading(true);
        clearFlashes(FLASH_KEY);

        updateStartupVariable(uuid, variable.envVariable, value)
            .then(([response, invocation]) =>
                mutate(
                    (data) =>
                        data && {
                            ...data,
                            invocation,
                            variables: (data.variables || []).map((v) =>
                                v.envVariable === response.envVariable ? response : v
                            ),
                        },
                    false
                )
            )
            .catch((error) => {
                console.error(error);
                clearAndAddHttpError({ error, key: FLASH_KEY });
            })
            .then(() => setLoading(false));
    }, 500);

    const useSwitch = variable.rules.some(
        (v) => v === 'boolean' || v === 'in:0,1' || v === 'in:1,0' || v === 'in:true,false' || v === 'in:false,true'
    );
    const isStringSwitch = variable.rules.some((v) => v === 'string');
    const selectValues = variable.rules.find((v) => v.startsWith('in:'))?.split(',') || [];
    const [picked, setPicked] = useState<string>(variable.serverValue ?? variable.defaultValue ?? '');

    const locked = !canEdit || !variable.isEditable;

    return (
        <Box>
            <div className={'head'}>
                <span className={'name'}>{variable.name}</span>
                {!variable.isEditable && <Pill $tone={'mute'}>Skrivebeskyttet</Pill>}
            </div>
            <FlashMessageRender byKey={FLASH_KEY} className='mb-2' />
            <InputSpinner visible={loading}>
                {useSwitch ? (
                    <Switch
                        readOnly={locked}
                        name={variable.envVariable}
                        label={
                            (isStringSwitch ? variable.serverValue === 'true' : variable.serverValue === '1')
                                ? 'Til'
                                : 'Fra'
                        }
                        defaultChecked={isStringSwitch ? variable.serverValue === 'true' : variable.serverValue === '1'}
                        onChange={() => {
                            if (!locked) {
                                if (isStringSwitch) {
                                    setVariableValue(variable.serverValue === 'true' ? 'false' : 'true');
                                } else {
                                    setVariableValue(variable.serverValue === '1' ? '0' : '1');
                                }
                            }
                        }}
                    />
                ) : selectValues.length > 0 ? (
                    <PickList
                        label={variable.name}
                        disabled={locked}
                        value={picked}
                        onChange={(value) => {
                            setPicked(value);
                            setVariableValue(value);
                        }}
                        options={selectValues.map((v) => ({
                            value: v.replace('in:', ''),
                            label: v.replace('in:', ''),
                        }))}
                    />
                ) : (
                    <TextInput
                        onKeyUp={(e) => {
                            if (!locked) {
                                setVariableValue(e.currentTarget.value);
                            }
                        }}
                        readOnly={locked}
                        name={variable.envVariable}
                        defaultValue={variable.serverValue ?? ''}
                        placeholder={variable.defaultValue}
                        style={locked ? { opacity: 0.65 } : undefined}
                    />
                )}
            </InputSpinner>
            {variable.description && <p className={'desc'}>{variable.description}</p>}
            <code className={'env'}>{variable.envVariable}</code>
        </Box>
    );
};

export default memo(VariableBox, isEqual);
