# Competitive feature review

Reviewed on September 10, 2026, using the supplied CliniVexa source and the official public product pages below. This is a focused feature comparison, not a hands-on audit of competitors. Availability can depend on their plan or market.

## What the supplied project already supports

CliniVexa contains appointment scheduling, professional working hours and location assignments, rooms, online booking, patient rescheduling/cancellation links, appointment emails and a queued email processor. Its patient tools include clinical notes, medical history, photos, intake forms, contracts, signed documents and a private patient portal. Business tools include sales, recorded payments, refunds, packages, financial summaries, multiple locations, clinic subscription billing, permissions and audit history.

Version 8 improves how people reach and use these capabilities. It adds real appointment filtering, safer permission boundaries, clearer status updates and consistent navigation instead of presenting new screens for functionality that does not exist.

## Focused comparison and next priorities

| Area | CliniVexa after this update | What remains to develop or validate |
| --- | --- | --- |
| Scheduling and online booking | Existing booking and schedule workflows; new role-safe search and filters | Rich resource/time-grid calendar, drag-and-drop rescheduling with conflict handling, recurring appointment series |
| Patient relationships | Patient records, clinical notes, forms, portal, packages and waitlist | Lead pipeline, segmentation, campaign consent preferences and measured retention workflows |
| Automated communications | Existing appointment and transactional email workflows | SMS/WhatsApp provider integration, delivery-state reporting and opt-in/opt-out handling |
| Clinical tools | Medical profiles, consultations, photos and consent/signing flows | Treatment annotations, before/after comparison tools and specialty-specific templates |
| Stock and product traceability | No complete inventory module found in the supplied app | Product catalog, stock movements, treatment consumption, batch/expiry tracking, supplier purchasing and low-stock notifications |
| Checkout and payments | Existing invoices, recorded payments and refunds; corrected overview balance | Current patient-facing pages explicitly direct payment to the clinic. End-to-end patient card checkout/deposits are not enabled by this redesign. They need a dedicated integration and reconciliation workflow. |
| Reports | Existing financial summaries and operational counts | A complete reporting layer, export permissions, retention/no-show cohorts, provider utilization and location comparisons |
| Team management | Existing staff accounts, permissions, availability and locations | Commission calculation, payroll exports and configurable incentives |
| Growth and distribution | Public website and clinic booking URLs | Marketplace distribution, gift-card sales, loyalty programs and campaign integrations |

Flowww’s official clinic page advertises scheduling, clinical records, consents, product traceability, marketing, CRM and KPIs. Its patient-file description includes photo annotations. These informed the clinical, stock and CRM gaps above. [Flowww clinic software](https://www.flowww.com/aesthetic-medicine/software-aesthetic-medicine-clinic)

Fresha’s public feature catalog is a useful benchmark for booking, point of sale, payments, client management, inventory, team management and reporting. It informed the operational areas to examine next. [Fresha feature catalog](https://www.fresha.com/for-business/features)

## Recommended order

1. Validate this release on the real hosting environment with owner, receptionist, professional and accounting roles.
2. Build and test patient checkout/deposits as a complete payment workflow, with cancellation/refund rules and reconciliation.
3. Add inventory and batch/expiry tracking with treatment-level consumption.
4. Add CRM and communication campaigns with explicit consent preferences and delivery reporting.
5. Expand calendar interactions and reporting from verified workflow needs.

These are roadmap items, not features claimed as shipped. The source review does not establish that CliniVexa has feature parity with Flowww or Fresha, or that either product is better overall. The update concentrates on the requested redesign and the concrete defects and workflow improvements documented in the release notes.
