import React, { useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faShareAlt, faTimes } from '@fortawesome/free-solid-svg-icons';
import { Btn, Notice } from '@/components/server/v3ui';
import { getLogFiles, shareLog } from '@/api/server/nodexa';
import { httpErrorToHuman } from '@/api/http';
import { Mono, useServerUuid } from './shared';

type LogFile = { path: string; label: string; size: number };

const ShareResult = ({ url, onClose }: { url: string; onClose: () => void }) => {
    const [copied, setCopied] = useState(false);

    return (
        <Notice $tone={'good'}>
            <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
                <span>Loggen er delt:</span>
                <a href={url} target={'_blank'} rel={'noopener noreferrer'}>
                    <Mono>{url}</Mono>
                </a>
                <Btn type={'button'} onClick={() => navigator.clipboard?.writeText(url).then(() => setCopied(true))}>
                    {copied ? 'Kopieret' : 'Kopiér link'}
                </Btn>
                <Btn type={'button'} $icon onClick={onClose} aria-label={'Luk'} style={{ marginLeft: 'auto' }}>
                    <FontAwesomeIcon icon={faTimes} />
                </Btn>
            </div>
        </Notice>
    );
};

/** "Del log" on the console: uploads the server log to mclo.gs and shows the link. */
export const LogShareButton = ({ onResult }: { onResult: (r: React.ReactNode) => void }) => {
    const uuid = useServerUuid();
    const [busy, setBusy] = useState(false);
    const [choices, setChoices] = useState<LogFile[] | null>(null);

    const share = (path: string) => {
        setChoices(null);
        setBusy(true);
        shareLog(uuid, path)
            .then((r) => onResult(<ShareResult url={r.url} onClose={() => onResult(null)} />))
            .catch((e) => onResult(<Notice $tone={'bad'}>{httpErrorToHuman(e)}</Notice>))
            .then(() => setBusy(false));
    };

    const start = () => {
        if (choices) return setChoices(null);
        setBusy(true);
        getLogFiles(uuid)
            .then((files) => {
                setBusy(false);
                if (!files.length) {
                    onResult(<Notice $tone={'warn'}>Der er ingen logfil endnu. Start serveren først.</Notice>);
                } else if (files.length === 1) {
                    share(files[0].path);
                } else {
                    setChoices(files);
                }
            })
            .catch((e) => {
                setBusy(false);
                onResult(<Notice $tone={'bad'}>{httpErrorToHuman(e)}</Notice>);
            });
    };

    return (
        <div style={{ position: 'relative' }}>
            <Btn
                type={'button'}
                disabled={busy}
                onClick={start}
                style={{ whiteSpace: 'nowrap' }}
                title={'Del loggen som et link på mclo.gs'}
            >
                <FontAwesomeIcon icon={faShareAlt} /> {busy ? 'Deler…' : 'Del log'}
            </Btn>
            {choices && (
                <div
                    style={{
                        position: 'absolute',
                        right: 0,
                        top: 'calc(100% + 6px)',
                        zIndex: 20,
                        display: 'grid',
                        gap: 4,
                        minWidth: 220,
                        padding: 6,
                        borderRadius: 10,
                        background: '#18181b',
                        border: '1px solid rgba(255,255,255,.1)',
                        boxShadow: '0 10px 30px rgba(0,0,0,.45)',
                    }}
                >
                    {choices.map((f) => (
                        <Btn
                            key={f.path}
                            type={'button'}
                            style={{ justifyContent: 'flex-start' }}
                            onClick={() => share(f.path)}
                        >
                            {f.label}
                        </Btn>
                    ))}
                </div>
            )}
        </div>
    );
};
