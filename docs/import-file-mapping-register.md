# Import file mapping register

Follow-up: Quantity has whole-unit precision in the supplied bill export (−5 through 100). The current unsigned target rejects valid source negatives. Cashier records 316–343 are two-field records against a 56-field header. See [the proposed validation and migration](billing-signed-quantity-fix-report.md).

Exact supplied headers are listed in file order. Blank means an empty token on width-conforming records. Cashier blank counts exclude 28 width anomalies. Mappings reflect importer code, so a listed target does not establish that a row persisted. CSVs have no worksheets.

## formatted_bill_item_wise_detail_report_1796012305206.csv

| Source column | Database table | Database column | Transformation and validation | Blanks |
|---|---|---|---|---:|
| Finance Status | — | — | No persisted mapping | 0 |
| Bill Month/Year | — | — | No persisted mapping | 0 |
| Bill Date Time | — | — | No persisted mapping | 0 |
| Bill No. | bill_items | bill_no | Heading lookup and text handling | 0 |
| Status | bill_items | status | Importer normalization | 0 |
| Addendum | — | — | No persisted mapping | 0 |
| Refund Receipt No. | — | — | No persisted mapping | 2330 |
| Payment Settlement Receipt Number | — | — | No persisted mapping | 2541 |
| UHID | bill_items | uhid / patient_id | Heading lookup and text handling | 0 |
| Patient Name | bill_items | patient_name | Heading lookup and text handling | 0 |
| Visit Id/AdmissionId | bill_items | visit_id | Heading lookup and text handling | 0 |
| Age | bill_items | age | Heading lookup and text handling | 0 |
| Gender | bill_items | gender | Heading lookup and text handling | 0 |
| Ward | bill_items | ward | Heading lookup and text handling | 406 |
| Bed | bill_items | bed | Heading lookup and text handling | 406 |
| Patient Type | bill_items | patient_type | Importer normalization | 0 |
| Service Type | bill_items | service_type | Heading lookup and text handling | 0 |
| Department | bill_items | treating_department (fallback) | Heading lookup and text handling | 1671 |
| Sub-Department | bill_items | sub_department (normalized-heading dependent) | Heading lookup and text handling | 1671 |
| Service Item Code | bill_items | service_item_code | Heading lookup and text handling | 229 |
| Service Item Name | bill_items | service_item_name | Heading lookup and text handling | 0 |
| Payer Payment Mode | — | — | No persisted mapping | 0 |
| Invoice Type | — | — | No persisted mapping | 0 |
| Payer Type | bill_items | payer_type | Importer normalization | 0 |
| Payer Name | bill_items | payer_name | Heading lookup and text handling | 0 |
| Order Date/Time | — | — | No persisted mapping | 0 |
| Treating Doctor/Team | bill_items | treating_doctor | Heading lookup and text handling | 0 |
| Treating Doctor Code | — | — | No persisted mapping | 1232 |
| Treating Department | bill_items | treating_department | Heading lookup and text handling | 0 |
| Admitting Doctor/Team | — | — | No persisted mapping | 406 |
| Admitting Doctor Code | — | — | No persisted mapping | 1463 |
| Admitting Department | — | — | No persisted mapping | 406 |
| Amount | bill_items | amount | Numeric cast and database type constraints | 0 |
| Discount Amount | bill_items | discount_amount | Numeric cast and database type constraints | 0 |
| Net Amount | bill_items | net_amount | Numeric cast and database type constraints | 0 |
| HSN Code | — | — | No persisted mapping | 896 |
| CGST % | — | — | No persisted mapping | 0 |
| SGST % | — | — | No persisted mapping | 0 |
| IGST % | — | — | No persisted mapping | 0 |
| CGST Amount | — | — | No persisted mapping | 0 |
| SGST Amount | — | — | No persisted mapping | 0 |
| IGST Amount | — | — | No persisted mapping | 0 |
| Vat Percent | — | — | No persisted mapping | 0 |
| Vat Amount | — | — | No persisted mapping | 0 |
| Taxable Amount | — | — | No persisted mapping | 0 |
| Tax Amount | — | — | No persisted mapping | 0 |
| Bill Created By | — | — | No persisted mapping | 0 |
| Price | — | — | No persisted mapping | 0 |
| Quantity | bill_items | quantity | Numeric cast and database type constraints | 0 |
| Double Order | — | — | No persisted mapping | 2541 |
| Remark | — | — | No persisted mapping | 2187 |
| Billing Category | bill_items | billing_category | Heading lookup and text handling | 0 |
| Perform By | — | — | No persisted mapping | 1894 |
| Perform By Code | — | — | No persisted mapping | 2334 |
| Stage | — | — | No persisted mapping | 0 |
| Referral Type | — | — | No persisted mapping | 64 |
| Refer Name | — | — | No persisted mapping | 101 |
| Consultation Type | — | — | No persisted mapping | 2353 |
| Order No. | — | — | No persisted mapping | 0 |
| Settlement Payment Modes | bill_items | payment_mode | Heading lookup and text handling | 521 |
| Refund Payment Modes | — | — | No persisted mapping | 2331 |
| Location | — | — | No persisted mapping | 0 |
| Payer Group | bill_items | payer_group | Heading lookup and text handling | 1175 |
| Payer Sub Group | — | — | No persisted mapping | 2541 |
| Scheme Name | — | — | No persisted mapping | 2541 |
| Scheme Type | — | — | No persisted mapping | 2541 |
| Appointment Reason | — | — | No persisted mapping | 2541 |
| Corporate Name | bill_items | corporate_name | Heading lookup and text handling | 2541 |
| Treating Sub Department | bill_items | treating_sub_department | Heading lookup and text handling | 0 |
| Admitting Sub Department | — | — | No persisted mapping | 406 |
| Created By | — | — | No persisted mapping | 0 |
| Is Miscelleaneous | — | — | No persisted mapping | 0 |
| Bill / Refund Creation Date Time | bill_items | bill_date | Parse to date with selected-day check or fallback | 0 |
| Modified By Name | — | — | No persisted mapping | 0 |
| Modified Date Time | — | — | No persisted mapping | 0 |
| Telecom | — | — | No persisted mapping | 0 |
| Primary Email Address | — | — | No persisted mapping | 2470 |
| Secondary Email Address | — | — | No persisted mapping | 2541 |
| User ID | — | — | No persisted mapping | 0 |
| UEPR | — | — | No persisted mapping | 392 |
| Manufacturer | — | — | No persisted mapping | 1155 |
| Service Priority | — | — | No persisted mapping | 16 |
| Service Request Id | — | — | No persisted mapping | 242 |
| Walk In | — | — | No persisted mapping | 0 |
| Order By | — | — | No persisted mapping | 72 |
| Order By Department | — | — | No persisted mapping | 72 |
| Order By Sub Department | — | — | No persisted mapping | 72 |
| Order By Speciality | — | — | No persisted mapping | 72 |
| Address Details | — | — | No persisted mapping | 0 |
| City | — | — | No persisted mapping | 0 |
| State | — | — | No persisted mapping | 0 |
| Pincode | — | — | No persisted mapping | 0 |
| Country | — | — | No persisted mapping | 0 |
| Employee Id | — | — | No persisted mapping | 2541 |
| Employee Name | — | — | No persisted mapping | 2541 |
| Employee Relation | — | — | No persisted mapping | 2541 |
| Employee Designation | — | — | No persisted mapping | 2541 |
| Chargeable Service | — | — | No persisted mapping | 0 |
| Referral Comment | — | — | No persisted mapping | 492 |
| Store Name | — | — | No persisted mapping | 896 |
| Unit Markup Price | — | — | No persisted mapping | 392 |
| Unit Markup Price Value | — | — | No persisted mapping | 392 |
| Lead Source | — | — | No persisted mapping | 42 |
| Lead Source Name | — | — | No persisted mapping | 266 |
| Lead Source Comment | — | — | No persisted mapping | 546 |
| Item Type | — | — | No persisted mapping | 896 |
| Standard Codes | — | — | No persisted mapping | 2541 |
| Tariff Name | — | — | No persisted mapping | 0 |
| Code | — | — | No persisted mapping | 2541 |
| Edit Price Remark | — | — | No persisted mapping | 2526 |
| Booking Source | — | — | No persisted mapping | 71 |
| IPD Cancel Bill No | — | — | No persisted mapping | 2541 |
| Item Category | — | — | No persisted mapping | 896 |
| Item Sub-Category | — | — | No persisted mapping | 897 |
| Value Impact(%) | — | — | No persisted mapping | 2541 |
| Impact Value | — | — | No persisted mapping | 0 |
| Edit Price | — | — | No persisted mapping | 0 |
| Insurance Company Name | — | — | No persisted mapping | 2541 |
| SAC Code | — | — | No persisted mapping | 2541 |
| Admission Date Time | — | — | No persisted mapping | 406 |
| Discharge Date Time | — | — | No persisted mapping | 406 |
| Nationality | — | — | No persisted mapping | 0 |
| Treating Doctor Speciality | bill_items | treating_doctor_speciality | Heading lookup and text handling | 0 |
| Admitting Doctor Speciality | — | — | No persisted mapping | 406 |
| Perform By Department | — | — | No persisted mapping | 2043 |
| Perform By Speciality | — | — | No persisted mapping | 2043 |
| Is Outsourced | — | — | No persisted mapping | 0 |
| Accession No. | — | — | No persisted mapping | 2284 |
| Tray Code | — | — | No persisted mapping | 2541 |
| Outsource Center Name | — | — | No persisted mapping | 2538 |
| Registration Date and Time | — | — | No persisted mapping | 0 |
| Non Payer Payable | — | — | No persisted mapping | 0 |
| Payer Amount | — | — | No persisted mapping | 0 |
| Patient Amount | — | — | No persisted mapping | 0 |
| Billing Service Codes | — | — | No persisted mapping | 2541 |
| Insurance Group Name | — | — | No persisted mapping | 2541 |
| Insurance Group Code | — | — | No persisted mapping | 2541 |
| Ordered Qty | — | — | No persisted mapping | 406 |
| Ordered Item Name | — | — | No persisted mapping | 982 |
| Ordered Item Code | — | — | No persisted mapping | 982 |
| Batch | — | — | No persisted mapping | 896 |
| Purchase Rate | — | — | No persisted mapping | 392 |
| Billing Type | — | — | No persisted mapping | 0 |
| Care Plan Item Amount | — | — | No persisted mapping | 2541 |
| Facility Type | — | — | No persisted mapping | 0 |
| Facility Region | — | — | No persisted mapping | 2541 |
| Facility Code | — | — | No persisted mapping | 2541 |
| Tag | — | — | No persisted mapping | 2505 |
| (unnamed trailing field) | — | — | No persisted mapping | 2541 |

