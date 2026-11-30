export function doctorRows(payload) {
    if (Array.isArray(payload)) return payload;
    if (Array.isArray(payload?.doctors)) return payload.doctors;

    if (Array.isArray(payload?.by_doctor)) {
        return payload.by_doctor.map((row) => ({
            ...row,
            doctor: row.doctor ?? row.treating_doctor ?? row.doctor_name,
            total_revenue: row.total_revenue ?? row.revenue ?? row.total ?? 0,
        }));
    }

    return [];
}

export function arrayPayload(payload) {
    return Array.isArray(payload) ? payload : [];
}
