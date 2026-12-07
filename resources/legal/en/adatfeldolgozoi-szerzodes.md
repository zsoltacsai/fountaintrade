# Data Processing Agreement

{{legal.status_label}}: {{legal.updated_at}} · Version: {{legal.version}}

## 1. The parties

**Controller (Customer):** the business or sole trader subscribed to the {{service.name}} service: {{customer.legal_name}}, registered office: {{customer.address}}, tax number: {{customer.tax_number}}, contact e-mail: {{customer.contact_email}} (as entered at registration).

**Processor (Provider):** {{provider.legal_name}}, registered office: {{provider.address}}, tax number: {{provider.tax_number}}, e-mail: {{provider.email}}.

## 2. Formation and background

2.1. This agreement forms part of the agreement between the Customer and the Provider on the use of {{service.name}} (the "Main Agreement"), is concluded by accepting it, and constitutes a data processing agreement within the meaning of Article 28 GDPR.

2.2. The Customer is the controller and the Provider is the processor of the personal data processed in the Service. The Customer is responsible for having a lawful basis for the processing and for informing data subjects appropriately.

2.3. Terms have the meaning given in the GDPR.

## 3. Subject matter, duration, nature and purpose

3.1. **Subject matter:** storing, organising, amending, retrieving, displaying, exporting, backing up and deleting the personal data the Customer enters into the Service.

3.2. **Duration:** the term of the Main Agreement and the deletion period under section 12.

3.3. **Nature:** automated processing in a cloud system, with human intervention only on the Customer's instruction or for troubleshooting.

3.4. **Purpose:** providing the service the Customer subscribed to (point of sale, inventory, invoicing, web shop sync and the other functions of the plan).

## 4. Data subjects and categories of personal data

4.1. **Data subjects:** the Customer's customers, staff and contacts, and other persons the Customer enters into the system.

4.2. **Data categories:** name, address, e-mail address, phone number, purchase history, loyalty points, invoicing data, staff role and sign-in log. The Customer must not enter special categories of data (Article 9 GDPR) unless it is entitled to do so by law and with the necessary safeguards.

## 5. The Provider's obligations

5.1. The Provider processes personal data only on the Customer's documented instructions and for the purpose of performing the Main Agreement. If the law requires the Provider to process the data otherwise, it informs the Customer beforehand, unless the law prohibits this.

5.2. The Provider notifies the Customer of a personal data breach without undue delay and in any case within 48 hours, stating the nature of the breach, the categories and number of data and data subjects concerned, the likely consequences and the measures taken.

5.3. The Provider assists the Customer, with the technical means available, in answering data subject requests (access, rectification, erasure, restriction, portability, objection).

5.4. The Provider assists the Customer, to a reasonable extent and in line with the nature of the Service, in meeting its obligations under Articles 32 to 36 GDPR (security, data protection impact assessment, prior consultation).

5.5. The Provider ends the processing when the Main Agreement ends and acts as set out in section 12.

## 6. Confidentiality

6.1. The Provider binds all staff and agents with access to personal data to confidentiality and limits access to what is needed for their task.

6.2. The confidentiality obligation continues after the relationship ends.

## 7. Security

7.1. The Provider applies technical and organisational measures appropriate under Article 32 GDPR, in particular: encrypted transmission, password hashing, role-based access, separation of data per tenant, logging, regular backups and restore tests, vulnerability management, and separation of development and production environments.

7.2. The Provider reviews the measures regularly as risks change.

## 8. Sub-processors

8.1. The Customer gives the Provider a general authorisation to engage sub-processors. The Provider publishes them in Annex 3 and on the website.

8.2. The sub-processors are currently:

- hosting: {{hosting.provider}} ({{hosting.location}});
- e-mail delivery: {{email.provider}};
- payment: {{payment.provider}};
- invoicing: {{invoicing.provider}}.

8.3. The Provider informs the Customer at least 15 days before engaging a new sub-processor; the Customer may object on reasonable grounds. If it objects, the Customer may terminate the Main Agreement before the change takes effect.

8.4. The Provider imposes obligations equivalent to Article 28 GDPR on sub-processors by contract and is liable for their performance.

## 9. International transfers