## formatted_cashier_collection_detail_1796012337331.csv

| Source column | Database table | Database column | Transformation and validation | Blanks |
|---|---|---|---|---:|
| User Name/Login ID | — | — | No direct target. Tender columns can inform payment-mode fallback. | 0 |
| User Department | cashier_collections | user_department | Heading lookup and text handling | 8 |
| User Sub Department | — | — | No direct target. Tender columns can inform payment-mode fallback. | 8 |
| UHID | cashier_collections | uhid | Heading lookup and text handling | 0 |
| Patient Name | cashier_collections | patient_name | Heading lookup and text handling | 0 |
| Visit Id | cashier_collections | visit_id | Heading lookup and text handling | 3 |
| Transaction Type | cashier_collections | transaction_type | Heading lookup and text handling | 0 |
| Transaction Category | cashier_collections | transaction_category | Heading lookup and text handling | 0 |
| Refund No / Receipt No | cashier_collections | receipt_no | Heading lookup and text handling | 0 |
| Receipt/Refund Date Time | cashier_collections | collection_date | Parse to date with selected-day check or fallback | 0 |
| Settlement Date | — | — | No direct target. Tender columns can inform payment-mode fallback. | 304 |
| Against Transaction No | — | — | No direct target. Tender columns can inform payment-mode fallback. | 0 |
| Patient Type | cashier_collections | patient_type | Importer normalization | 0 |
| AR | — | — | No direct target. Tender columns can inform payment-mode fallback. | 0 |
| Paid Amount | cashier_collections | paid_amount | Numeric cast and database type constraints | 0 |
| Payment Type Receipt No | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Payment Mode | cashier_collections | payment_mode | Heading lookup and text handling | 0 |
| Paid Through | — | — | No direct target. Tender columns can inform payment-mode fallback. | 293 |
| Transaction No | — | — | No direct target. Tender columns can inform payment-mode fallback. | 92 |
| Currency Exchange Remark | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Payment Method | — | — | No direct target. Tender columns can inform payment-mode fallback. | 298 |
| Payment Identifier | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Payment Bank Name | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Payment Card Type | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Approval Code | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Payer Type | cashier_collections | payer_type | Importer normalization | 0 |
| Payer | cashier_collections | payer_name | Heading lookup and text handling | 0 |
| Company Name | — | — | No direct target. Tender columns can inform payment-mode fallback. | 0 |
| Scroll No. | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Treating Doctor | — | — | No direct target. Tender columns can inform payment-mode fallback. | 3 |
| Treating Department | — | — | No direct target. Tender columns can inform payment-mode fallback. | 3 |
| Security Deposit | — | — | No direct target. Tender columns can inform payment-mode fallback. | 0 |
| Bhim | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Cash | — | — | No direct target. Tender columns can inform payment-mode fallback. | 220 |
| Cheque | — | — | No direct target. Tender columns can inform payment-mode fallback. | 313 |
| Corporate | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Credit Card | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| DD | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Debit Card | — | — | No direct target. Tender columns can inform payment-mode fallback. | 302 |
| Delhivery | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Google Pay | — | — | No direct target. Tender columns can inform payment-mode fallback. | 304 |
| IMPS | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Insurance | — | — | No direct target. Tender columns can inform payment-mode fallback. | 312 |
| M-Swipe | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| MPaisa | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| NEFT | — | — | No direct target. Tender columns can inform payment-mode fallback. | 302 |
| PAYTM | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Phone Pay | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Pine Lab | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| POS | — | — | No direct target. Tender columns can inform payment-mode fallback. | 128 |
| Prepaid card | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| Razorpay | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| RTGS | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| TPA | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| UPI | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |
| (unnamed trailing field) | — | — | No direct target. Tender columns can inform payment-mode fallback. | 314 |

