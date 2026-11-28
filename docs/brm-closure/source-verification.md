# HIMS source verification checklist

**DBA return instructions.** Complete one row per physical object below. Split a row when separate objects supply history, corrections or facility mappings. All descriptions in the field checklist are business concepts to locate. Enter the exact qualified object and column names, types and nullability from the approved dictionary or view definition. A dashboard migration, Eloquent model or matching name is insufficient evidence of an operational source.

| Source | Operational table/view | Verified primary or unique key | Tenant and branch scope to verify | Expected grant |
|---|---|---|---|---|
| Bill headers | Unverified | Pending | Owning entity and issuing facility | R |
| Bill items | Unverified | Pending | Owning entity and delivering/issuing facility, inherited from header if documented | R |
| OP encounters | Unverified | Pending | Tenant and registration/visit facility | R |
| IP admissions/discharges | Unverified | Pending | Tenant and admitting/discharging facility, including transfers | R |
| ER admissions | Unverified | Pending | Tenant and ER facility | R |
| Cashier collections | Unverified | Pending | Tenant and receiving facility versus billed facility | R |
| Invoice-to-receipt allocations | Unverified | Pending | Tenant and facilities on both sides of settlement | R |
| Surgery records | Unverified | Pending | Tenant and operating facility | R |
| MRI performed events | Unverified | Pending | Tenant and performing facility | R |
| Daily bed census | Unverified | Pending | Tenant, facility and ward coverage | R |
| Staffed bed capacity | Unverified | Pending | Tenant, facility and ward coverage | R |

**R** means object-specific SELECT for the dedicated reader on the DBA-approved reporting object with authorized tenant/facility scope. Record the object, grantee role, effective visibility and DBA confirmation of read-only privileges. An approved extract can be supplied instead, with producer, source definition, extraction time, scope, revision and control totals. No database grant is needed by the recipient for that delivery method.

| Source | Candidate grain and identity to test | Dates and statuses to map | Amounts or quantities | Join and cardinality checks |
|---|---|---|---|---|
| Bill headers | One issued invoice or adjustment document, including revision rules | Issued, posted, cancelled, refunded; document type and finality | Gross, discount, tax, credit and signed net, currency | Document to line items (1:many), encounter, payer and original invoice. Compare header and summed lines separately. |
| Bill items | One posting line; request immutable line ID or documented composite | Service, posting and reversal dates; sale, void, refund and credit statuses | Quantity, gross, discount, tax and signed net | Scoped invoice ID, encounter, service code, specialty and reversed line. Check package components and partial refunds. |
| OP encounters | One registration, attendance or consultation; verify actual grain and encounter ID | Registered, attended and cancelled times; attendance, cancellation, revisit and no-show codes | Count eligible visits; any fee is a separate measure | Scoped encounter to pseudonymous patient, provider/specialty and zero or more bills. Identify unbilled visits. |
| IP admissions/discharges | One stay or event history; identify episode and event/version IDs | Admission, transfer, discharge and cancellation timestamps; stay/disposition status | Stay days and unit; charges derive from linked bills | Scoped episode to patient, ward movements, discharge, bills and originating ER event. Check overlapping stays. |
| ER admissions | One ER attendance or episode; verify encounter ID | Arrival, registration, discharge, IP conversion; disposition and cancellation | Count events; revenue via eligible billing | Scoped ER ID to patient, resulting IP episode and bills. Confirm conversion link and multiplicity. |
| Cashier collections | One receipt, tender line or reversal; identify both receipt and tender identities | Receipt, settlement, posting and reversal dates; posted/void/refunded status | Paid, returned, advance, currency, sign and tender split | Receipt to tenders and allocations, payer and collecting facility. Reconcile split tenders to receipt once. |
| Invoice-to-receipt allocations | One settlement applied to one invoice; verify allocation and reversal identity | Application, posting and reversal dates; applied/unapplied/reversed status | Allocated cash, TDS, credit/write-off components and outstanding balance basis | Receipt and invoice with tenant/entity keys. Profile many-to-many settlements, partial payments and unapplied balances. |
| Surgery records | One theatre case or procedure within case; request both IDs | Scheduled, actual start/end, completion and cancellation; performed status | Count cases/procedures; charges only through billing | Case to admission, procedure and operating facility. Separate multiple procedures from repeat operations. |
| MRI performed events | One performed examination or acquisition; request exam/accession and order-item keys | Order, performance, completion and cancellation; modality, repeat and completion codes | Eligible scan count; billed units and signed realized value via billing link | Exam to encounter, order item, service code and billed line or package allocation. Check add-ons and unbilled exams. |
| Daily bed census | One occupied-bed observation or facility/ward census per cutoff | Census date/time, reporting timezone and revision; submitted/final/missing status | Occupied beds or occupied bed-days with unit | Scoped ward/bed and cutoff to stay movements and capacity. Include carry-in stays and identify absent days. |
| Staffed bed capacity | One effective bed/ward interval or daily capacity snapshot | Effective start/end or snapshot date; staffed/open, blocked/closed and revision status | Count of available staffed beds or available bed-days | Scoped facility, ward/bed and effective date to census. Check overlaps, gaps and temporary closures. |

### Profiling evidence for each source

- [ ] Record DBA owner, exact object or extract reference, declared key, any tested composite, field mapping, code dictionary, date timezone and grant/extract evidence.
- [ ] For Oragadam September 2025 and September 2026 separately, record extraction revision, filter, row count, distinct keys, null/duplicate keys, event date range and days covered. Include carry-in balances/stays and changes effective before the period where required.
- [ ] Record status distributions, unmapped branches, null amounts/identifiers, sign conventions and orphan/multiple join matches. Compare counts and signed totals before and after joining. Use de-identified keys.
- [ ] Record each exception, owner, disposition, evidence reference, reviewer and approval date. Leave unmeasured counts empty. A legitimately empty period requires source-owner confirmation.
