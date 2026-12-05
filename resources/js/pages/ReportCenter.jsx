import { useRef, useState } from "react";
import { Link } from "react-router-dom";
import { useSelector } from "react-redux";
import { ArrowRight, Calendar, Search } from "lucide-react";
import { AppLayout } from "../components/layout/AppLayout";
import { PageHeader } from "../components/ui/PageHeader";
import { FilterToolbar } from "../components/ui/FilterToolbar";
import { TextInput } from "../components/ui/FormField";
import { usePageBranch } from "../hooks/usePageBranch";
import { usePermissions } from "../hooks/usePermissions";
import { selectGlobalFrom, selectGlobalTo } from "../store/reportSlice";
import { misApi } from "../services/api";
import { triggerDownload } from "../utils/download";
import { today } from "../utils/dateHelpers";

const catalog = {
    MIS: [
        { id: "daily-mis", title: "Daily MIS Report", description: "Daily revenue, patient volumes and collections.", path: "/mis", permission: "mis_report", schedule: "Daily and weekly", mis: true },
        { id: "monthly-mis", title: "Month-to-Date MIS Report", description: "Revenue, patient volumes and collections from the first of the month through the report date.", path: "/mis", permission: "mis_report", schedule: "Monthly", mis: true },
    ],
    BRM: [
        { id: "brm-doctor", title: "BRM Report (Doctor-wise)", description: "Doctor-wise and department revenue for the selected period.", path: "/brm", permission: "brm_report", schedule: "Weekly and monthly", brm: true },
        { id: "business-review", title: "Business Review", description: "Revenue, targets, operations, reconciliation and management actions.", path: "/business-review", permission: "brm_report" },
    ],
    Financial: [
        { id: "revenue", title: "Revenue Summary", description: "Revenue by service type and department.", path: "/financial?tab=revenue", permission: "financial" },
        { id: "collections", title: "Collection Report", description: "Collections by payment mode and patient type.", path: "/financial?tab=collections", permission: "financial" },
        { id: "payers", title: "Payer-wise Report", description: "Revenue and patient counts by payer type.", path: "/financial?tab=payers", permission: "financial" },
    ],
    Operational: [
        { id: "beds", title: "Bed Occupancy Report", description: "Ward-level occupancy and bed availability.", path: "/operational?tab=beds", permission: "operational" },
        { id: "admissions", title: "Admission & Discharge", description: "Admission and discharge trends for the selected period.", path: "/operational?tab=admissions", permission: "operational" },
    ],
    Clinical: [
        { id: "surgery", title: "Surgery Analytics", description: "Surgery activity, surgeon performance and operating theatre metrics.", path: "/surgery", permission: "surgery" },
        { id: "doctors", title: "Doctor Performance", description: "Doctor-wise revenue and patient volumes.", path: "/doctors", permission: "doctors" },
        { id: "departments", title: "Department Report", description: "Revenue and patient volumes by department.", path: "/departments", permission: "departments" },
        { id: "pharmacy", title: "Pharmacy Analytics", description: "Pharmacy revenue and item performance.", path: "/pharmacy", permission: "pharmacy" },
    ],
};

const actionClass = "rounded-md border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:border-blue-500 disabled:opacity-50";

function reportActions(report, can) {
    if (report.brm) return can("brm_report.export") ? ["Excel"] : [];
    if (!report.mis) return [];

    return [
        ...(can("mis_report.export") ? ["Excel", "CSV"] : []),
        ...(can("mis_report.export") || can("mis_report.print") ? ["PDF"] : []),
        ...(can("mis_report.email") ? ["Email"] : []),
    ];
}

