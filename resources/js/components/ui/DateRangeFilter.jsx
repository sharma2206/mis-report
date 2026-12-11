import { useState, useRef, useEffect } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import { CalendarDays, ChevronDown, Check } from 'lucide-react';
import { cn } from '../../utils/cn';
import { DATE_PRESETS as PRESETS } from '../../constants';
import { today, resolvePresetRange } from '../../utils/dateHelpers';
import {
    selectGlobalPreset, selectGlobalFrom, selectGlobalTo,
    setGlobalPreset, setGlobalRange,
} from '../../store/reportSlice';

function fmtDisplay(from, to) {
    if (!from) return 'Select range';
    const opts = { day: '2-digit', month: 'short', year: 'numeric' };
    const f = new Date(from + 'T00:00:00').toLocaleDateString('en-IN', opts);
    const t = to ? new Date(to + 'T00:00:00').toLocaleDateString('en-IN', opts) : f;
    return from === to ? f : `${f} – ${t}`;
}

export const DateRangeFilter = ({ className, range, onRange, align = 'start' }) => {
    const dispatch  = useDispatch();
    const globalPreset = useSelector(selectGlobalPreset);
    const globalFrom = useSelector(selectGlobalFrom);
    const globalTo = useSelector(selectGlobalTo);
    const from = range?.from ?? globalFrom;
    const to = range?.to ?? globalTo;
    const preset = range ? PRESETS.find(({ key }) => {
        const candidate = resolvePresetRange(key);
        return candidate.from === from && candidate.to === to;
    })?.key : globalPreset;
    const todayStr  = today();

    const [open,        setOpen]        = useState(false);
    const [customFrom,  setCustomFrom]  = useState(from);
    const [customTo,    setCustomTo]    = useState(to);
    const [showCustom,  setShowCustom]  = useState(!preset || preset === 'custom');
    const validRange = customFrom && customTo && customFrom <= customTo && customTo <= todayStr;

    const panelRef  = useRef(null);
    const triggerRef = useRef(null);

    // Close on outside click
    useEffect(() => {
        if (!open) return;
        const handler = (e) => {
            if (!panelRef.current?.contains(e.target) && !triggerRef.current?.contains(e.target)) {
                setOpen(false);
            }
        };
        document.addEventListener('mousedown', handler);
        return () => document.removeEventListener('mousedown', handler);
    }, [open]);

    // Sync custom inputs when Redux changes externally
    useEffect(() => { setCustomFrom(from); setCustomTo(to); }, [from, to]);
    useEffect(() => { setShowCustom(!preset || preset === 'custom'); }, [preset]);

    const handlePreset = (key) => {
        if (onRange) onRange(resolvePresetRange(key));
        else dispatch(setGlobalPreset(key));
        setShowCustom(false);
        setOpen(false);
        triggerRef.current?.focus();
    };

    const handleApply = () => {
        if (!validRange) return;
        const next = { from: customFrom, to: customTo };
        if (onRange) onRange(next);
        else dispatch(setGlobalRange(next));
        setOpen(false);
        triggerRef.current?.focus();
    };

    const presetLabel = PRESETS.find(p => p.key === preset)?.label;

    return (
        <div className={cn('relative min-w-0', className)} onKeyDown={(event) => {
            if (event.key === 'Escape' && open) {
                setOpen(false);
                triggerRef.current?.focus();
            }
        }}>
            <span className="mb-1 block text-xs font-semibold text-[var(--color-text-secondary)]">Date range</span>
            {/* ── Trigger button ───────────────────────────────────────────── */}
            <button
                ref={triggerRef}
                type="button"
                aria-expanded={open}
                aria-label={`Date range, ${fmtDisplay(from, to)}`}
                onClick={() => setOpen(o => !o)}
                className={cn(
                    'workspace-control min-h-10 w-full justify-start',
                    open && 'workspace-control-primary',
                )}
            >
                <CalendarDays className="w-3.5 h-3.5 text-slate-400 flex-shrink-0" />
                <span className="truncate max-w-[220px]">{fmtDisplay(from, to)}</span>
                {presetLabel && (
                    <span className="px-1.5 py-0.5 rounded-full bg-blue-100 text-blue-700 text-[10px] font-700 flex-shrink-0">
                        {presetLabel}
                    </span>
                )}
                <ChevronDown className={cn('w-3.5 h-3.5 text-slate-400 transition-transform flex-shrink-0', open && 'rotate-180')} />
            </button>

            {/* ── Dropdown panel ───────────────────────────────────────────── */}
            {open && (
                <div
                    ref={panelRef}
                    className={cn('workspace-panel absolute top-full z-50 mt-2 w-72 max-w-[calc(100vw-3rem)] space-y-3 p-3 shadow-xl',
                        align === 'end' ? 'right-0' : 'left-0')}
                >
                    {/* Preset grid */}
                    <div>
                        <p className="text-[10px] font-700 uppercase tracking-wider text-slate-400 mb-2">Quick Select</p>
                        <div className="grid grid-cols-3 gap-1.5">
                            {PRESETS.map(p => (
                                <button
                                    key={p.key}
                                    onClick={() => handlePreset(p.key)}
                                    className={cn(
                                        'flex items-center justify-center gap-1 px-2 py-1.5 rounded-lg text-[11px] font-600 border transition-all cursor-pointer',
                                        preset === p.key
                                            ? 'bg-blue-600 text-white border-blue-600 shadow-sm'
                                            : 'bg-slate-50 text-slate-600 border-slate-200 hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700',
                                    )}
                                >
                                    {preset === p.key && <Check className="w-3 h-3 flex-shrink-0" />}
                                    {p.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    {/* Divider */}
                    <div className="border-t border-slate-100" />

                    {/* Custom range */}
                    <div>
                        <button
                            onClick={() => setShowCustom(v => !v)}
                            className="flex items-center justify-between w-full text-[10px] font-700 uppercase tracking-wider text-slate-400 hover:text-slate-600 transition-colors cursor-pointer"
                        >
                            <span>Custom Range</span>
                            <ChevronDown className={cn('w-3 h-3 transition-transform', showCustom && 'rotate-180')} />
                        </button>

                        {showCustom && (
                            <div className="mt-2 space-y-2">
                                <div className="grid grid-cols-2 gap-2">
                                    <label className="grid gap-1 text-xs font-semibold">From
                                        <input
                                            type="date"
                                            value={customFrom}
                                            max={customTo || todayStr}
                                            onChange={e => setCustomFrom(e.target.value)}
                                            className="design-input min-w-0"
                                        />
                                    </label>
                                    <label className="grid gap-1 text-xs font-semibold">To
                                        <input
                                            type="date"
                                            value={customTo}
                                            min={customFrom}
                                            max={todayStr}
                                            onChange={e => setCustomTo(e.target.value)}
                                            className="design-input min-w-0"
                                        />
                                    </label>
                                </div>
                                <button
                                    onClick={handleApply}
                                    disabled={!validRange}
                                    className="w-full py-1.5 rounded-lg bg-blue-600 text-white text-[12px] font-600 hover:bg-blue-700 transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                                >
                                    Apply Range
                                </button>
                            </div>
                        )}
                    </div>

                </div>
            )}
        </div>
    );
};
