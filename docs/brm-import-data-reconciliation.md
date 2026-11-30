# BRM import data reconciliation

Follow-up: the refund subset totals −118 units and −34,181.97 INR net. The [signed quantity proposal](billing-signed-quantity-fix-report.md) distinguishes billed units from encounters and documents the BRM MRI double-negation risk. The controls below remain pre-change results.

These controls describe the supplied exports for 28 November 2026, FY 2026–27, and the isolated Chromepet test slice. They are not approved ledger totals. Source amount totals use decimal parsing. The cashier source control includes only records with the same field count as the header.

| Basis | Source signed amount | Stored signed amount | Stored minus source | Conclusion |
|---|---:|---:|---:|---|
| Bill Items, Net Amount | 3,638,504.34 | 0.00 | -3,638,504.34 | All 2,541 rows blocked by unsigned billing quantity |
| Cashier, Paid Amount | 2,996,259.00 | 2,996,259.00 | 0.00 | Reconciles for 314 conforming-width records only |
| Packages, Service Item Amount | 245,337.68 | 245,337.68 | 0.00 | 509 pharmacy rows reconciled at stored service-amount grain |

Billing gross is 3,649,294.34 and discount is 10,790.00. The source has 2,456 Sale lines and 85 Refund lines. All use 28 November on the creation clock, while Bill Date Time spans 23, 27 and 28 November. Finance Status independently has five OP Partial Refund and nine OP Cancelled labels. Confirm which clock and statuses govern close before approving a ledger comparison.

Cashier conforming-width rows show 297 Collection and 17 Refund values with 17 negative paid amounts. Do not interpret the unsigned sum of payments or the raw row count as unique receipts. Confirm the disposition of 28 width anomalies and four exact repeats. Package rows are all Completed in source. Seven have negative quantities and service amounts. The repeated package-level price sums mechanically to 43,347,900.00 and is not a service-line revenue control. The MIS service reclassifies Chromepet package adjustment from IP to pharmacy. Confirm eligible service lines link to billed packages before adding any package values to BRM revenue.

## Business report checks

- **Revenue, pharmacy and MRI.** Use signed billed lines at the approved posting clock and reconcile classification. MRI billed value or quantity requires approved diagnostic code mapping and a separate performed-count definition.
- **OP, IP and ER.** Bills cannot confirm unbilled visits. Preserve appointment/visit, admission and discharge grains and define ER-to-IP conversion. Verify OP deduplication on usable visit IDs and choose an explicit missing-ID rule.
- **Surgery.** Procedure records can share an admission. The automated BRM fixture covers multiple procedures and duplicate admissions. Actual case counts remain unverified.
- **Collections and outstanding.** Receipt amounts are separate from credit sales. Obtain opening balances, allocations, write-offs, credits, TDS and collection cutoffs before approving outstanding balances.
- **Occupancy.** Signed off staffed-bed calendars and daily census are needed for bed days, historical occupancy, ALOS and ARPOB. The three files do not supply those controls.
- **Specialty and consolidation.** Confirm effective-dated mappings and exclusions. Group totals need complete authorized branch coverage and approved eliminations. One test branch cannot establish a group reconciliation.

Existing BRM feature tests passed on fixtures for FY/month filters, scoped exports, revisions and cache invalidation, tenant boundaries and operational aggregations. No browser dashboard, actual sample-to-approved-BRM publication, multi-branch total, or production ledger comparison was verified. The billing failure blocks actual-sample revenue sign-off.
