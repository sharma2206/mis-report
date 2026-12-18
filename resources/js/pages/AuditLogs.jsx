import { PageHeader } from '../components/ui/PageHeader';
import { useState } from 'react';
import { useSelector } from 'react-redux';
import { Navigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { createColumnHelper } from '@tanstack/react-table';
import { ClipboardList, Search, RefreshCw, Filter } from 'lucide-react';
import { AppLayout } from '../components/layout/AppLayout';
import DataTable from '../components/ui/DataTable';
import { TableSkeleton } from '../components/ui/Skeleton';
import { selectToken } from '../store/authSlice';
import { auditLogsApi } from '../services/api';
import { useBranches } from '../hooks/useBranches';
import { today } from '../utils/dateHelpers';
import { cn } from '../utils/cn';

const colHelper = createColumnHelper();

const EVENT_COLORS = {
    login:    'bg-green-100 text-green-700',
    logout:   'bg-slate-100 text-slate-600',
    import:   'bg-blue-100 text-blue-700',
    export:   'bg-violet-100 text-violet-700',
    delete:   'bg-red-100 text-red-700',
    update:   'bg-amber-100 text-amber-700',
    create:   'bg-teal-100 text-teal-700',
    report:   'bg-indigo-100 text-indigo-700',
    email:    'bg-pink-100 text-pink-700',
    rollback: 'bg-orange-100 text-orange-700',
};

const eventColor = (event = '') => {
    const normalized = String(event ?? '').toLowerCase();
    if (/failed|denied|locked|error/.test(normalized) && !normalized.includes('unlocked')) return 'bg-red-100 text-red-700';
    const key = Object.keys(EVENT_COLORS).find(k => normalized.includes(k));
    return key ? EVENT_COLORS[key] : 'bg-slate-100 text-slate-600';
};

const COLS = [
    colHelper.accessor('created_at', {
        header: 'Date & time',
        cell: i => {
            const d = new Date(i.getValue());
            return (
                <div className="flex flex-col">
                    <span className="text-[13px] text-slate-700 tabular-nums">{d.toLocaleDateString('en-IN')}</span>
                    <span className="text-xs text-[var(--color-muted)] tabular-nums">{d.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' })}</span>
                </div>
            );
        },
        meta: { className: 'w-28' },
    }),
    colHelper.accessor('event', {
        header: 'Event',
        cell: i => (
            <span className={cn('inline-flex items-center px-2 py-0.5 rounded-full text-xs font-600 capitalize', eventColor(i.getValue()))}>
                {String(i.getValue() ?? "").replace(/_/g, " ")}
            </span>
        ),
        meta: { className: 'min-w-[140px]' },
    }),
    colHelper.accessor('user', {
        header: 'User',
        cell: i => {
            const u = i.getValue();
            return u ? (
                <div className="flex flex-col">
                    <span className="text-[13px] font-600 text-slate-700">{u.name}</span>
                    <span className="text-xs text-slate-400">{u.email}</span>
                </div>
            ) : <span className="text-slate-400 text-[13px]">System</span>;
        },
    }),
    colHelper.accessor('branch', {
        header: 'Branch',
        cell: i => i.getValue() ? (
            <span className="capitalize text-[13px] text-slate-600">{i.getValue()}</span>
        ) : <span className="text-slate-300">—</span>,
        meta: { className: 'w-28' },
    }),
    colHelper.accessor('report_date', {
        header: 'Report Date',
        cell: i => i.getValue() ? <span className="text-[13px] tabular-nums text-slate-600">{i.getValue()}</span> : <span className="text-slate-300">—</span>,
        meta: { className: 'w-28' },
    }),
    colHelper.accessor('ip_address', {
        header: 'IP address',
        cell: i => <span className="text-xs tabular-nums text-slate-400">{i.getValue() || '—'}</span>,
        meta: { className: 'w-28' },
    }),
];

export default function AuditLogs() {
    const token = useSelector(selectToken);
    const todayStr = today();
    const { branches } = useBranches();
    const eventsQ = useQuery({ queryKey: ["audit-event-types"], queryFn: () => auditLogsApi.events().then(r => r.data.data) });

    const [search,   setSearch]   = useState('');
    const [branch,   setBranch]   = useState('');
    const [from,     setFrom]     = useState('');
    const [to,       setTo]       = useState('');
    const [page,     setPage]     = useState(1);
    const [pageSize, setPageSize] = useState(50);

    const params = { per_page: pageSize, page };
    if (search) params.event  = search;
    if (branch) params.branch = branch;
    if (from)   params.from   = from;
    if (to)     params.to     = to;

    const q = useQuery({
        queryKey: ['audit-logs', params],
        queryFn:  () => auditLogsApi.list(params).then(r => r.data),
        placeholderData: (prev) => prev,
    });

    if (!token) return <Navigate to="/login" replace />;

    const logs = q.data?.success ? (q.data.data ?? []) : [];
    const meta = q.data?.meta ?? {};

    return (
        <AppLayout topbar={<PageHeader title="Audit Logs" icon={ClipboardList} description="Search and review system activity."
            actions={<button type="button" className="workspace-control" onClick={() => q.refetch()} disabled={q.isFetching}>
                <RefreshCw className="size-4" aria-hidden="true" /> {q.isFetching ? 'Refreshing…' : 'Refresh'}
            </button>} />}>
            <main className="admin-workspace flex-1 overflow-y-auto p-4 space-y-4">

                {/* Filter bar */}
                <div className="workspace-panel admin-toolbar flex flex-wrap gap-3 items-end">
                    <div className="flex flex-col gap-1 flex-1 min-w-[180px]">
                        <label className="text-xs font-600 text-slate-600">Search Event</label>
                        <div className="relative">
                            <Search className="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-400 pointer-events-none" />
                            <input aria-label="Search events" type="search" list="audit-events" value={search} onChange={e => { setSearch(e.target.value); setPage(1); }} placeholder="login, import, export…"
                                className="w-full pl-8 pr-3 py-1.5 border border-slate-200 rounded-lg text-[13px] text-slate-700 outline-none focus:border-slate-400 placeholder:text-slate-300" />
                        </div>
                    </div>
                    <datalist id="audit-events">{(eventsQ.data ?? []).map(event => <option key={event} value={event} />)}</datalist>
                    <div className="flex flex-col gap-1">
                        <label className="text-xs font-600 text-slate-600">Branch</label>
                        <select aria-label="Branch" value={branch} onChange={e => { setBranch(e.target.value); setPage(1); }}
                            className="border border-slate-200 rounded-lg px-2.5 py-1.5 text-[13px] text-slate-700 outline-none focus:border-slate-400 bg-white cursor-pointer">
                            <option value="">All Branches</option>
                            {branches.map(item => <option key={item.key} value={item.key}>{item.label}</option>)}
                        </select>
                    </div>
                    <div className="flex flex-col gap-1">
                        <label className="text-xs font-600 text-slate-600">From</label>
                        <input type="date" aria-label="From date" value={from} max={to || todayStr} onChange={e => { setFrom(e.target.value); setPage(1); }}
                            className="border border-slate-200 rounded-lg px-2.5 py-1.5 text-[13px] text-slate-700 outline-none focus:border-slate-400" />
                    </div>
                    <div className="flex flex-col gap-1">
                        <label className="text-xs font-600 text-slate-600">To</label>
                        <input type="date" aria-label="To date" value={to} min={from} max={todayStr} onChange={e => { setTo(e.target.value); setPage(1); }}
                            className="border border-slate-200 rounded-lg px-2.5 py-1.5 text-[13px] text-slate-700 outline-none focus:border-slate-400" />
                    </div>
                    {(search || branch || from || to) && (
                        <button onClick={() => { setSearch(''); setBranch(''); setFrom(''); setTo(''); setPage(1); }}
                            className="workspace-control">
                            Clear filters
                        </button>
                    )}
                </div>

                {/* Table */}
                <div className="workspace-panel admin-list overflow-hidden">
                    <div className="admin-list-header flex items-center gap-3">
                        <div className="w-6 h-6 rounded-md bg-slate-100 flex items-center justify-center flex-shrink-0">
                            <Filter className="w-3.5 h-3.5 text-slate-500" />
                        </div>
                        <span className="text-sm font-700 flex-1">Activity history</span>
                        <span className="text-sm text-[var(--color-muted)]" aria-live="polite">{q.isFetching ? "Updating" : q.isError ? "Unavailable" : `${meta.total ?? 0} events`}</span>
                    </div>
                    <div className="p-4">
                        {q.isLoading ? <TableSkeleton rows={12} cols={6} /> : q.isError ? <div role="alert" className="admin-error">Unable to load activity. <button className="workspace-control" onClick={() => q.refetch()}>Retry</button></div> : (
                            <DataTable
                                data={logs}
                                columns={COLS}
                                pageSize={meta.per_page ?? pageSize}
                                searchable={false}
                                updating={q.isPlaceholderData}
                                emptyText="No events match the current filters."
                                server={{
                                    page: meta.current_page ?? page,
                                    pageCount: meta.last_page ?? 1,
                                    total: meta.total ?? 0,
                                    onPageChange: setPage,
                                    onPageSizeChange: size => { setPageSize(size); setPage(1); },
                                }}
                            />
                        )}
                    </div>
                </div>

            </main>
        </AppLayout>
    );
}
