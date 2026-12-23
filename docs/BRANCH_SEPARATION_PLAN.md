# Branch separation plan

Working notes for making each branch an independent CRM. Issues are being locked one by one.

**Status:** design in progress  
**Last updated:** 23 December 2026

---

## 1. Goal

Each branch works independently.

- A branch cannot see another branch’s data.
- Teams, staff, clients, leads, files, and accounts belong to one branch.
- Nothing operational is shared: no shared teams, no offshore staff on another branch’s files, no shared accounting.
- The platform owner receives a monthly earnings report for each branch and invoices that branch.

Valid working branches:

| Branch | ID |
|--------|----|
| Melbourne | 6 |
| Adelaide | 7 |

India (ID 8) and Remote (ID 9) will be closed. Only valid branches will work.

---

## 2. Independence model

Treat each branch as its own company inside the same software.

Each branch has:

- Its own staff logins. A staff member belongs to one branch only.
- Its own teams. Melbourne PR and Adelaide PR are different teams.
- Its own leads, clients, matters, notes, documents, appointments, and emails.
- Its own accounts: invoices, receipts, client funds, refunds.
- Its own client portal.
- Its own invoice and receipt numbers, for example `MEL-INV-0001` and `ADL-INV-0001`.

Email and phone uniqueness is **per branch**. The same person can exist in two branches with the same email, because those are two separate businesses.

Offshore staff do not sit on another branch’s files, teams, or accounts. India and Remote will be closed, so they will not operate as working branches.

The platform owner sits above the branches. The owner can open a branch, set its fee, and pull the monthly earnings pack. Daily client work stays inside the branch.

### Same client, two branches

If the same client approaches two branches, each branch creates its own client.

- No shared history, passport pack, notes, or invoices.
- No “this person already exists” warning, because that warning would leak the other branch’s data.
- Two portal logins if they deal with two branches.
- Two sets of documents, even if the passport is the same.

The only controlled exception is a **transfer**, described in section 4.

### Current data that will need a one-time split

From the live database at the time of this note:

- 91 clients already have matters in more than one branch.
- 220 matters have no office.
- 3 staff have no office.
- 1 matter still points at old office `4`.
- 3,322 leads are unassigned.
- Leads currently have no office of their own.
- 390 invoice lines ($243,284) and 166 fee transfers ($181,873) sit on matters with no office.

Those records need a branch owner before isolation can be switched on.

### Current client ownership

Most current clients already have a branch through their matters, and that branch can be changed. Isolation follows that assigned branch.

- A client stays with the branch currently assigned to them.
- The assigned branch can be changed.
- If a client currently has matters in more than one branch, each branch keeps the matters assigned to it, so the client is split into one record per branch.
- Company clients and their matters follow the same rule as any other client.

Clients with no matter, or with a matter that has no office, will be assigned manually before go-live.

### Lead ownership

After branch separation is in place, a lead belongs to the branch that creates it.

Current leads have no office of their own. For now, all current leads stay with **Melbourne**.

If the other branch requests one of those current Melbourne leads, it is **automatically transferred** to the requesting branch, with a note. That auto-transfer applies to the current lead pool only. Leads created after go-live follow the normal lead transfer rule.

### Close India and Remote

India and Remote will be closed. After that, only Melbourne and Adelaide operate as working branches.

At the time of this note:

- India: 11 staff, 92 matters
- Remote: 12 staff, 1 matter

Before those branches are closed, their staff, matters, leads, documents, and accounts first move to **Melbourne**. After that, records can be updated one by one, including any later move to Adelaide.

Closed branches must not appear in login, assignment, transfer, or reporting as active offices.

### Public intake

Public enquiry, check-in, and booking forms can use address as a default hint:

- VIC belongs to Melbourne
- SA belongs to Adelaide
- NSW and Canberra belong to Sydney

These ranges are not strict yet. The branch is more likely to follow who the client called. Staff can still set or change the branch. If the address is out of range, the form asks the person to choose a branch.

