import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faShareAlt } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import { Btn, Empty, Muted, Notice, Page, PageHeader, RowCard, SectionCard } from '@/components/server/v3ui';
import { getLogFiles, shareLog } from '@/api/server/nodexa';
import { FlashNotice, Mono, useFlash, useServerUuid } from './shared';

const size = (b: number) =>
    b > 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`;

export default () => {
    const uuid = useServerUuid();
    const [files, setFiles] = useState<{ path: string; label: string; size: number }[] | null>(null);
    const [link, setLink] = useState<string | null>(null);
    const [copied, setCopied] = useState(false);
    const { flash, busy, run } = useFlash();

    useEffect(() => {
        run('load', () => getLogFiles(uuid)).then((f) => setFiles(f || []));
    }, [uuid]);

    const share = (path: string) =>
        run(`share-${path}`, () => shareLog(uuid, path)).then((r) => {
            if (r) {
                setLink(r.url);
                setCopied(false);
            }
        });

    const copy = () => {
        if (!link) return;
        navigator.clipboard?.writeText(link).then(() => setCopied(true));
    };

    return (
        <ServerContentBlock title={'Del log'}>
            <Page>
                <PageHeader
                    icon={<FontAwesomeIcon icon={faShareAlt} />}
                    title={'Del log'}
                    subtitle={
                        'Lav et link til loggen på mclo.gs, som du kan sende til support eller en plugin-udvikler.'
                    }
                />
                <FlashNotice flash={flash} />
                {link && (
                    <Notice $tone={'good'}>
                        <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
                            <a href={link} target={'_blank'} rel={'noopener noreferrer'}>
                                <Mono>{link}</Mono>
                            </a>
                            <Btn onClick={copy}>{copied ? 'Kopieret' : 'Kopiér link'}</Btn>
                        </div>
                    </Notice>
                )}
                <SectionCard icon={<FontAwesomeIcon icon={faShareAlt} />} title={'Logfiler'}>
                    {files === null ? (
                        <Spinner centered />
                    ) : files.length === 0 ? (
                        <Empty>Der er ingen logfil endnu. Start serveren først.</Empty>
                    ) : (
                        <div style={{ display: 'grid', gap: 10 }}>
                            {files.map((f) => (
                                <RowCard key={f.path}>
                                    <div>
                                        <strong>{f.label}</strong>
                                        <Muted style={{ margin: 0 }}>{size(f.size)}</Muted>
                                    </div>
                                    <Btn $variant={'primary'} disabled={!!busy} onClick={() => share(f.path)}>
                                        {busy === `share-${f.path}` ? 'Uploader…' : 'Del'}
                                    </Btn>
                                </RowCard>
                            ))}
                        </div>
                    )}
                </SectionCard>
                <Muted>
                    Licensnøgler, adgangskoder, tokens og webhooks fjernes, før loggen sendes. mclo.gs skjuler
                    IP-adresser. Store logs forkortes til de sidste 4 MB.
                </Muted>
            </Page>
        </ServerContentBlock>
    );
};