export default function ReportCenter() {
    const { branch, branches, setBranch } = usePageBranch();
    const { can } = usePermissions();
    const globalFrom = useSelector(selectGlobalFrom);
    const globalTo = useSelector(selectGlobalTo);
    const [filter, setFilter] = useState("All");
    const [search, setSearch] = useState("");
    const [dates, setDates] = useState({});
    const [emailReport, setEmailReport] = useState(null);
    const [busy, setBusy] = useState(false);
    const [feedback, setFeedback] = useState(null);
    const inFlight = useRef(false);
    const from = dates.from ?? globalFrom;
    const to = dates.to ?? globalTo;
    const maxDate = today();
    const validDate = Boolean(to && to <= maxDate);
    const validRange = Boolean(validDate && from && from <= to);

    const available = Object.entries(catalog)
        .map(([category, reports]) => [category, reports.filter((report) => can(`${report.permission}.view`))])
        .filter(([, reports]) => reports.length);
    const reports = available.flatMap(([, group]) => group);
    const filters = ["All", ...available.map(([category]) => category)];
    if (reports.some((report) => report.schedule)) filters.push("Scheduled");
    const activeFilter = filters.includes(filter) ? filter : "All";
    const query = search.trim().toLowerCase();
    const matches = available.map(([category, group]) => [category, group.filter((report) =>
        (activeFilter === "All" || activeFilter === category || (activeFilter === "Scheduled" && report.schedule))
        && `${report.title} ${report.description}`.toLowerCase().includes(query),
    )]).filter(([, group]) => group.length);
    const showActions = reports.some((report) => reportActions(report, can).length);
    const showFrom = reports.some((report) => report.brm && reportActions(report, can).length);

    async function runAction(report, format, recipient) {
        if (inFlight.current || !branch || !validDate || (report.brm && !validRange) || !reportActions(report, can).includes(format)) return;
        inFlight.current = true;
        setBusy(true);
        setFeedback(null);

        try {
            if (format === "Email") {
                await misApi.emailReport(branch, to, recipient);
                setEmailReport(null);
                setFeedback({ message: "Report email queued." });
                return;
            }

            const fetchReport = {
                Excel: misApi.exportExcel,
                PDF: misApi.exportPdf,
                CSV: misApi.exportCsv,
            };
            const filename = report.brm
                ? `BRM-${branch}-${from}-${to}.xlsx`
                : `MIS-${branch}-${to}.${format === "Excel" ? "xlsx" : format.toLowerCase()}`;
            await triggerDownload(
                report.brm ? () => misApi.exportBrm(branch, from, to) : () => fetchReport[format](branch, to),
                filename,
                undefined,
                undefined,
                () => setFeedback({ error: true, message: `Download failed for ${report.title}. Please try again.` }),
            );
        } catch {
            setFeedback({ error: true, message: "The report email could not be queued. Please try again." });
        } finally {
            inFlight.current = false;
            setBusy(false);
        }
    }

    return (
        <AppLayout topbar={<PageHeader title="Report Center" description={`${reports.length} reports available`} />}>
            <main className="flex-1 overflow-y-auto p-5">
                <FilterToolbar>
                    <div className="relative min-w-[220px] flex-1 sm:max-w-xs">
                        <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" aria-hidden="true" />
                        <TextInput type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search reports" aria-label="Search reports" className="pl-9" />
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {filters.map((option) => (
                            <button key={option} type="button" aria-pressed={activeFilter === option}
                                className={`${actionClass} aria-pressed:bg-blue-700 aria-pressed:text-white`}
                                onClick={() => setFilter(option)}>
                                {option}
                            </button>
                        ))}
                    </div>
                    {can("scheduler.view") && <Link to="/scheduler" className={actionClass}>Scheduler status</Link>}
                </FilterToolbar>

                {showActions && (
                    <fieldset disabled={busy} className="my-4 flex flex-wrap gap-3 rounded-lg border border-slate-200 p-3">
                        <legend className="px-1 text-sm font-semibold">Download and email settings</legend>
                        <label className="grid gap-1 text-xs">
                            Branch
                            <select value={branch} onChange={(event) => setBranch(event.target.value)} className="design-input">
                                {!branches.length && <option value="">No branch available</option>}
                                {branches.map(({ key, label }) => <option key={key} value={key}>{label}</option>)}
                            </select>
                        </label>
                        {showFrom && (
                            <label className="grid gap-1 text-xs">
                                BRM start date
                                <input type="date" value={from} max={to || maxDate} onChange={(event) => setDates({ ...dates, from: event.target.value })} className="design-input" />
                            </label>
                        )}
                        <label className="grid gap-1 text-xs">
                            Report date{showFrom ? " / BRM end date" : ""}
                            <input type="date" value={to} max={maxDate} onChange={(event) => setDates({ ...dates, to: event.target.value })} className="design-input" />
                        </label>
                        {(!validDate || (showFrom && !validRange)) && (
                            <p className="self-end text-sm text-red-700">
                                {!validDate ? "Choose a report date on or before today." : "Choose a BRM start date on or before its end date."}
                            </p>
                        )}
                    </fieldset>
                )}

                {emailReport && (
                    <form className="my-4 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 p-3"
                        onSubmit={(event) => {
                            event.preventDefault();
                            runAction(emailReport, "Email", new FormData(event.currentTarget).get("recipient").trim());
                        }}>
                        <label className="grid gap-1 text-sm">
                            Recipient for {emailReport.title}
                            <input autoFocus name="recipient" type="email" required maxLength={254} disabled={busy} className="design-input" />
                        </label>
                        <button className={actionClass} disabled={busy || !branch || !validDate || !can("mis_report.email")}>Queue email</button>
                        <button type="button" className={actionClass} disabled={busy} onClick={() => setEmailReport(null)}>Cancel</button>
                    </form>
                )}
                {busy && <p role="status" className="my-3 text-sm">Processing report…</p>}
                {feedback && <p role={feedback.error ? "alert" : "status"} className={`my-3 text-sm ${feedback.error ? "text-red-700" : "text-green-700"}`}>{feedback.message}</p>}

                <div className="space-y-6">
                    {matches.map(([category, group]) => (
                        <section key={category} aria-label={category}>
                            <h2 className="mb-3 text-sm font-bold">{category}</h2>
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                                {group.map((report) => (
                                    <article key={report.id} className="flex flex-col gap-2 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                                        <h3 className="font-semibold text-slate-800">{report.title}</h3>
                                        <p className="grow text-sm text-slate-600">{report.description}</p>
                                        {report.schedule && (
                                            <p className="flex items-center gap-1 text-xs text-slate-600">
                                                <Calendar className="h-3.5 w-3.5" aria-hidden="true" />
                                                Configured schedule · {report.schedule}
                                            </p>
                                        )}
                                        <div className="mt-2 flex flex-wrap gap-2">
                                            <Link to={report.path} className={`${actionClass} inline-flex items-center gap-1`} aria-label={`Open ${report.title}`}>
                                                Open <ArrowRight className="h-3 w-3" aria-hidden="true" />
                                            </Link>
                                            {reportActions(report, can).map((format) => (
                                                <button type="button" key={format} className={actionClass}
                                                    disabled={busy || !branch || !validDate || (report.brm && !validRange)}
                                                    aria-label={format === "Email" ? `Email ${report.title}` : `Download ${report.title} as ${format}`}
                                                    onClick={() => format === "Email" ? setEmailReport(report) : runAction(report, format)}>
                                                    {format}
                                                </button>
                                            ))}
                                        </div>
                                    </article>
                                ))}
                            </div>
                        </section>
                    ))}
                    {!reports.length && <p className="py-12 text-center text-slate-600">No reports are available for your permissions.</p>}
                    {reports.length > 0 && !matches.length && (
                        <p className="py-12 text-center text-slate-600">No reports match your search and category.</p>
                    )}
                </div>
            </main>
        </AppLayout>
    );
}
