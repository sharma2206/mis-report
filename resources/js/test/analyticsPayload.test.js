import { describe, expect, it } from 'vitest';
import { arrayPayload, doctorRows } from '../utils/analyticsPayload';

describe('analytics payload normalization', () => {
    it('extracts the current doctor performance contract', () => {
        const doctors = [{ doctor: 'Dr A', total_revenue: 100 }];
        expect(doctorRows({ doctors })).toEqual(doctors);
    });

    it('converts a cached legacy by_doctor payload', () => {
        expect(doctorRows({ by_doctor: [{ treating_doctor: 'Dr B', total: '250' }] }))
            .toEqual([{ treating_doctor: 'Dr B', total: '250', doctor: 'Dr B', total_revenue: '250' }]);
    });

    it('returns empty arrays for malformed successful payloads', () => {
        expect(doctorRows({ total_revenue: 100 })).toEqual([]);
        expect(arrayPayload({ data: [] })).toEqual([]);
    });
});
