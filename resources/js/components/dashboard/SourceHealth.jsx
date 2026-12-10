import { useQuery } from '@tanstack/react-query';
import { intelligenceApi } from '../../services/api';
import { MetricAvailability } from '../ui/MetricAvailability';

export const SourceHealth = ({ enabled }) => {
    const { data, isLoading, isError } = useQuery({
        queryKey: ['source-capabilities'],
        queryFn: () => intelligenceApi.sourceCapabilities().then(r => r.data),
        staleTime: 1000 * 60 * 15,
        enabled,
    });
    const sources = data?.success ? data.data : [];

    return (
        <div>
            {isLoading || isError || !sources.length ? (
                <p role="status" className="text-xs text-[var(--color-muted)]">
                    {isLoading ? 'Checking source status…' : 'Source status is unavailable.'}
                </p>
            ) : (
                <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                    {sources.map(source => (
                        <div key={source.key} className="rounded-md border px-3 py-2" style={{ borderColor: 'var(--color-border)' }}>
                            <p className="text-[11px] font-600 mb-1.5" style={{ color: 'var(--color-text)' }}>{source.label}</p>
                            <MetricAvailability status={source.status} />
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
};
