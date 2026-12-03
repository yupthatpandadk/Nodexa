import React, { useContext, useEffect, useState } from 'react';
import { Schedule } from '@/api/server/schedules/getServerSchedules';
import Field from '@/components/elements/Field';
import { Form, Formik, FormikHelpers } from 'formik';
import FormikSwitch from '@/components/elements/FormikSwitch';
import createOrUpdateSchedule from '@/api/server/schedules/createOrUpdateSchedule';
import { ServerContext } from '@/state/server';
import { httpErrorToHuman } from '@/api/http';
import FlashMessageRender from '@/components/FlashMessageRender';
import useFlash from '@/plugins/useFlash';
import tw from 'twin.macro';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCalendarAlt, faCheck } from '@fortawesome/free-solid-svg-icons';
import { Btn, DialogActions, DialogTitle, ToggleBox } from '@/components/server/v3ui';
import ModalContext from '@/context/ModalContext';
import asModal from '@/hoc/asModal';
import Switch from '@/components/elements/Switch';
import ScheduleCheatsheetCards from '@/components/server/schedules/ScheduleCheatsheetCards';

interface Props {
    schedule?: Schedule;
}

interface Values {
    name: string;
    dayOfWeek: string;
    month: string;
    dayOfMonth: string;
    hour: string;
    minute: string;
    enabled: boolean;
    onlyWhenOnline: boolean;
}

const EditScheduleModal = ({ schedule }: Props) => {
    const { addError, clearFlashes } = useFlash();
    const { dismiss } = useContext(ModalContext);

    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const appendSchedule = ServerContext.useStoreActions((actions) => actions.schedules.appendSchedule);
    const [showCheatsheet, setShowCheetsheet] = useState(false);

    useEffect(() => {
        return () => {
            clearFlashes('schedule:edit');
        };
    }, []);

    const submit = (values: Values, { setSubmitting }: FormikHelpers<Values>) => {
        clearFlashes('schedule:edit');
        createOrUpdateSchedule(uuid, {
            id: schedule?.id,
            name: values.name,
            cron: {
                minute: values.minute,
                hour: values.hour,
                dayOfWeek: values.dayOfWeek,
                month: values.month,
                dayOfMonth: values.dayOfMonth,
            },
            onlyWhenOnline: values.onlyWhenOnline,
            isActive: values.enabled,
        })
            .then((schedule) => {
                setSubmitting(false);
                appendSchedule(schedule);
                dismiss();
            })
            .catch((error) => {
                console.error(error);

                setSubmitting(false);
                addError({ key: 'schedule:edit', message: httpErrorToHuman(error) });
            });
    };

    return (
        <Formik
            onSubmit={submit}
            initialValues={
                {
                    name: schedule?.name || '',
                    minute: schedule?.cron.minute || '*/5',
                    hour: schedule?.cron.hour || '*',
                    dayOfMonth: schedule?.cron.dayOfMonth || '*',
                    month: schedule?.cron.month || '*',
                    dayOfWeek: schedule?.cron.dayOfWeek || '*',
                    enabled: schedule?.isActive ?? true,
                    onlyWhenOnline: schedule?.onlyWhenOnline ?? true,
                } as Values
            }
        >
            {({ isSubmitting }) => (
                <Form>
                    <DialogTitle
                        icon={<FontAwesomeIcon icon={faCalendarAlt} />}
                        title={schedule ? 'Redigér planlægning' : 'Ny planlægning'}
                        subtitle={'Vælg hvornår opgaverne skal køre. Opgaver tilføjes bagefter.'}
                    />
                    <FlashMessageRender byKey={'schedule:edit'} css={tw`mb-6`} />
                    <Field
                        name={'name'}
                        label={'Navn'}
                        placeholder={'Fx Genstart hver nat'}
                        description={'Kun til dig, så du kan kende planlægningen igen.'}
                    />
                    <div css={tw`grid grid-cols-3 sm:grid-cols-5 gap-3 mt-5`}>
                        <Field name={'minute'} label={'Minut'} />
                        <Field name={'hour'} label={'Time'} />
                        <Field name={'dayOfMonth'} label={'Dag'} />
                        <Field name={'month'} label={'Måned'} />
                        <Field name={'dayOfWeek'} label={'Ugedag'} />
                    </div>
                    <p css={tw`text-xs mt-2`} style={{ color: '#a1a1aa' }}>
                        Tiden skrives som cron (fx minut <code>0</code> og time <code>4</code> = hver nat kl. 04:00). Se
                        eksemplerne nedenfor. Tiden følger serverens tidszone.
                    </p>
                    <ToggleBox style={{ marginTop: 18 }}>
                        <Switch
                            name={'show_cheatsheet'}
                            description={'Vis eksempler på cron-tider.'}
                            label={'Vis eksempler'}
                            defaultChecked={showCheatsheet}
                            onChange={() => setShowCheetsheet((s) => !s)}
                        />
                        {showCheatsheet && (
                            <div css={tw`block md:flex w-full`}>
                                <ScheduleCheatsheetCards />
                            </div>
                        )}
                    </ToggleBox>
                    <ToggleBox>
                        <FormikSwitch
                            name={'onlyWhenOnline'}
                            description={'Spring over, hvis serveren er slukket.'}
                            label={'Kun når serveren er online'}
                        />
                    </ToggleBox>
                    <ToggleBox>
                        <FormikSwitch
                            name={'enabled'}
                            description={'Planlægningen kører automatisk, når den er slået til.'}
                            label={'Aktiv'}
                        />
                    </ToggleBox>
                    <DialogActions>
                        <Btn $variant={'primary'} type={'submit'} disabled={isSubmitting}>
                            <FontAwesomeIcon icon={faCheck} /> {schedule ? 'Gem ændringer' : 'Opret planlægning'}
                        </Btn>
                    </DialogActions>
                </Form>
            )}
        </Formik>
    );
};

export default asModal<Props>()(EditScheduleModal);
