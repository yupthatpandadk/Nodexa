import React, { useContext, useEffect } from 'react';
import { Schedule, Task } from '@/api/server/schedules/getServerSchedules';
import { Form, Formik, FormikHelpers, useField } from 'formik';
import { ServerContext } from '@/state/server';
import createOrUpdateScheduleTask from '@/api/server/schedules/createOrUpdateScheduleTask';
import { httpErrorToHuman } from '@/api/http';
import FlashMessageRender from '@/components/FlashMessageRender';
import { boolean, number, object, string } from 'yup';
import useFlash from '@/plugins/useFlash';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faTasks } from '@fortawesome/free-solid-svg-icons';
import ModalContext from '@/context/ModalContext';
import asModal from '@/hoc/asModal';
import FormikSwitch from '@/components/elements/FormikSwitch';
import {
    Btn,
    DialogActions,
    DialogTitle,
    Field,
    FormField,
    FormStack,
    PickList,
    ToggleBox,
} from '@/components/server/v3ui';

interface Props {
    schedule: Schedule;
    // If a task is provided we can assume we're editing it. If not provided,
    // we are creating a new one.
    task?: Task;
}

interface Values {
    action: string;
    payload: string;
    timeOffset: string;
    continueOnFailure: boolean;
}

const schema = object().shape({
    action: string().required().oneOf(['command', 'power', 'backup']),
    payload: string().when('action', {
        is: (v) => v !== 'backup',
        then: string().required('Udfyld dette felt.'),
        otherwise: string(),
    }),
    continueOnFailure: boolean(),
    timeOffset: number()
        .typeError('Skriv et tal mellem 0 og 900.')
        .required('Skriv en ventetid i sekunder.')
        .min(0, 'Ventetiden skal være mindst 0 sekunder.')
        .max(900, 'Ventetiden må højst være 900 sekunder.'),
});

const ActionListener = () => {
    const [{ value }, { initialValue: initialAction }] = useField<string>('action');
    const [, { initialValue: initialPayload }, { setValue, setTouched }] = useField<string>('payload');

    useEffect(() => {
        if (value !== initialAction) {
            setValue(value === 'power' ? 'start' : '');
            setTouched(false);
        } else {
            setValue(initialPayload || '');
            setTouched(false);
        }
    }, [value]);

    return null;
};

const ACTIONS = [
    { value: 'command', label: 'Send kommando' },
    { value: 'power', label: 'Start, stop eller genstart' },
    { value: 'backup', label: 'Lav backup' },
];

const POWER = [
    { value: 'start', label: 'Start serveren' },
    { value: 'restart', label: 'Genstart serveren' },
    { value: 'stop', label: 'Stop serveren' },
    { value: 'kill', label: 'Tving serveren til at stoppe' },
];

const FormikPickList = ({ name, label, options }: { name: string; label: string; options: typeof ACTIONS }) => {
    const [{ value }, , { setValue }] = useField<string>(name);

    return (
        <Field as={'div'}>
            <span>{label}</span>
            <PickList value={value} options={options} onChange={setValue} label={label} />
        </Field>
    );
};

const TaskDetailsModal = ({ schedule, task }: Props) => {
    const { dismiss } = useContext(ModalContext);
    const { clearFlashes, addError } = useFlash();

    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const appendSchedule = ServerContext.useStoreActions((actions) => actions.schedules.appendSchedule);
    const backupLimit = ServerContext.useStoreState((state) => state.server.data!.featureLimits.backups);

    useEffect(() => {
        return () => {
            clearFlashes('schedule:task');
        };
    }, []);

    const submit = (values: Values, { setSubmitting }: FormikHelpers<Values>) => {
        clearFlashes('schedule:task');
        if (backupLimit === 0 && values.action === 'backup') {
            setSubmitting(false);
            addError({
                message: 'Serveren har ikke plads til backups, så der kan ikke laves en backup-opgave.',
                key: 'schedule:task',
            });
        } else {
            createOrUpdateScheduleTask(uuid, schedule.id, task?.id, values)
                .then((task) => {
                    let tasks = schedule.tasks.map((t) => (t.id === task.id ? task : t));
                    if (!schedule.tasks.find((t) => t.id === task.id)) {
                        tasks = [...tasks, task];
                    }

                    appendSchedule({ ...schedule, tasks });
                    dismiss();
                })
                .catch((error) => {
                    console.error(error);
                    setSubmitting(false);
                    addError({ message: httpErrorToHuman(error), key: 'schedule:task' });
                });
        }
    };

    return (
        <Formik
            onSubmit={submit}
            validationSchema={schema}
            initialValues={{
                action: task?.action || 'command',
                payload: task?.payload || '',
                timeOffset: task?.timeOffset.toString() || '0',
                continueOnFailure: task?.continueOnFailure || false,
            }}
        >
            {({ isSubmitting, values }) => (
                <Form style={{ margin: 0 }}>
                    <DialogTitle
                        icon={<FontAwesomeIcon icon={faTasks} />}
                        title={task ? 'Redigér opgave' : 'Ny opgave'}
                        subtitle={'Hvad skal ske, når tidsplanen kører?'}
                    />
                    <FlashMessageRender byKey={'schedule:task'} css={{ marginBottom: 16 }} />
                    <ActionListener />
                    <FormStack>
                        <div
                            style={{
                                display: 'grid',
                                gap: 14,
                                gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))',
                            }}
                        >
                            <FormikPickList name={'action'} label={'Handling'} options={ACTIONS} />
                            <FormField
                                name={'timeOffset'}
                                label={'Vent (sekunder)'}
                                type={'number'}
                                min={0}
                                max={900}
                                description={'Ventetid efter forrige opgave. Bruges ikke på den første.'}
                            />
                        </div>
                        {values.action === 'command' ? (
                            <FormField
                                name={'payload'}
                                label={'Kommando'}
                                multiline
                                placeholder={'say Serveren genstarter om 5 minutter'}
                                description={'Sendes til serverens konsol, præcis som hvis du skrev den selv.'}
                            />
                        ) : values.action === 'power' ? (
                            <FormikPickList name={'payload'} label={'Hvad skal ske?'} options={POWER} />
                        ) : (
                            <FormField
                                name={'payload'}
                                label={'Filer der ikke skal med (valgfrit)'}
                                multiline
                                placeholder={'logs/\ncache/'}
                                description={
                                    'Én fil eller mappe pr. linje. Er backup-grænsen nået, slettes den ældste backup automatisk.'
                                }
                            />
                        )}
                    </FormStack>
                    <ToggleBox style={{ marginTop: 16 }}>
                        <FormikSwitch
                            name={'continueOnFailure'}
                            label={'Fortsæt ved fejl'}
                            description={'Kør de næste opgaver, selvom denne fejler.'}
                        />
                    </ToggleBox>
                    <DialogActions>
                        <Btn type={'button'} onClick={() => dismiss()}>
                            Annuller
                        </Btn>
                        <Btn $variant={'primary'} type={'submit'} disabled={isSubmitting}>
                            {task ? 'Gem ændringer' : 'Opret opgave'}
                        </Btn>
                    </DialogActions>
                </Form>
            )}
        </Formik>
    );
};

export default asModal<Props>()(TaskDetailsModal);
