# Response letter templates for data subject requests

{{legal.status_label}}: {{legal.updated_at}} · Version: {{legal.version}}

> Letter templates for a business using {{service.name}} (the controller) to answer data subject requests. Fill in the [bracketed] parts and delete the paragraphs that do not apply. The reference, the type of request and the deadlines are pre-filled from the {{service.name}} request register when you download the letters from a request. The response deadline is {{regime.request_deadline}} of receiving the request; where justified it can be extended by {{regime.request_extension}}.

Reference data: reference {{request.reference}}, type of request: {{request.type}}, received: {{request.received_at}}, response deadline: {{request.due_at}}.

## 1. Acknowledgement

Subject: Your privacy request has been received ({{request.reference}})

Dear [Name],

Thank you for contacting us. We received your {{request.type}} request on {{request.received_at}} and recorded it under reference {{request.reference}}. We will answer by {{request.due_at}} at the latest.

To fulfil your request we need to identify you. Please [provide the identifying detail, for example the e-mail address you gave when buying or an invoice number]. We release personal data only after identification.

Kind regards,
{{controller.legal_name}}, {{controller.contact_email}}

## 2. Access: reply

Dear [Name],

Regarding your request {{request.reference}}: we do process your personal data. A copy of your data is attached [format of the attachment: JSON or CSV].

Purposes of the processing: [purposes]. Categories of data: [categories]. Recipients: [recipients, including the operator of the system as a processor]. We keep the data for [retention period].

You may ask us to rectify or erase your data or to restrict the processing, you may object to the processing, and you may lodge a complaint with the supervisory authority: {{regime.authority}}.

Kind regards,
{{controller.legal_name}}

## 3. Rectification: reply

Dear [Name],

In line with your request {{request.reference}} we have rectified the following data: [field: old value replaced by new value]. We have [informed / not needed to inform] the recipients to whom we disclosed the data.

Kind regards,
{{controller.legal_name}}

## 4. Erasure: reply

Dear [Name],

In line with your erasure request {{request.reference}} we have erased or anonymised your personal data in our system: [categories concerned].

Please note that data on accounting documents (for example issued invoices) cannot be erased until the statutory retention period under the accounting rules ({{retention.years}} years {{retention.verification}}) has ended. We keep them with restricted access, solely to meet the legal obligation, and erase or anonymise them when the period expires.

You may lodge a complaint with the supervisory authority: {{regime.authority}}.

Kind regards,
{{controller.legal_name}}

## 5. Portability: reply

Dear [Name],

In response to your request {{request.reference}} we attach a copy of the personal data you provided and that we process by automated means, in a structured, machine-readable format (JSON or CSV). On request we will also send the data directly to another controller where this is technically feasible.

Kind regards,
{{controller.legal_name}}

## 6. Objection: reply

Dear [Name],

We have examined your objection {{request.reference}} to the processing.

[If accepted:] We have upheld your objection and no longer process your data for [purpose].

[If refused:] We could not uphold the objection because [there are compelling legitimate grounds for the processing that override your interests / the processing is needed for legal claims]. You may lodge a complaint with the supervisory authority ({{regime.authority}}) and you may go to court.

Kind regards,
{{controller.legal_name}}

## 7. Extending the deadline

Dear [Name],

Regarding your request {{request.reference}}: we extend the response deadline by {{regime.request_extension}}, so we will answer by {{request.extended_until}} at the latest. The reason for the extension: [the complexity of the request or the number of requests].

Kind regards,
{{controller.legal_name}}

## 8. Refusing the request

Dear [Name],

We could not fulfil your request {{request.reference}} because [choose: we could not identify you and did not receive the identifying detail we asked for / the request is manifestly unfounded or excessive / we must keep the data because of a statutory retention duty].

You may lodge a complaint with the supervisory authority: {{regime.authority}}, and you may go to court.

Kind regards,
{{controller.legal_name}}
