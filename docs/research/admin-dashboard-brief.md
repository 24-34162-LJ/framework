# Research Brief: What Should the AstraTrack Admin Dashboard Contain?

*Mode: quick research brief (deep-research, ARS). Prepared 2026-11-28. AI-assisted: sources were found and summarized with an AI research tool; every source below was located during this session, but full texts were not all read — see Limitations.*

## Research question

What components should the admin dashboard of a customs-brokerage / freight-forwarding shipment-tracking system contain, according to dashboard-design literature and logistics practice — and which of these does AstraTrack's current admin dashboard already have?

## 1. What a dashboard is (design basis)

- Few defines a dashboard as a visual display of the most important information needed to achieve objectives, arranged on a single screen so it can be **monitored at a glance** (as quoted in Sarikaya et al., 2019; UXmatters review of Few).
- Sarikaya et al. (2019, IEEE InfoVis/TVCG) studied 83 dashboards and describe them by design goal, level of interaction, and practice. Operational ("monitoring") dashboards show **current, updating data**; Nielsen Norman Group likewise separates monitoring dashboards, which update dynamic data, from static snapshots.
- **Implication:** an admin dashboard for live operations should (a) fit the key status on one screen, (b) refresh its data, and (c) let the user act (drill down / go to the record).

## 2. What logistics dashboards measure (KPIs)

| KPI | Definition | Source type |
|---|---|---|
| On-time delivery rate | delivered by promised date ÷ total delivered × 100 | Practitioner (Klipfolio; GoFreight) |
| Customs clearance time | arrival at port/airport → release for delivery; no universal benchmark | Practitioner (forwarder KPI guides) |
| Transit / lead time | average time from shipment to delivery | Practitioner (ShippingBo) |
| Exceptions / incidents | delayed, overdue, incident rate | Practitioner (ShippingBo; Cursa) |
| Financial | billed, collected, outstanding / cost per shipment | Practitioner (GoFreight 12-KPI framework) |

- Practitioner guidance recommends **filterable exception lists** (not only charts), a **trend by month with drill-down**, and clear metric definitions (Cursa; Klipfolio). These are vendor/practitioner sources, not peer-reviewed.

## 3. Real-time visibility

- Carton, Ben-Zvi & Ayata (2022, *Int. J. Services Technology and Management*): real-time cargo visibility was positively associated with supply-chain performance and customer satisfaction; ease of use drove adoption.
- Wycislak (2022, *LogForum*): real-time information is broadly seen as beneficial, **but** the cause-effect link to business performance can be ambiguous.
- **Implication:** real-time data is justified for operational monitoring, but claims of performance gains should be stated cautiously.

## 4. Records: archive, not delete

- A summary of Customs Administrative Order 2-2002 says importers and customs brokers must keep records for **three years** for post-entry audit (jur.ph summary; EY tax alert 2019). *Secondary sources — confirm the order's text.*
- The Data Privacy Act IRR (RA 10173, §19) says personal data must not be kept **longer than necessary** for its purpose, and not indefinitely.
- **Implication:** "archive instead of delete" fits customs audit needs, but the archive should have a **stated retention period** (e.g., ≥3 years for shipment records) rather than keeping personal data forever.

## 5. Comparison with the current AstraTrack admin dashboard

Based on `app/Http/Controllers/Admin/DashboardController.php` and `resources/views/admin/dashboard.blade.php`, plus Admin → Reports.

