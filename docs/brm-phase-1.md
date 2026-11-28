# 206th Business Review Dashboard — Phase 1 review record

**Review date:** 27 November 2026. **Status:** repository source contracts and presentation checks prepared. Live source profiling, financial reconciliation and business sign-off are pending.

## Pilot reconciliation

Proposed pilot: Oragadam, 1–30 September 2026 and 1–30 September 2025. The deck contains a complete OP/IP revenue bridge for both months and a second September 2026 view with a different scope. Confirm reporting timezone, close date and entity before comparing to a ledger. Figures below are deck controls for review only.

| Deck control | Sep 2025 | Sep 2026 | Evidence and outstanding decision |
|---|---:|---:|---|
| OP volume | 893 | 1,124 | Slide 20 chart cache. Slide 19 reports 1,011 in September 2026. Determine registration, consultation or billed-visit scope. |
| OP revenue | 1,466,494 | 1,554,888 | Slide 20. Slide 19 reports 838,048, a difference of 716,840 in the displayed amounts. Confirm currency basis, date and inclusions. |
| IP volume | 37 | 52 | Slide 21. Slide 19 shows 52 specialty cases and 316 ER cases. Obtain conversion rules and case keys. |
| IP revenue | 2,198,683 | 2,746,513 | Slide 21. Slide 19's specialty subtotal is 2,752,055. Difference of 5,542. |
| Total trend revenue | 3,665,177 | 4,301,401 | Slide 22. OP plus IP reconciles exactly in both months. Slide 19 separately includes OHC, referral and ER. |
| ALOS / average census / occupancy / ARPOB | 2.5 / 2 / 28% / 39,839 | 1.8 / 3 / 38% / 45,970 | Slide 23. Obtain daily census, staffed capacity and unrounded discharge LOS and revenue numerators. Rounded averages cannot reconstruct bed-days. |

Slide 19's reported September gross total is 7,480,392. Its displayed ER+IP subtotal (3,463,348), OP (838,048), OHC (3,000,000) and referral (178,996) sum to that total. The displayed ER and specialty IP components sum to 3,463,348. These are internal presentation checks. The source actual, source revision, variance, explanation and approver for each pilot row remain open.

## Source contracts and proposed KPI dictionary

All local facts below use tenant_id and branch. Resolve branches within tenant and intersect branch and department assignments before aggregation. Apply the same scope to comparison periods and denominators. Group-only measures require sufficient visibility. The branch enum and seeder map deck Chrompet to local key `chromepet` and Oragadam to `oragadam`. Confirm external facility IDs with the HIMS owner. PPPL, Home Care, Irumbuliyur, Hiranandani, OHC and referral need Finance classification as entities, facilities or business lines and explicit parent/child rules.

| Reports / slides | Local inputs or missing source | Proposed calculation and decision owner |
|---|---|---|
| Minutes (4) | Meeting/action register with meeting number/date, centre, action, owner, due date, update and status. | Display approved records by meeting and centre. Secretariat to identify register. Slides 1–3 and 25 are presentation material. |
| Group and branch revenue (5, 6, 16, 17, 22, 29) | `bill_items.bill_date, bill_no, patient_type, amount, discount_amount, net_amount, status`; ledger entries by entity, posting date and adjustment class. | Finance to approve signed bill basis, discounts, returns, tax, packages, credit notes, posting date and eliminations. Sum eligible leaf entries once. Show the PPPL-inclusive group separately. Compute FY totals from April onward and monthly average over covered months. |
| Specialty revenue/volume, contribution and ranking (7–11, 19, 26–28) | Bill lines with treating specialty, department and service code; IP/ER encounters with admission identity, specialty and status; approved effective-dated specialty groups and targets. | Operations to select admitting/treating/procedure specialty and transfer attribution. Finance to select revenue basis and contribution denominator. Group by branch, month and specialty before ranking. Retain unmapped amounts. Recompute growth from period totals. |
| OP, IP, ER volumes and revenue (11–14, 16–17, 19–22) | `bill_items.visit_id, uhid, service_type, patient_type`; `ip_admissions` and `er_admissions` with `admission_no, admission_date, discharge_date, status, admission_type`; IP also has `admission_source`. Registration feed needed for unbilled OP. | Count eligible encounters within tenant and branch. Use visit, admission or discharge date according to cohort. Classify emergency/elective IP separately from ER activity. Operations to approve repeat visits, null IDs, cancellations and ER-to-IP transitions. Finance to match the corresponding bill population. |
| Surgery and IP pharmacy (15) | `surgeries.surgery_date, admission_no, surgery_code, surgery_start, surgery_end, status`; approved pharmacy bill codes and patient/entity attribution. | OT to define one completed case and multi-procedure counting. Pharmacy/Finance to define signed IP pharmacy value, returns, discharge medication and PPPL treatment. |
| MRI (18) | Billed proxy: `service_item_code, patient_type, quantity, net_amount, bill_date`. Performed measure needs radiology event ID, modality/code, performed date, completion status, patient/visit link and operating days. | Radiology to define scan vs patient vs billed unit, repeats and add-ons. Compute OP/IP units and values, daily average = units / eligible days, ARPP = revenue / approved count. A tariff list alone cannot establish either volume or realized revenue. |
| Bed KPIs (23) | `ip_admissions.actual_los, admission_date, discharge_date`, daily `mis_reports.occupancy, report_date, sources`, `branches.bed_count`; historical staffed-bed schedule and census source required. | Operations to approve census cutoff, same-day stays and closed beds. ALOS = eligible discharge stay-days / discharges. Census = occupied bed-days / covered days. Occupancy = occupied / available bed-days. ARPOB = eligible IP revenue / occupied bed-days. Finance to approve ARPOB revenue. |
| Receipts and AR (24) | `cashier_collections.collection_date, receipt_no, transaction_type, transaction_category, payer_type, payment_mode, paid_amount`; invoice-to-receipt allocations, TDS, ledger movements, opening balance and targets needed. | Finance to bridge opening AR + credit postings − settlements − credits/write-offs ± adjustments to closing AR. Calculate collections/opening AR, receipts/sales and target achievement separately. Use opening at 31 August and movements through 21 September for this report. |
| AOP and comparisons (5–6, 11, 17, 19, 24; trend growth cards) | Approved target by entity, report line, metric, month and version; close calendar and comparable periods. | Planning to approve day weighting and comparison window. Achievement = actual / applicable target. Growth = (current − baseline) / baseline. Multiply by 100 for percent display. Define zero denominator as unavailable. Preserve decimal INR and round once for display. |

