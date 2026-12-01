export const fieldStyle = "design-input !min-h-[36px] !py-1.5";
const iso = (year, month, day) =>
    [year, String(month).padStart(2, "0"), String(day).padStart(2, "0")].join(
        "-",
    );
export function monthRange(month) {
    const [y, m] = month.split("-").map(Number);
    return { from: iso(y, m, 1), to: iso(y, m, new Date(y, m, 0).getDate()) };
}

export default function ReviewFilters({
    filters,
    onChange,
    branches,
    workflow,
}) {
    function field(key, caption, type = "text") {
        return (
            <label className="grid gap-1 text-xs" key={key}>
                {caption}
                <input
                    className={fieldStyle}
                    type={type}
                    value={filters[key] || ""}
                    onChange={(e) => onChange({ [key]: e.target.value })}
                />
            </label>
        );
    }
    return (
        <section
            aria-label="Report filters"
            className="grid w-full gap-3 sm:grid-cols-3 lg:grid-cols-5"
        >
            <label className="grid gap-1 text-xs">
                Financial year starting April
                <input
                    className={fieldStyle}
                    type="number"
                    min="2000"
                    max="2100"
                    placeholder="YYYY"
                    onBlur={(e) => {
                        const y = Number(e.target.value);
                        if (y >= 2000 && y <= 2100)
                            onChange({
                                from: iso(y, 4, 1),
                                to: iso(y + 1, 3, 31),
                            });
                    }}
                />
            </label>
            <label className="grid gap-1 text-xs">
                Month
                <input
                    type="month"
                    className={fieldStyle}
                    onChange={(e) =>
                        e.target.value && onChange(monthRange(e.target.value))
                    }
                />
            </label>
            {field("from", "From", "date")}
            {field("to", "To", "date")}
            <label className="grid gap-1 text-xs">
                Branch
                <select
                    className={fieldStyle}
                    value={filters.branch || ""}
                    onChange={(e) => onChange({ branch: e.target.value })}
                >
                    <option value="">Authorized branches</option>
                    {branches.map((b) => (
                        <option key={b.key} value={b.key}>
                            {b.name}
                        </option>
                    ))}
                </select>
            </label>
            {field("department", "Department")}
            {!workflow && (
                <>
                    {field("speciality", "Speciality")}
                    {field("entity", "Reporting centre")}
                    {field("revenue_category", "Revenue category")}
                    <label className="grid gap-1 text-xs">
                        Patient category
                        <select
                            className={fieldStyle}
                            value={filters.patient_category || ""}
                            onChange={(e) =>
                                onChange({ patient_category: e.target.value })
                            }
                        >
                            <option value="">All categories</option>
                            {["IP", "OP", "ER"].map((x) => (
                                <option key={x}>{x}</option>
                            ))}
                        </select>
                    </label>
                    <label className="grid gap-1 text-xs">
                        Comparison
                        <select
                            className={fieldStyle}
                            value={filters.comparison || "previous_year"}
                            onChange={(e) =>
                                onChange({ comparison: e.target.value })
                            }
                        >
                            <option value="previous_year">Previous year</option>
                            <option value="previous_period">
                                Previous period
                            </option>
                        </select>
                    </label>
                </>
            )}
        </section>
    );
}