| Recommended component | AstraTrack now | Status |
|---|---|---|
| KPI cards at a glance | Total users, total shipments, ongoing transactions, outstanding amount | ✅ Have |
| Shipment status breakdown | Shipment Overview grouped by stage | ✅ Have |
| Transaction status breakdown | Pending / ongoing / completed | ✅ Have |
| Trend chart | Shipments created per month | ✅ Have |
| Exception list | "Needs Attention": ETA within 7 days, overdue delivery, free-storage ending | ✅ Have (strong fit) |
| Audit trail | Recent Activity table + Activity page | ✅ Have |
| Forecast | Shipment forecast panel | ✅ Have (beyond typical) |
| Filters / dynamic tables & charts | On Reports (date, client, status, search, no reload) — **not on the dashboard** | ⚠️ Partial |
| Real-time refresh | On Reports (15 s) — **dashboard is static until reload** | ⚠️ Partial |
| Archive instead of delete | Archive page + restore for shipments, users, documents | ✅ Have |
| On-time delivery rate | Not computed | ❌ Gap |
| Average customs clearance time | Not computed (status timeline data exists) | ❌ Gap |
| Average transit / processing time | Not computed | ❌ Gap |
| Collection rate (paid ÷ billed) | Amounts exist on Reports, no rate KPI | ❌ Gap |
| "Last updated" time on dashboard | Only on Reports | ❌ Gap |
| Archive retention period | Not defined | ❌ Gap |

## 6. Suggested additions (priority order)

1. Apply the Reports live refresh and date filter to the main dashboard.
2. Add KPIs: on-time delivery rate, average customs clearance time (arrival → released), collection rate.
3. Add a "last updated" stamp and make KPI cards click through to the filtered list.
4. Write a retention rule for archived records (e.g., keep 3+ years; review personal data after).

## Limitations

- Quick mode: few sources, most KPI sources are **vendor/practitioner**, not peer-reviewed.
- CAO 2-2002's three-year rule comes from secondary summaries; the original order was not read.
- Carton et al. and Wycislak were read through abstracts and summaries only.
- No user study with AstraTrack admins was done; suggestions are not validated with users.

## References

- Carton, F., Ben-Zvi, T., & Ayata, M. (2022). Real-time visibility technologies and supply chain performance: An empirical investigation. *International Journal of Services Technology and Management*. https://researchr.org/publication/CartonBA22/authors
- Cursa. (n.d.). *Analytics dashboards for logistics: KPIs, visual design, and decision cadences*. https://cursa.app/en/page/analytics-dashboards-for-logistics-kpis-visual-design-and-decision-cadences
- EY. (2019, February 13). *Philippine Customs imposes significant penalties for failure to keep import documents*. https://taxnews.ey.com/news/2019-0356-philippine-customs-imposes-significant-penalties-for-failure-to-keep-import-documents
- GoFreight. (2026). *Freight forwarder KPIs and BI dashboards 2026*. https://gofreight.com/blog/freight-forwarder-bi-kpis
- Jur.ph. (n.d.). *Record keeping post entry audit guidelines* (summary of CAO 2-2002). https://jur.ph/law/summary/record-keeping-post-entry-audit-guidelines
- Klipfolio. (n.d.). *On-time delivery rate*. https://www.klipfolio.com/kpis/supply-chain/order-tracking
- National Privacy Commission. (2016/2023). *Implementing Rules and Regulations of RA 10173*. https://privacy.gov.ph/wp-content/uploads/2023/06/IRR_RA-10173-as-amended.pdf
- Nielsen Norman Group. (n.d.). *Dashboards: Making charts and graphs easier to understand*. https://www.nngroup.com/articles/dashboards-preattentive/
- Sarikaya, A., Correll, M., Bartram, L., Tory, M., & Fisher, D. (2019). What do we talk about when we talk about dashboards? *IEEE Transactions on Visualization and Computer Graphics, 25*(1) (IEEE InfoVis 2018). https://www.tableau.com/research/publications/what-do-we-talk-about-when-we-talk-about-dashboards
- ShippingBo. (n.d.). *Logistics dashboard: Definition, KPIs and best practices*. https://www.shippingbo.com/en/supply-chain-en/logistics-dashboard-definition-kpis-and-best-practices/
- Wycislak, S. (2022). Real-time visibility as a catalyst for operational enhancements. *LogForum*. https://yadda.icm.edu.pl/baztech/element/bwmeta1.element.baztech-068f10f4-e193-400e-80b4-5adbca47ce4f/c/Wycislak_1_2022.pdf