## formatted_package_consumption_detail_report_1796012372537.csv

| Source column | Database table | Database column | Transformation and validation | Blanks |
|---|---|---|---|---:|
| Facility Name | — | — | No persisted mapping | 0 |
| Bill No | package_consumptions | bill_no | Heading lookup and text handling | 0 |
| Bill Date Time | package_consumptions | consumption_date | Parse to date with selected-day check or fallback | 0 |
| Payer Name | package_consumptions | payer_name | Heading lookup and text handling | 0 |
| Payer Type | package_consumptions | payer_type | Importer normalization | 0 |
| Patient Type | package_consumptions | patient_type | Importer normalization | 0 |
| UHID | package_consumptions | uhid | Heading lookup and text handling | 0 |
| Patient Name | package_consumptions | patient_name | Heading lookup and text handling | 0 |
| Patient Age | — | — | No persisted mapping | 0 |
| Patient Gender | — | — | No persisted mapping | 0 |
| Visit Id | — | — | No persisted mapping | 0 |
| Package Type | package_consumptions | package_type | Heading lookup and text handling | 0 |
| Package Sub Type | package_consumptions | package_sub_type | Heading lookup and text handling | 0 |
| Department | package_consumptions | department | Heading lookup and text handling | 509 |
| Sub-Department | package_consumptions | sub_department (normalized-heading dependent) | Heading lookup and text handling | 509 |
| Billing Category | package_consumptions | billing_category | Heading lookup and text handling | 0 |
| Package Name | package_consumptions | package_name | Heading lookup and text handling | 0 |
| Package Codes | package_consumptions | package_codes | Heading lookup and text handling | 68 |
| Package Amount | — | — | Read but not persisted | 0 |
| Package Service Type | package_consumptions | package_service_type (pharmacy filter) | Heading lookup and text handling | 0 |
| Package Service Item | package_consumptions | package_service_item | Heading lookup and text handling | 0 |
| Quantity | — | — | No persisted mapping | 0 |
| Service Item Amount | package_consumptions | amount / service_item_amount | Numeric cast and database type constraints | 0 |
| Package Service Item Status | — | — | No persisted mapping | 0 |
| Order Date/Time | package_consumptions | consumption_date (fallback) | Parse to date with selected-day check or fallback | 0 |
| Included By | — | — | No persisted mapping | 0 |
| Order By | package_consumptions | order_by | Heading lookup and text handling | 7 |
| Manual Inclusion | — | — | No persisted mapping | 0 |
| Employee Id | — | — | No persisted mapping | 509 |
| Employee Relation | — | — | No persisted mapping | 509 |
| Corporate Name | — | — | No persisted mapping | 509 |
| User Name/Login ID | — | — | No persisted mapping | 0 |
| Edit Price Remark | — | — | No persisted mapping | 509 |
| Service Date | — | — | No persisted mapping | 0 |
| Appointment Reason | — | — | No persisted mapping | 509 |
| Package Item Cost | — | — | No persisted mapping | 0 |
| Store Name | — | — | No persisted mapping | 0 |
| Batch No. | — | — | No persisted mapping | 0 |
| Tag | — | — | No persisted mapping | 509 |
| (unnamed trailing field) | — | — | No persisted mapping | 509 |