Sydney is a planned branch for NSW and Canberra. It is not a live working branch until it is opened. Until then, only Melbourne and Adelaide operate.

### Client portal

The portal follows the same branch pattern as the CRM.

- Each branch has its own portal.
- A portal login opens only that branch’s file.
- The same email can exist in two branches, because each branch is a separate business.

### Platform owner and branch roles

There is no support access into a branch CRM at this stage. The platform owner receives monthly reports and invoices the branch.

Each branch has a **principal MARA agent**. That person is the super admin for that branch only. They cannot see or manage another branch.

Under the principal, the branch can have:

- Admin access
- Normal staff access, using the existing operational roles such as migration agent, person responsible, person assisting, calling team, and accounts

There is exactly one principal MARA agent per branch. The principal is selected from existing staff, and only an existing MARA agent can be selected. If the principal leaves, another MARA agent in that branch can be selected as the replacement.

The principal MARA agent is set on the staff page. Branch admins and normal staff are also created there, inside that branch only.

### Teams

At this stage, current teams move to Melbourne. After separation, each new branch creates its own teams.

### Companies

Companies and their matters follow the same branch rule as any other client.

### Sending identity

Each branch sends as itself: email, SMS, invoice header, numbering, and related accounts destinations.

### Merge and related records

Merge stays inside one branch. Related-file links and family members must not point at the other branch’s records.

### Transfer matching

A transfer request is matched inside the owner branch by name, email, and phone.

- One match: the principal can proceed.
- More than one match: the principal chooses the correct file.
- No match: the requesting branch is told only **not found**.

### Rejected or unmatched requests

The requesting branch sees status only. If a request is rejected or unmatched, they can request again later.

### Legal CRM

Legal CRM stays totally separate from this CRM.

### Go-live date

Separation should start as soon as possible, without disrupting live CRM work. Transfer start remains a later date.

Until isolation is switched on, live lists, search, portal, invoices, and staff access stay as they are.

---

## 3. Monthly earnings report and branch invoice

Each branch already records money against a matter, and the matter already has an office. That is the hook for the monthly report.

All-time totals attributed by matter office, at the time of this note:

| Branch | Invoiced | Fees transferred | Client deposits |
|--------|----------|------------------|-----------------|
| Melbourne | $9,118,124 | $8,657,950 | $9,497,056 |
| Adelaide | $4,036,981 | $3,847,200 | $4,064,095 |
| India | $44,779 | $44,117 | $48,684 |
| No office on the matter | $243,284 | $181,873 | $235,098 |

### Earnings base

The earnings base is **not locked yet**. Reports will be generated first, then the base, GST treatment, and platform fee will be decided from those figures.

Until that decision, monthly reports should show all three measures side by side, per branch:

1. Amount invoiced
2. Fees collected, with refunds shown separately
3. Client deposits

Also show GST, disbursements, and leftover trust money so the later choice can be made from real monthly numbers.

### Monthly pack, per branch

- Period and branch name
- Amount invoiced
- Fees collected
- Refunds
- Client deposits
- Disbursements
- GST shown separately
- Invoice-level listing for that branch only
- A frozen snapshot after the month is closed

Platform fee and amount payable stay blank until the earnings base and fee rule are decided.

### Month close

- Timezone: **Australia/Melbourne**
- Period: calendar month, 1st to last day
- Close: 1st of the next month
- After close, the month is frozen
- Voids or corrections after close go on the next month as an adjustment

Example: January stays open until 31 January. On 1 February the January report is frozen and can be used to invoice each branch.

If a receipt is voided after the month is closed, the issued invoice stays as issued. The adjustment goes on the next month as a credit or extra charge.

---

## 4. Transfer between branches

Transfer is the controlled exception to full separation.

### Locked rules

