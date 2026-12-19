import React, { memo, useCallback } from 'react';
import { useField } from 'formik';
import TitledGreyBox from '@/components/elements/TitledGreyBox';
import tw from 'twin.macro';
import Input from '@/components/elements/Input';
import isEqual from 'react-fast-compare';
import { groupText } from '@/components/server/users/permissionText';

interface Props {
    isEditable: boolean;
    title: string;
    permissions: string[];
    className?: string;
}

const PermissionTitleBox: React.FC<React.PropsWithChildren<Props>> = memo(
    ({ isEditable, title, permissions, className, children }) => {
        const [{ value }, , { setValue }] = useField<string[]>('permissions');

        const onCheckboxClicked = useCallback(
            (e: React.ChangeEvent<HTMLInputElement>) => {
                if (e.currentTarget.checked) {
                    setValue([...value, ...permissions.filter((p) => !value.includes(p))]);
                } else {
                    setValue(value.filter((p) => !permissions.includes(p)));
                }
            },
            [permissions, value]
        );

        return (
            <TitledGreyBox
                title={
                    <div css={tw`flex items-center`}>
                        <p css={tw`flex-1`} style={{ fontSize: 14, fontWeight: 600, color: '#fafafa' }}>
                            {groupText[title]?.[0] || title}
                        </p>
                        {isEditable && (
                            <Input
                                type={'checkbox'}
                                checked={permissions.every((p) => value.includes(p))}
                                onChange={onCheckboxClicked}
                            />
                        )}
                    </div>
                }
                className={className}
            >
                {children}
            </TitledGreyBox>
        );
    },
    isEqual
);

export default PermissionTitleBox;
