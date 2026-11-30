# Billing signed quantity fix and isolated verification

30 November 2026. Implementation approved and verified in MySQL schema `mis_signed_qty_qa`. Deployment and production reprocessing are pending review.

## Implementation and test results

The deployed local connection reported MySQL 8.4.3 and `quantity int unsigned NOT NULL DEFAULT 1`. The table had zero rows, so its minimum, maximum and tenant/branch/day coverage were empty. It had no negative quantities. The primary key is id, with tenant/branch/date and reporting indexes and a tenant foreign key. Quantity is absent from the indexed columns. The importer continues to stamp tenant context and replace only the selected tenant, branch and day.

Forward migration `2026_11_30_000001_make_bill_item_quantity_signed.php` changes the column to signed INT with its existing default and nullability. The forward guard checks for values above signed INT maximum. Rollback checks all physical records for negative values, including archived rows. Pause import writers during a deployment or rollback window. The isolated schema was provisioned with forward migrations and the column definition was verified. No production migration or import ran.

BillItemImport preserves the quantity token before spreadsheet coercion and uses the existing Quantity/Qty lookup. This export encodes every whole quantity with zero fractional digits (such as `-1.0`). The importer accepts that representation and rejects nonzero fractions, malformed tokens, blanks in a present quantity column and values outside signed INT, with a logical CSV row number. The existing upload feature fixture omits the quantity heading, so the importer retains the historical default 1 for an absent heading. No supported billing contract requiring fractional quantities was identified in the repository. HIMS should confirm scope before any broader rollout.

| Isolated replay | Input | Accepted/inserted | Rejected/skipped | Stored after run |
|---|---:|---:|---:|---:|
| First sample copy import | 2,541 | 2,541 | 0 | 2,541 |
| Same file, same tenant, branch and day | 2,541 | 2,541 | 0 | 2,541 |

The first run replaced three synthetic rows in the test slice. Replay replaced 2,541 rows with 2,541 rows. The prior source profile found zero exact repeated rows and the importer preserved repeated bill numbers as separate lines. Both runs contained 85 negative rows. Stored totals matched source controls exactly: quantity 4,702, amount INR 3,649,294.34, discount INR 10,790.00 and net INR 3,638,504.34. Sample copy and fixture writes were rolled back or cleaned up after testing.

Synthetic checks passed for Quantity alias handling, positive/negative/zero quantities, repeated bill number, a negative partial refund, discount/net and preserving the existing slice after malformed, fractional, blank and both out-of-range values. A negative Sale remained a Sale. Other tenant and branch rows survived replay. Rollback refused while signed negative data existed. The MIS repository reported net sales of INR 60.00 for a discounted sale net of INR 90.00 and a refund of INR −30.00. The refund display separately returned INR 30.00. These were targeted isolated checks, not the default RefreshDatabase suite. Browser revenue and outstanding flows were inspected in code where relevant, not tested end-to-end with this sample.

## Business evidence

All 2,541 rows in the supplied billing export have whole quantities. Observed range is −5 to 100, with no zero quantities. Status and Finance Status show the following relationships. Amounts are signed source values in INR.

| Source status / finance status | Rows | Quantity | Amount | Discount | Net |
|---|---:|---:|---:|---:|---:|
| Sale, all finance statuses | 2,456 | 4,820 | 3,683,476.31 | 10,790.00 | 3,672,686.31 |
| Refund / OP Partial Refund | 5 | −5 | −5,850.00 | 0.00 | −5,850.00 |
| Refund / OP Cancelled | 9 | −9 | −6,400.00 | 0.00 | −6,400.00 |
| Refund / New | 71 | −104 | −21,931.97 | 0.00 | −21,931.97 |
| Total | 2,541 | 4,702 | 3,649,294.34 | 10,790.00 | 3,638,504.34 |

The negative quantities represent reversed billed units on lines explicitly marked Refund in this export. The source evidence supports preserving the signs. The export cannot prove whether a given posting also represents a physical return, a billing correction or an independent accounting credit note. Finance Status is a separate field and nine OP Cancelled finance labels still carry transaction Status Refund. Require Finance/HIMS confirmation before extending the interpretation to other exports. Use explicit status for classification and never infer transaction type from quantity.

## Original schema and design decision