- Transfer is **branch level**. The owner branch approves or rejects.
- The other branch can **request** a transfer.
- The receiving branch cannot browse the source branch’s CRM.
- On transfer, details are **frozen**. The receiving branch works from that frozen pack.
- The source branch keeps the record, marked **Transferred**, read-only.
- **Leads created after go-live:** the owner branch can approve the request.
- **Current leads held by Melbourne:** if the other branch requests one, it transfers automatically with a note.
- **Clients:** the owner branch must complete the transfer checklist and close the matter, then transfer.

### Request flow

1. The receiving branch requests a transfer and enters identifying details: name, email, phone, and reason.
2. The owner branch sees a pending request and matches it inside its own CRM.
3. The receiving branch sees request status only: pending, blocked, approved, or rejected.
4. The owner branch approves or rejects.

The receiving branch never opens the live source file.

### Lead transfer

For leads created after go-live:

1. The other branch requests the lead.
2. The owner branch matches the request.
3. The owner branch approves or rejects.
4. On approve, the system freezes the lead pack and opens a working copy in the receiving branch.
5. The owner branch keeps the lead, marked **Transferred**, read-only.

For current leads held by Melbourne:

1. The other branch requests the lead.
2. The system matches it in Melbourne’s current lead pool.
3. The lead transfers automatically to the requesting branch, with a note.
4. Melbourne keeps the lead, marked **Transferred**, read-only.

The receiving branch continues the lead from that frozen point: notes, status, and documents as they stood on transfer day.

### Client transfer

A client file moves only after the owner branch has closed the work.

1. The other branch requests the client.
2. The owner branch matches the request.
3. Transfer stays blocked while any matter is still open.
4. The owner branch completes the transfer checklist and closes the matter.
5. After close, the owner branch can approve the transfer.
6. The receiving branch gets a frozen copy of the closed file and can start new work from that history.
7. The owner branch keeps the closed file, marked **Transferred**.

After close, the receiving branch starts the **next** piece of work with full history. It does not take over a live lodgement.

In this CRM, a matter is already treated as closed when it is discontinued (`matter_status = 0`), or when its stage is File Closed, Withdrawn, Refund, or Discontinued. Transfer should use that same closed state.

### Close every open matter

2,324 clients currently have more than one open matter. Closing one matter and leaving another open means the file is still live at the owner branch.

For client transfer, the gate is:

- every matter at the owner branch is closed
- the transfer checklist is complete
- then the whole client record can transfer

Matter-by-matter transfer is a separate rule, if it is needed later.

### Client transfer checklist

This is a working list only. It can be updated later. Before a client transfer can be approved, the owner branch should complete items such as:

- Cost agreement completed
- Invoices raised and settled, or the outstanding position recorded
- Money transfer completed: fee transfers, refunds, leftover trust money
- Client notified of the transfer
- Required documents and checklists done
- Agreement / Form 956 status recorded
- Matter closed with an outcome
- Accounts summary frozen for the receiving branch

Lead transfer does not use this checklist. Leads created after go-live need owner-branch approval. Current Melbourne leads transfer automatically when the other branch requests them, with a note.

### Frozen pack

At the moment of transfer, snapshot:

- Personal details, contacts, family, passport
- Notes, follow-ups, lead status
- Documents uploaded up to that moment
- For a client: matter type, workflow stage, checklist state, key dates, close outcome
- Frozen account summary, so the receiving branch can see what was billed and paid

Later edits in the receiving branch do not change the source branch’s history.

### Source record after transfer

The owner branch record shows:

- Status: **Transferred**
- Destination branch
- Transfer date
- Who requested, who approved
- Frozen snapshot, read-only

It drops out of active lists, dashboards, and follow-up queues, and remains searchable in a Transferred filter.

The receiving branch record shows **Received by transfer** and the date.

### Money on client transfer

Account settlement on client transfer is **not locked yet**. A transfer start date will be set first. Transfers begin from that date.

Until then, the working assumption is:

- Invoices, receipts, fee transfers, and trust balances stay on the owner branch’s books, because they belong to that branch’s monthly earnings.
- The receiving branch raises new invoices for work after the transfer date.
- Unpaid invoices or leftover trust money are settled as of the transfer start date, then transfer can proceed.

