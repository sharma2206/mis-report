import { useEffect, useState } from 'react';
import { Maximize2, Minimize2 } from 'lucide-react';
import { RefreshCw } from 'lucide-react';
import { useDispatch } from 'react-redux';
import { setGlobalRange } from '../../store/reportSlice';
import { cn } from '../../utils/cn';
import { DateRangeFilter } from './DateRangeFilter';
import { ReportBranchFilter } from './ReportGlobalFilters';

export function PageDateBar({
    from, to, onRange, onResetRange, onRefresh, isRefreshing = false, showBranch = true, children,
}) {
    const [fullscreen, setFullscreen] = useState(Boolean(document.fullscreenElement));
    const [fullscreenError, setFullscreenError] = useState(false);
    useEffect(() => {
        const sync = () => setFullscreen(Boolean(document.fullscreenElement));
        document.addEventListener('fullscreenchange', sync);
        return () => document.removeEventListener('fullscreenchange', sync);
    }, []);
    const toggleFullscreen = async (event) => {
        const report = event.currentTarget.closest('main') || document.documentElement;
        setFullscreenError(false);
        try {
            if (document.fullscreenElement) await document.exitFullscreen();
            else await report.requestFullscreen();
        } catch {
            setFullscreenError(true);
        }
    };
    const dispatch = useDispatch();
    const useDatesOnAllReports = () => {
        dispatch(setGlobalRange({ from, to }));
        onResetRange();
    };

    return (
        <section aria-label="Report filters" className="workspace-panel no-print flex flex-wrap items-end gap-3 p-3 sm:p-4">
            {showBranch && <ReportBranchFilter />}
            {children}
            <DateRangeFilter range={{ from, to }} onRange={onRange} />
            <div className="flex min-h-10 flex-wrap items-center gap-2 sm:ml-auto">
                {onResetRange && (
                    <>
                        <button type="button" className="workspace-control" onClick={onResetRange}>Use shared dates</button>
                        <button type="button" className="workspace-control" disabled={!from || !to} onClick={useDatesOnAllReports}>Set as shared dates</button>
                    </>
                )}
                {document.fullscreenEnabled && (
                    <button type="button" className="workspace-control" onClick={toggleFullscreen}>
                        {fullscreen ? <Minimize2 className="size-4" /> : <Maximize2 className="size-4" />}
                        {fullscreen ? 'Exit full screen' : 'Full screen'}
                    </button>
                )}
                {fullscreenError && <span role="alert">Full screen unavailable</span>}
                {onRefresh && (
                    <button type="button" className="workspace-control" onClick={onRefresh} disabled={isRefreshing}>
                        <RefreshCw className={cn('size-3.5', isRefreshing && 'animate-spin')} aria-hidden="true" />
                        {isRefreshing ? 'Refreshing…' : 'Refresh'}
                    </button>
                )}
            </div>
        </section>
    );
}
