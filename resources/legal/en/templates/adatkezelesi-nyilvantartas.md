# Record of processing activities (Article 30 GDPR)

{{legal.status_label}}: {{legal.updated_at}} · Version: {{legal.version}}

> A template for a business using {{service.name}} (the controller). The controller keeps the record in writing or electronically and makes it available to the supervisory authority on request. This template covers the data handled in {{service.name}}; add the processing you do outside the system (HR, payroll, CCTV, web shop and so on) and delete the rows that do not apply to you.

## 1. The controller

- Name: **{{controller.legal_name}}**
- Registered office: {{controller.address}}
- Tax number: {{controller.tax_number}}
- Contact for privacy matters: {{controller.contact_email}}, {{controller.contact_phone}}
- Data protection officer: [If one is required or appointed, give the name and contact details; if not, write: none appointed]
- Applicable rules: {{regime.name}}: {{regime.laws}}
- Supervisory authority: {{regime.authority}}

## 2. The processor

- **{{provider.legal_name}}** ({{service.name}}), registered office: {{provider.address}}, e-mail: {{provider.email}}. Subject of the processing: operating the point-of-sale, inventory, invoicing and related system under the Data Processing Agreement.
- Hosting: {{hosting.provider}}, {{hosting.location}}.

## 3. Processing activities

| Activity | Data subjects | Personal data | Purpose | Legal basis | Recipients | Retention |
|---|---|---|---|---|---|---|
| Customer register | Customers | Name, e-mail, telephone, address, tax number, note | The customer relationship, contact | Performance of a contract, legitimate interest | {{service.name}} (processor) | Until the relationship ends; anonymised on request |
| Invoicing and accounting | Buyers (on the invoice) | Name, address, tax number | Issuing invoices, tax and accounting duties | Legal obligation | {{service.name}}, accountant, tax authority | {{retention.years}} years {{retention.verification}} |
| Point of sale: sales and returns | Customers (where identified), cashiers | Customer reference, cashier identifier, purchase details | Sales, returns, daily closing | Legal obligation, performance of a contract | {{service.name}}, accountant | {{retention.years}} years {{retention.verification}} |
| E-mailed receipt (POS, if you use it) | Customers | E-mail address | Sending the receipt to the customer | Consent | {{service.name}} (processor), the mail delivery provider | Not stored with the sale; in a pending offline sync conflict for at most {{retention.receipt_email_days}} days |
| Purchasing | Contact persons of suppliers | Name, e-mail, telephone, address, tax number | Goods receipt, the supplier relationship | Performance of a contract, legitimate interest | {{service.name}}, accountant | Until the relationship ends; documents for {{retention.years}} years |
| User accounts | Staff, accountant | Name, e-mail, role, sign-in and action log | Access control, security | Performance of a contract, legitimate interest | {{service.name}} | Until the account ends; the log for {{retention.audit_days}} days |
| Newsletter, marketing (if you use it) | Subscribers | Name, e-mail | Sending offers | Consent | Your newsletter provider | Until the consent is withdrawn |
| Handling data subject requests | Requesters | Type, subject and deadline of the request (no values) | Fulfilling and proving the exercise of rights | Legal obligation | {{service.name}} (register) | Until the limitation period after fulfilment |

## 4. Transfers to third countries

{{regime.transfers}}

## 5. Erasure time limits

- Accounting documents are kept for {{retention.years}} years {{retention.verification}}
- When a workspace is deleted, personal data is erased or anonymised after a grace period of {{retention.deletion_grace_days}} days; accounting documents stay with restricted access until the statutory retention period ends.
- The export of the workspace data can be downloaded for {{retention.export_days}} days.
- Data subject requests are fulfilled {{regime.request_deadline}}; the deadline can be extended by {{regime.request_extension}}.

## 6. General description of the technical and organisational measures

- Encrypted connection (HTTPS), hashed password storage, two-factor authentication for owner accounts.
- Role-based permissions, data separated per workspace.
- Logging of access to personal data and of changes.
- Regular backups and restore checks.
- In case of a personal data breach, the supervisory authority is notified {{regime.breach}}.

## 7. Review

Update the record every year and whenever the processing changes materially. Last review: [date, person responsible].
