import { useEffect, useRef, useState } from 'react';
import { Building2, ChevronDown, Search } from 'lucide-react';

export function BranchPicker({ options, selected, onChange }) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const root = useRef(null);
    const trigger = useRef(null);
    const keys = options.map(option => option.value);
    const active = selected.includes('all') ? keys : keys.filter(key => selected.includes(key));
    const all = active.length === keys.length;
    const summary = !keys.length ? 'No branches available'
        : active.length === 1 ? options.find(option => option.value === active[0]).label
        : all ? 'All branches' : active.length ? `${active.length} of ${keys.length} branches` : 'Select branches';
    const visible = options.filter(option => option.label.toLowerCase().includes(search.trim().toLowerCase()));

    useEffect(() => {
        if (!open) {
            setSearch('');
            return;
        }
        const outside = event => {
            if (!root.current?.contains(event.target)) setOpen(false);
        };
        document.addEventListener('pointerdown', outside);
        return () => document.removeEventListener('pointerdown', outside);
    }, [open]);

    const close = () => {
        setOpen(false);
        trigger.current.focus();
    };

    return (
        <div ref={root} className="relative min-w-0 sm:min-w-52"
            onBlur={event => { if (!event.currentTarget.contains(event.relatedTarget)) setOpen(false); }}
            onKeyDown={event => { if (open && event.key === 'Escape') close(); }}>
            <span className="mb-1 block text-xs font-semibold text-slate-600">Branches</span>
            <button ref={trigger} type="button" aria-expanded={open} aria-label={`Branches, ${summary}`}
                disabled={!keys.length} onClick={() => setOpen(!open)}
                className="flex min-h-10 w-full items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 text-sm font-semibold text-slate-700 hover:border-blue-400 focus-visible:ring-2 focus-visible:ring-blue-500 disabled:opacity-60">
                <Building2 className="size-4 shrink-0 text-blue-600" />
                <span className="min-w-0 flex-1 truncate text-left">{summary}</span>
                <ChevronDown className={`size-4 shrink-0 text-slate-400 ${open ? 'rotate-180' : ''}`} />
            </button>
            {open && (
                <div role="group" aria-label="Select branches"
                    className="absolute left-0 z-50 mt-2 w-full overflow-hidden rounded-xl border border-slate-200 bg-white p-2 text-sm shadow-xl sm:min-w-72">
                    {keys.length > 5 && (
                        <label className="flex items-center gap-2 border-b border-slate-100 px-2 py-2">
                            <Search className="size-4 text-slate-400" />
                            <input autoFocus type="search" aria-label="Search branches" placeholder="Search branches"
                                value={search} onChange={event => setSearch(event.target.value)}
                                className="min-w-0 flex-1 bg-transparent text-slate-700" />
                        </label>
                    )}
                    <div className="flex items-center justify-between border-b border-slate-100 px-2 py-1">
                        <button type="button" className="py-2 font-semibold text-blue-700 disabled:text-slate-500"
                            disabled={all} onClick={() => onChange(keys)}>All branches</button>
                        <span className="text-xs text-slate-500">{active.length} of {keys.length} selected</span>
                    </div>
                    <div className="max-h-[min(16rem,40dvh)] overflow-auto py-1">
                        {!visible.length && <p className="p-3 text-center text-slate-500">No matching branches</p>}
                        {visible.map(({ value, label }) => {
                            const checked = active.includes(value);
                            return (
                                <div key={value} className={`flex items-center rounded-lg hover:bg-slate-50 ${checked ? 'bg-blue-50' : ''}`}>
                                    <label className="flex min-w-0 flex-1 items-center gap-3 px-2 py-3 text-slate-800">
                                        <input type="checkbox" checked={checked} disabled={checked && active.length === 1}
                                            className="size-4 shrink-0 accent-blue-600"
                                            onChange={() => onChange(checked ? active.filter(key => key !== value) : [...active, value])} />
                                        <span className="break-words min-w-0">{label}</span>
                                    </label>
                                    {keys.length > 1 && <button type="button" aria-label={`Only ${label}`}
                                        className="px-3 py-3 text-xs font-semibold text-blue-700 hover:underline"
                                        onClick={() => { onChange([value]); close(); }}>Only</button>}
                                </div>
                            );
                        })}
                    </div>
                    <button type="button" onClick={close} className="mt-1 w-full rounded-lg bg-blue-600 py-2 font-semibold text-white hover:bg-blue-700">Done</button>
                </div>
            )}
        </div>
    );
}