The fact migration defines `bill_items.quantity` as unsigned INT, non-null with default 1. BillItem permits assignment of quantity. BillItemImport computes a quantity alias lookup, then bypasses it and casts the raw quantity field to int with a default of 1. The multipart FormRequests validate the file envelope and selected day. They do not validate each quantity token. The existing audit reproduced MySQL error 1264 with zero inserted records.

Implemented column definition:

```php
Schema::table('bill_items', function (Blueprint $table): void {
    $table->integer('quantity')->default(1)->change();
});
```

Keep scale zero if Finance/HIMS confirms whole units across supported extracts. Signed INT changes the positive ceiling from 4,294,967,295 to 2,147,483,647. Check current maximum and column attributes on the deployment target with read-only metadata and aggregate queries before scheduling. The original schema does not use quantity as a foreign key or an index key. Confirm actual indexes, constraints and foreign keys before and after migration, including tenant ownership, and establish DDL lock duration on the deployed MySQL version. Guard rollback against negative stored values and fail explicitly rather than converting them. If fractional units are valid, agree decimal precision and scale and trace downstream casts before choosing the type.

Use the existing heading lookup and validate the original quantity token as a whole number within the signed range before converting. Preserve positive, negative and zero values. Flag blanks, malformed values and fractions with a source record number. Confirm whether any legacy template is allowed to omit quantity before changing the default. Preserve the submitted amount, discount, net and status rules. Keep production tenant/branch ownership derived from the authenticated scope and selected route. Keep same-day replacements transactional and preserve repeated bill numbers across legitimate lines.

## Calculation impact

- MIS sales sum net amount for Sale and Refund. Signed refunds already reduce revenue. The separate refund report sums absolute refund net as a display magnitude. Subtracting that magnitude again from signed sales would double-count it. Analytics paths that sum raw net should be checked for status filters independently.
- BRM VerifiedLocalExtract supports a signed money basis and a positive-magnitude refund basis. For this sample, signed amount and net already include the reversal. The credit-note metric belongs to the outstanding balance bridge. The billing import does not establish an invoice or credit-note link. Finance must reconcile overlap before the same adjustment is recognized in more than one bridge.
- MIS MRI sums quantity as stored. With signed data it reports net billed units for qualifying lines. It does not establish scans performed.
- BRM MRI currently negates Refund quantity unconditionally. For a stored −1 this yields +1 and overstates net units by two relative to the source. Before publishing, propose a separately approved quantity-basis rule: sum signed units as supplied for a signed contract and normalize refund magnitudes once for a documented magnitude contract. Test both. Money and quantity conventions can differ.
- MIS OP volume sums consultation-line quantities even though its comment refers to distinct UHID. Signed reversals can reduce that count. BRM billed OP visits separately deduplicate Sale visit IDs. Confirm whether MIS should display net consultation units or encounter volume before changing its definition.

## Cashier exception investigation

The cashier header has 56 fields. With the header counted as record 1, all 28 malformed logical records are consecutive at **316–343**. Every one contains only **two fields**, leaving positional receipt and paid-amount columns absent. CashierCollectionImport defaults missing amount to zero and missing receipt to empty, then skips this combination. This explains the observed 28 skips at code level. Existing logs do not provide per-row attribution. Exact-repeat pairs (repeat → first) are **331 → 319, 332 → 320, 333 → 321 and 340 → 337**. All four occur inside the malformed tail. These records lack the full transaction and tender fields needed to classify them as split payments or duplicate transactions. Confirm the export footer/continuation format and source receipt grain with HIMS.

For review, add a tenant/branch-scoped import batch and per-record outcomes. Capture logical record number, source line range when available, field count, validation code and message, status, and an authorized reference to original values. Preserve source bytes in restricted storage with a retention policy and role-scoped retrieval. Mask identifiers in ordinary logs and reports. Flag repeat pairs without deleting or discarding either record. Record rejected versus pending review separately, reconcile accepted/rejected/held counts, and require explicit resolution before a malformed batch replaces current data.

## Remaining publication checks

Cashier validation, MRI and OP KPI definitions, and outstanding calculations are outside the approved implementation. Resolve the documented MRI refund sign issue before publishing signed MRI units. Finance approval and dashboard-level reconciliation are still required for approved BRM publication and credit-adjustment controls.