### Import behavior that affects reconciliation

- The billing importer derives bill date from the bill/refund creation timestamp, can derive net from gross and discount, and normalizes blank and unrecognized statuses to Sale. Finance needs original status frequencies and the documented sign convention, since these distinctions may be lost after import.
- The dashboard OP calculation requires a UHID and falls back to it for a missing visit ID. Count missing visit IDs, repeated UHIDs and non-null visits with missing UHIDs before accepting that proxy.
- The IP importer maps discharge timestamps and accepts LOS headers including `actual_los_in_days`. Surgery imports can carry multiple procedure records for an admission. Neither admission number nor service code alone establishes a unique OT case.
- Cashier import accepts a refund/receipt number as the receipt identifier. Check repeated receipt numbers across split tenders before counting receipts or joining to invoices.
- `package_consumptions` records package consumption. Compare its bill numbers and service amounts with billed lines before including package activity in revenue.
- The per-file reimport path replaces a branch/date slice within a transaction. Current reporting facts alone cannot guarantee reproduction of an older published close. Obtain archived exports or ledger revisions for restatements.

## Source verification and reconciliation handoff

Read-only metadata probes returned error 2002 for the configured dashboard MySQL connection and 1524 for the HIMS connection (authentication plugin unavailable). The local SQLite file, opened read-only, lists only framework/authentication tables. No live HIMS table names, grants, row counts, duplicate rates or history coverage have been confirmed. Candidate Eloquent models for visits, diagnostics, allocations and outstanding invoices still require verification against operational views.

| Owner | Minimum evidence needed | Check to close |
|---|---|---|
| HIMS DBA / integration | Working SELECT-only connection or exported view definitions, facility and tenant keys, declared keys, date/status dictionaries and de-identified pilot extracts for billing, encounters, receipts and OT. Supply line/case IDs where available. | Record exact schema/view/column, type, grain and join cardinality. Measure duplicate keys, null IDs, unmapped categories, date coverage and orphaned joins by source, branch and month. Compare counts and sums before/after joins. |
| Finance / Planning | Closed Oragadam OP/IP schedules for both pilot months, September specialty and group bridges, approved AOP version/calendar, August revisions, credit subledger and TDS/receipt reconciliation through 21 September. | For each pilot row enter source actual, signed variance against the deck, scope/cutoff and explanation. Obtain approval for every difference or a corrected control. |
| Operations / bed management / OT | Encounter cohort rules, transfer and ER conversion keys, discharge LOS, daily census, staffed-bed history and case/procedure definitions. | Reconcile counts at encounter grain and recompute weighted ratios from their numerators and denominators. Distinguish an absent day from a verified zero. |
| Radiology / pharmacy | Approved MRI service code set, completed scan extracts, operating calendar, pharmacy product/service and entity mappings. | Tie eligible events to billed value without duplicating visits, procedures or package components. |
| BRM owner | Authoritative meeting register, publication cutoff by report and policy for restated periods. | Resolve slide 9 vs 7 volume totals, slides 29 vs 6 August revenue, slide 11 proration and the differing credit-collection populations on slide 24. |

Phase 1 closes when owners identify the sources, approve the definitions and sign the two-month pilot reconciliation. Phase 2 can then implement the agreed metrics in the existing Laravel services and BRM React page, with isolated test fixtures covering the approved calculations and access scopes.


## Closure decision — 27 November 2026

**Phase 1 remains open.** The closure package is ready for owner review. The workbook contains 50 Oragadam review rows for the two pilot months. Slides 19–23 supplied 34 numeric controls. The 16 remaining rows have no identified prior-period presentation figure. Workbook validation confirmed blank HIMS and Finance inputs, pending approvals and signed variance calculations.

| Gate | Status | Evidence needed for approval |
|---|---|---|
| Source definitions | Pending | DBA-confirmed objects or approved extract definitions, keys, fields, facility scope and owner-approved KPI rules |
| Live source profiling | Pending | Dated source or approved source-extract profiles for both pilot months with coverage, duplicate, missing-key and join checks signed by the source owner |
| Two-month financial reconciliation | Pending | Source and Finance figures, close references, explained variances and named approvals for both months |

Review materials: [source checklist](brm-closure/source-verification.md), [pilot workbook](brm-closure/oragadam-pilot.xlsx) and [six approval requests](brm-closure/approval-requests.md). The [Phase 2 proposal](brm-closure/phase-2-plan.md) is staged for a separate approval decision after the three gates close.