The exact settlement steps will be confirmed when the transfer start date is set.

### Branch transfer inbox

Each branch needs:

- Incoming requests
- Outgoing requests
- Approve / reject
- Transferred records

Only that branch’s authorised staff should approve. At first, only the **principal MARA agent** can approve or reject. Later, the principal can be given an option to grant transfer approval to other staff in that branch.

---

## 5. What must be separated in the product

Every operational record needs a branch owner: leads, clients, matters, documents, receipts, appointments, staff, teams, branch-edited templates, and portal users.

Lists, search, dashboards, exports, and APIs must filter by the logged-in staff member’s branch. Search returns only that branch’s people.

Cross-access grants stay inside the branch. A Melbourne user cannot request access to an Adelaide file.

Shared catalogues can still exist at platform level so a new branch can start with the same visa types and blank templates. Once a branch edits a template, that copy belongs to the branch.

---

## 6. Decisions locked

| Topic | Decision |
|-------|----------|
| Branch data | Fully separate. No shared teams, staff, clients, or accounts. |
| Same client at two branches | Two independent records, unless a transfer is approved. |
| Monthly billing | Platform owner invoices each branch from a monthly earnings report. |
| Earnings base | Not locked yet. Generate reports first, then decide the base, GST treatment, and platform fee. |
| Month close | Australia/Melbourne timezone. Calendar month. Close on the 1st of the next month. Later voids go on the next month. |
| Transfer approval | Branch level. Owner branch approves. At first only the principal MARA agent can approve. Later, other staff in that branch can be given this permission. |
| Lead ownership | After go-live, a lead belongs to the branch that creates it. Current leads stay with Melbourne for now. |
| Lead transfer | Leads created after go-live: owner branch approves. Current Melbourne leads: other branch request auto-transfers with a note. |
| Client transfer | Owner branch completes the transfer checklist and closes the matter, then transfers. |
| Client transfer checklist | Draft list: cost agreement, invoices, money transfer, client notified, and related close-out items. Can be updated later. |
| After transfer | Source keeps a frozen **Transferred** record. Destination works from the frozen copy. |
| Valid branches | Only Melbourne and Adelaide remain working branches. India and Remote will be closed. |
| India and Remote close-out | Their records first move to Melbourne. Later they can be updated one by one. |
| Transfer start | A date will be set first. Transfers begin from that date. Account settlement on client transfer is confirmed then. |
| Current clients | Follow the assigned branch. The branch can be changed. Dual-branch clients are split so each branch keeps its own matters. |
| Companies | Same branch rule as any other client. |
| Public intake | Assign from address. If out of range, ask the person to choose a branch. |
| Client portal | Follows the CRM branch pattern. Each branch has its own portal. |
| Platform support access | None at this stage. |
| Branch admin | Created on the staff page. |
| Branch super admin | Each branch has a principal MARA agent. That person is super admin for that branch only. Under them sit admin and normal staff access. |
| Teams | Current teams move to Melbourne. After separation, each new branch creates its own teams. |
| Sending identity | Each branch sends as itself. |
| Merge and related records | Stay inside one branch. |
| Transfer matching | Match inside the owner branch. Handle no match, one match, and more than one match. |
| Rejected requests | Requesting branch sees status only and can request again later. |
| Legal CRM | Totally separate from this CRM. |
| Go-live date | Start as soon as possible, without disrupting live work. Transfer start is a later date. |
| Principal MARA | One per branch. Selected from existing MARA agents only. A replacement can be selected if the principal leaves. |
| Clients with no branch | Assigned manually. |
| Public intake range | VIC → Melbourne, SA → Adelaide, NSW and Canberra → Sydney. Not strict yet. More likely based on who the client called. |
| Transfer matching | More than one match: principal chooses the file. No match: requesting branch is told only not found. |
| Sydney | Planned branch for NSW and Canberra. Not live until opened. |

---

## 7. Still to decide

Tackle these one by one:

1. **Client transfer checklist:** draft items are listed in section 4. Update the list when the close-out steps are confirmed.
2. **Earnings base, GST, and platform fee:** generate monthly reports first, then decide.
3. **Transfer start date and account settlement:** set the date first, then confirm how unpaid invoices or leftover trust money are settled before transfers begin.
4. **Go-live date:** start as soon as the no-disruption prep is done and isolation can be switched on safely.
5. **Sydney open date:** planned for NSW and Canberra, not live yet.

---

## 8. Suggested build order

### Now, without disrupting live work

Leave live lists, search, portal, invoices, and staff access unchanged.

- [ ] Produce a cleanup list of clients with no matter
- [ ] Produce a cleanup list of clients whose matters have no office
- [ ] Produce a cleanup list of clients with matters in more than one branch
- [ ] Produce a cleanup list of matters with no office, including old office `4`
- [ ] Produce a cleanup list of staff with no office
- [ ] Produce a cleanup list of India and Remote staff, matters, leads, documents, and accounts
- [ ] Produce a cleanup list of invoices and fee transfers sitting on matters with no office
- [ ] Assign missing client branches manually
- [ ] Choose the Melbourne principal from existing Melbourne MARA agents
- [ ] Choose the Adelaide principal from existing Adelaide MARA agents
- [ ] Generate monthly earnings reports by current matter office, for review only
- [ ] Leave teams, invoice numbers, portals, public forms, and staff access unchanged
- [ ] Do not switch on branch walls yet
- [ ] Do not close India or Remote yet
- [ ] Do not split portals or change invoice numbering yet

### Then, at cutover

6. Give every staff member, client, matter, invoice, and receipt a branch owner. Put all current leads with Melbourne. After go-live, new leads belong to the branch that creates them.
7. Keep current clients on their assigned branch. Split dual-branch clients so each branch keeps its own matters.
8. Move India and Remote records to Melbourne, then close India and Remote. Leave only Melbourne and Adelaide as working branches. Later, update those moved records one by one.
9. Create the per-branch setup listed in section 9: principal, staff, teams, portal, sending identity, intake, and numbering.
10. Enforce branch isolation on lists, search, files, accounts, and portal.
11. Freeze monthly reports on the Melbourne-time month close.
12. Add lead transfer: after go-live, owner branch approves. For current Melbourne leads, the other branch request auto-transfers with a note. Freeze the source record and mark it Transferred.
13. Add client transfer: complete the checklist, close all matters, then freeze and transfer.

---

## 9. What each branch needs

Each working branch needs its own copy of the following. Melbourne already has most of the live setup. Adelaide, and any later branch, needs these created or separated.

### Identity and access

- Branch record: name, address, city, state, postcode, phone, email, contact person
- Principal MARA agent, created on the staff page, acting as super admin for that branch only
- Branch admin staff
- Normal staff logins that belong only to that branch
- Teams created by that branch after separation
- Roles and permissions for that branch’s staff

### CRM records

- Clients and company clients assigned to that branch
- Leads created by that branch after go-live
- Matters, notes, documents, checklists, and appointments
- Related files and family links that stay inside the branch

### Portal and public intake

- Branch client portal and portal login
- Public enquiry form routing by address, with branch choice when out of range
- Office check-in for that branch
- Appointment booking for that branch

### Sending and documents

- Email mailbox, SMTP, display name, and signature
- SMS sender
- Email templates
- Cost agreement templates
- Invoice and receipt templates, including branch header and contact details

### Accounts

- Invoice number sequence, for example `MEL-INV-0001`
- Receipt number sequence
- Client fund ledger
- Hubdoc or equivalent accounts destination
- Monthly earnings report for that branch

### Transfer

- Transfer inbox: incoming, outgoing, approve, reject
- Frozen transferred records
- Transfer matching against that branch’s own files

### Catalogues the branch may later edit

- Workflow copies, if the branch will run its own stages
- Checklist templates
- Matter types used by that branch

Shared platform catalogues can still seed a new branch. Once the branch edits a template, that copy belongs to the branch.