## Other supported feeds

| Type | Import class and table | Code-level mapping and constraints |
|---|---|---|
| IP | IpAdmissionImport → ip_admissions | Admission identifiers and timestamps → admission_no, admission_date and discharge_date. LOS, admitting and treating department, status and admission type/source are encounter attributes. Actual source headers and values require an approved IP sample. |
| ER | ErAdmissionImport → er_admissions | Admission identifiers and timestamps → admission_no, admission_date and discharge_date. Treating department, admission type, status and visit attributes support ER reporting. Actual source headers require an approved ER sample. |
| Surgery | SurgeryImport → surgeries | Admission number, surgery code, procedure attributes, start/end and booking dates, performing surgeon and status. Case and procedure grain need separate validation. Actual source headers require an approved surgery sample. |

All six write a route-selected branch and trusted tenant context. The fact schema has tenant foreign keys. Facility Code, Facility Name and Location are not used to resolve or validate branch. Patient, receipt and bill references are operational strings, and this path does not establish normalized encounter or invoice relationships.

Billing reads the creation timestamp rather than Bill Date Time. Finance Status and tax columns are not persisted by this importer. Insurance Company Name differs from the explicit insurance_company lookup. Cashier retains the transaction type text, but individual tender amounts, settlement dates and allocation identifiers have no separate persisted columns. Package Quantity, Visit Id, Service Date, Package Amount and Package Service Item Status have no persisted mapping. No column should be added to a financial measure until its business meaning, sign, grain and inclusion rule are approved.
