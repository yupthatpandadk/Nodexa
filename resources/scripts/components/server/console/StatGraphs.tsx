import React, { useEffect, useRef } from 'react';
import { ServerContext } from '@/state/server';
import { SocketEvent } from '@/components/server/events';
import useWebsocketEvent from '@/plugins/useWebsocketEvent';
import { Line } from 'react-chartjs-2';
import { accent, useChart, useChartTickLabel } from '@/components/server/console/chart';
import { hexToRgba } from '@/lib/helpers';
import { bytesToString } from '@/lib/formatters';
import { CloudDownloadIcon, CloudUploadIcon } from '@heroicons/react/solid';
import ChartBlock from '@/components/server/console/ChartBlock';
import Tooltip from '@/components/elements/tooltip/Tooltip';

export default ({
    activeMetric = 'all',
    compact = false,
}: {
    activeMetric?: 'cpu' | 'memory' | 'network' | 'all';
    compact?: boolean;
}) => {
    const status = ServerContext.useStoreState((state) => state.status.value);
    const limits = ServerContext.useStoreState((state) => state.server.data!.limits);
    const previous = useRef<Record<'tx' | 'rx', number>>({ tx: -1, rx: -1 });

    const cpu = useChartTickLabel('CPU', limits.cpu, '%', 2);
    const memory = useChartTickLabel('Memory', limits.memory, 'MiB');
    const network = useChart('Network', {
        sets: 2,
        options: {
            scales: {
                y: {
                    ticks: {
                        callback(value) {
                            return bytesToString(typeof value === 'string' ? parseInt(value, 10) : value);
                        },
                    },
                },
            },
        },
        callback(opts, index) {
            return {
                ...opts,
                label: !index ? 'Netværk ud' : 'Netværk ind',
                borderColor: !index ? accent() : '#a1a1aa',
                backgroundColor: !index ? accent(0.14) : hexToRgba('#a1a1aa', 0.08),
            };
        },
    });

    useEffect(() => {
        if (status === 'offline') {
            cpu.clear();
            memory.clear();
            network.clear();
        }
    }, [status]);

    useWebsocketEvent(SocketEvent.STATS, (data: string) => {
        let values: any = {};
        try {
            values = JSON.parse(data);
        } catch (e) {
            return;
        }
        cpu.push(values.cpu_absolute);
        memory.push(Math.floor(values.memory_bytes / 1024 / 1024));
        network.push([
            previous.current.tx < 0 ? 0 : Math.max(0, values.network.tx_bytes - previous.current.tx),
            previous.current.rx < 0 ? 0 : Math.max(0, values.network.rx_bytes - previous.current.rx),
        ]);

        previous.current = { tx: values.network.tx_bytes, rx: values.network.rx_bytes };
    });

    return (
        <>
            {(activeMetric === 'all' || activeMetric === 'cpu') && (
                <ChartBlock title={'CPU'}>
                    <div className={compact ? 'relative h-[155px]' : undefined}>
                        <Line
                            {...cpu.props}
                            options={compact ? { ...cpu.props.options, maintainAspectRatio: false } : cpu.props.options}
                        />
                    </div>
                </ChartBlock>
            )}
            {(activeMetric === 'all' || activeMetric === 'memory') && (
                <ChartBlock title={'Hukommelse'}>
                    <div className={compact ? 'relative h-[155px]' : undefined}>
                        <Line
                            {...memory.props}
                            options={
                                compact ? { ...memory.props.options, maintainAspectRatio: false } : memory.props.options
                            }
                        />
                    </div>
                </ChartBlock>
            )}
            {(activeMetric === 'all' || activeMetric === 'network') && (
                <ChartBlock
                    title={'Netværk'}
                    legend={
                        <>
                            <Tooltip arrow content={'Ind'}>
                                <span
                                    style={{ display: 'inline-flex', alignItems: 'center', gap: 5, color: '#a1a1aa' }}
                                >
                                    <CloudDownloadIcon style={{ width: 15, height: 15 }} /> Ind
                                </span>
                            </Tooltip>
                            <Tooltip arrow content={'Ud'}>
                                <span
                                    style={{
                                        display: 'inline-flex',
                                        alignItems: 'center',
                                        gap: 5,
                                        color: 'var(--nodexa-panel-accent, #f97316)',
                                    }}
                                >
                                    <CloudUploadIcon style={{ width: 15, height: 15 }} /> Ud
                                </span>
                            </Tooltip>
                        </>
                    }
                >
                    <div className={compact ? 'relative h-[155px]' : undefined}>
                        <Line
                            {...network.props}
                            options={
                                compact
                                    ? { ...network.props.options, maintainAspectRatio: false }
                                    : network.props.options
                            }
                        />
                    </div>
                </ChartBlock>
            )}
        </>
    );
};