9.1. Data is primarily processed within the EEA.

9.2. If a sub-processor operates outside the EEA, the transfer relies on a European Commission adequacy decision or the safeguards of Article 46 GDPR.

9.3. Provisions specific to the legal regime of the Customer's registered office (EU/EEA, United Kingdom, United States or another country) are in Annex 4; the annex for the Customer's registered office applies to it, and the other annexes do not.

## 10. Audit

10.1. The Customer may audit the Provider's processing practices at most once a year, by prior arrangement, at the Provider's premises or on documents.

10.2. The audit must not disclose other customers' data or disrupt the Service. The Provider may invoice the audit costs in agreement with the Customer.

10.3. On request, the Provider makes available the certificates and audit reports issued by third parties that it has.

## 11. Liability

11.1. The parties are liable for damage caused by processing under Article 82 GDPR.

11.2. The Provider is liable for its sub-processors as for its own activity.

11.3. The Provider is not liable for damage resulting from the Customer's instructions, from data the Customer entered without authorisation or from a fault in the Customer's device.

11.4. In other respects liability follows section 12 of the Main Agreement.

## 12. Termination, deletion and return of data

12.1. When the Main Agreement ends, the Customer may export its data in the interface.

12.2. After termination the Provider keeps the data for {{retention.delete_days}} days for recovery and to meet legal obligations, and then deletes it, except invoicing data that must be kept under accounting law.

12.3. On the Customer's request the Provider deletes the data immediately on termination, except data subject to a legal retention obligation.

12.4. The Provider confirms the deletion on the Customer's request.

## 13. Final provisions

13.1. This agreement is to be read together with the Main Agreement. In case of conflict, the provision that is stricter for the protection of personal data prevails.

13.2. The Provider may amend this agreement by informing the Customer beforehand, within the period stated in the relevant sections.

13.3. This agreement is governed by Hungarian law; disputes are subject to section 15 of the Main Agreement.

13.4. The annexes form an integral part of this agreement. The Provider keeps a record of the acceptance of this agreement by version, time and a hash of the text; the Customer's owner accepts an amended version again.

## Annex 1: Details of the processing

| Item | Content |
|---|---|
| Subject matter and purpose | Providing the Service to the Customer (point of sale, inventory, invoicing, customer and supplier records, related integrations). |
| Operations | Storing, organising, amending, retrieving, displaying, exporting, backing up, deleting and anonymising. |
| Duration | The term of the Main Agreement, then the deletion period under section 12. |
| Data subjects | The Customer's customers, supplier contacts, staff and the users of the system. |
| Data categories | Identification and contact data (name, e-mail, phone, address), tax number, purchase and invoicing data, sign-in and activity log, staff role. |
| Special categories | Not intended; the Customer must not enter special categories of data. |
| Location | Primarily the EEA ({{hosting.location}}); the sub-processors are listed in Annex 3. |

## Annex 2: Technical and organisational measures

- **Access control:** role-based permissions, separation of data per tenant, two-factor authentication, password hashing, session expiry.
- **Encryption:** encrypted transmission (TLS); sensitive settings (passwords, access keys) are stored encrypted.
- **Logging:** authentication and change events and a log of personal data access, cleaned up according to retention periods.
- **Availability:** regular backups and restore tests, automatic rollback of a faulty release.
- **Development and operations:** separation of development and production, automated tests and static analysis, vulnerability and dependency management, secrets kept in environment variables and not in source code.
- **Organisational measures:** confidentiality obligation, access limited to what is needed, an incident procedure (report within 48 hours), a record of data subject requests.
- **Retention:** retention rules per data category; accounting data stays with restricted access until the statutory period ends.

## Annex 3: Sub-processors

| Sub-processor | Task | Location |
|---|---|---|
| {{hosting.provider}} | Hosting and infrastructure | {{hosting.location}} |
| {{email.provider}} | E-mail delivery | As informed by the provider |
| {{payment.provider}} | Card payment of the subscription fee | As informed by the provider |
| {{invoicing.provider}} | The Provider's own invoicing | As informed by the provider |

External services the Customer switches on in the Service (for example invoicing, web shop or tax authority integrations) work under the Customer's own contract; they are not the Provider's sub-processors.
