# Branch separation plan

Working notes for making each branch an independent CRM. Issues are being locked one by one.

**Status:** design in progress. Prep tools are in the code. Walls are not switched on.  
**Last updated:** 2 January 2027

---

## Progress tracker

Use this list to keep track. Tick an item only when it is done on the live CRM.

### Already in the code

- [x] Lead branch field, with current leads backfilled to Melbourne
- [x] Incomplete files list in Admin Console
- [x] Principal MARA agent on branch create/edit
- [x] Monthly earnings review report in Admin Console
- [x] Isolation stays off in this prep phase

### Still to do

- [ ] Apply the December branch-prep migrations on each live database
- [ ] Clean incomplete files on the live CRM
- [ ] Lock Adelaide accounting run-off details: wall date, who can post to the old book, and how run-off fees appear on the monthly report
- [ ] Choose Melbourne, Adelaide, and Sydney principals
- [ ] Set up Adelaide as its own firm: staff, teams, mailbox, SMS, templates, portal, invoice header
- [ ] Set up Sydney as its own firm: staff, teams, mailbox, SMS, templates, portal, invoice header
- [ ] Split dual-branch clients
- [x] Move India and Remote records to Melbourne, then close those branches. Production was already done. Local `bansallaw_crm_local` was closed on 2 January 2027.
- [ ] Switch on branch walls
- [ ] Freeze monthly reports and decide the platform fee
- [ ] Build transfer inbox
- [ ] Build basic-detail import
- [x] Sydney office record exists on live, as of 2 January 2027. It is not yet an independent CRM.

### Local copy note, 2 January 2027

The working local CRM database `bansallaw_crm_local` is not the production snapshot. On 2 January 2027, India staff and the India access grant were moved to Melbourne, and the India branch was closed. Remote was not present on this local copy. Only Melbourne remains locally. The December branch-prep migrations were applied locally the same day. Empty local staff, lead, client, matter, document, and access-grant offices were moved to Melbourne. Arun Bansal was added as local Melbourne staff and set as Melbourne principal MARA agent. One local client, Ravneet Rattan, still has no matter.

Live CRM on 2 January 2027 has three branches: Sydney, Adelaide, and Melbourne. India and Remote are closed on live. Principal MARA agent is still N/A on all three live branches. Cleanup counts in this file remain the earlier live snapshot until they are refreshed from production.

---

## 1. Goal

Each branch works independently.

- A branch cannot see another branch’s data.
- Teams, staff, leads, files, emails, and accounts belong to one branch.
- A client’s branch comes from each matter. A lead has its own branch, because a lead has no matter yet.
- Nothing operational is shared: no shared teams, no offshore staff on another branch’s files, no shared accounting.
- The platform owner receives a monthly earnings report for each branch and invoices that branch.
- Melbourne and Adelaide run as independent CRMs on the **same server and the same database**. Independence is enforced by branch walls in the software.

Valid working branches on live, as of 2 January 2027:

| Branch | Live snapshot ID |
|--------|------------------|
| Melbourne | 6 |
| Adelaide | 7 |
| Sydney | office record exists |

Sydney is open as a branch record for NSW and Canberra. It is not yet an independent CRM. India (ID 8) and Remote (ID 9) are closed. Only valid branches will work.

These IDs are from the live snapshot. A local or restored database may use different IDs. Match branches by name when checking a non-live copy.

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

Email and phone uniqueness is **per branch**. The same person can exist in two branches with the same email, because those are two separate businesses. Today `admins.email` is unique across the whole CRM. That check must become per branch before isolation.

Offshore staff do not sit on another branch’s files, teams, or accounts. India and Remote will be closed, so they will not operate as working branches.

The platform owner sits above the branches. The owner can open a branch, set its fee, and pull the monthly earnings pack. Daily client work stays inside the branch.

Shared server and shared database are allowed. A missed branch filter is a leak, so every list, search, file, email, account, export, and API must filter by the logged-in staff member’s branch.

### Same client, two branches

If the same client approaches two branches, each branch keeps its own client file.

- Each branch sees that person as its own client.
- No shared history, notes, emails, documents, or invoices.
- Two portal logins if they deal with two branches.
- Two sets of documents, even if the passport is the same.

A branch must not browse the other branch’s CRM, and must not get a free “this person already exists” search of the other branch.

Two controlled exceptions:

1. **Basic-detail import**, described below. Copies identity only, so staff do not retype the same person.
2. **Transfer**, described in section 4. Moves a frozen pack after the owner branch closes the work.

### Basic-detail import

Working rule from 2 January 2027.

Import exists so a branch can open its own client without typing the same identity twice. After import, the two files stay separate.

Import may copy basic details only:

- Name, date of birth, gender
- Phone, email, address
- Passport number and country
- Family names, if later confirmed

Import does not copy notes, emails, documents, matters, accounts, portal history, or checklists.

Closed path:

1. The requesting branch enters name, email, and phone.
2. The request goes to the owner branch.
3. The owner branch matches inside its own CRM.
4. If approved, the requesting branch receives a new client file with basic details only.
5. If there is no match, the requesting branch is told only **not found**.
6. The requesting branch then runs that person as its own client. The owner branch keeps the original file unchanged.

A full transfer remains the heavier path: frozen pack, closed matters, Transferred status.

### Current data that will need a one-time split

From the live database at the time of the December 2026 note:

- 91 clients already have matters in more than one branch.
- 220 matters have no office.
- 3 staff have no office.
- 1 matter still points at old office `4`.
- 3,322 leads are unassigned.
- Leads currently have no office of their own.
- 390 invoice lines ($243,284) and 166 fee transfers ($181,873) sit on matters with no office.

Those records need a branch owner before isolation can be switched on. Refresh these counts from the live CRM before cutover.

### Current client ownership

A client does **not** have one branch. Branch lives on each matter, and that matter branch can be changed.

- One client can currently have an Adelaide matter and a Sydney matter.
- Until isolation, that person can stay as one file, with each matter tagged to its branch.
- Before isolation, a dual-branch client is split into one client record per branch, so each branch keeps its own matters, documents, emails, and notes.
- After isolation, the same person dealing with two branches is two client files, unless a transfer or basic-detail import is approved.
- Company clients and their matters follow the same rule as any other client.

Clients with no matter, or with a matter that has no office, will be assigned manually before go-live.

Adelaide money on existing matters follows the run-off rule in section 3, not an immediate rewrite of old books.

### Lead ownership

A lead has no matter yet, so a lead has its own branch.

After branch separation is in place, a lead belongs to the branch that creates it. When the lead converts, that branch is copied onto the first matter. Later matters keep their own branch.

Current leads have no office of their own. For now, all current leads stay with **Melbourne**.

If the other branch requests one of those current Melbourne leads, it is **automatically transferred** to the requesting branch, with a note. That auto-transfer applies to the current lead pool only. Leads created after go-live follow the normal lead transfer rule.

### Close India and Remote

India and Remote are closed on production, and on local `bansallaw_crm_local` as of 2 January 2027. Live working branches are Melbourne, Adelaide, and Sydney.

At the time of the December 2026 note:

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

Sydney is open on live as a branch record for NSW and Canberra. Until walls go up, Melbourne, Adelaide, and Sydney still share one CRM.

Until isolation, public enquiry still writes new leads to Melbourne.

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

The principal MARA agent is selected on the branch create/edit page, from existing MARA agents who belong to that branch. Branch admins and normal staff are created on the staff page, inside that branch only.

On create, the principal dropdown stays empty until a MARA agent already belongs to that branch. Add the staff first, then choose the principal.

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

Basic-detail import uses the same matching rule.

### Rejected or unmatched requests

The requesting branch sees status only. If a request is rejected or unmatched, they can request again later.

### Legal CRM

Legal CRM stays totally separate from this CRM.

### Go-live date

Separation should start as soon as possible, without disrupting live CRM work. Transfer start remains a later date.

Until isolation is switched on, live lists, search, portal, invoices, and staff access stay as they are.

### New branch

Creating a branch today only saves the office record. It does not open an independent CRM.

After walls exist, Create Branch can automatically open an empty independent CRM for that office: walls, empty lists, numbering, seed catalogues, monthly report row, and transfer inbox.

People still set up by hand: staff, principal, mailbox, SMS, portal address, invoice header, Hubdoc, booking, and check-in.

A new branch such as Sydney starts clean. It has no Adelaide-style accounting run-off.

---

## 3. Monthly earnings report, branch invoice, and Adelaide run-off

Each branch already records money against a matter, and the matter already has an office. That is the hook for the monthly report.

All-time totals attributed by matter office, at the time of the December 2026 note:

| Branch | Invoiced | Fees transferred | Client deposits |
|--------|----------|------------------|-----------------|
| Melbourne | $9,118,124 | $8,657,950 | $9,497,056 |
| Adelaide | $4,036,981 | $3,847,200 | $4,064,095 |
| India | $44,779 | $44,117 | $48,684 |
| No office on the matter | $243,284 | $181,873 | $235,098 |

### Day-to-day money after isolation

Money follows the matter’s branch.

- A Melbourne matter’s invoices, receipts, deposits, fee transfers, refunds, and disbursements belong to Melbourne.
- A new Adelaide matter after the wall date belongs to the new Adelaide accounts.
- One payment is not split across branches.
- Each branch later gets its own invoice and receipt numbers.

### Adelaide accounting run-off

Working rule from 2 January 2027.

When the walls go up for Adelaide:

1. Freeze the current accounting book for existing Adelaide clients and money.
2. Create a new Adelaide accounting section.
3. Professional-fee reporting for new Adelaide work uses the new book.
4. Old Adelaide clients and money keep the previous arrangement until those matters finish.
5. A new branch does not get this run-off. It starts with its own accounts from day one.

| Work | Accounts | Professional-fee reporting |
|------|----------|----------------------------|
| Adelaide matter already open at wall date | Old frozen book, previous arrangement | Old run-off until that matter finishes |
| New Adelaide matter after wall date | New Adelaide accounts | New Adelaide reporting |
| Melbourne matter | Current Melbourne books | Current Melbourne reporting |
| Sydney, once opened | Sydney’s own new accounts | Sydney’s own reporting |

The freeze is on the old ledger. Old Adelaide matters still need deposits, invoices, fee transfers, refunds, and leftover trust settled until they close. Those postings stay on the old book.

Still to lock for run-off:

- Wall date
- Who can post to the old Adelaide book after walls
- Whether run-off fees appear as Adelaide, Melbourne, or a separate run-off row on the monthly report
- New matter on an old Adelaide client: new work after the wall date should use the new Adelaide accounts
- End of run-off: last old Adelaide matter finished and money settled

### Earnings base

The earnings base is **not locked yet**. Reports will be generated first, then the base, GST treatment, and platform fee will be decided from those figures.

Until that decision, monthly reports should show all three measures side by side, per branch:

1. Amount invoiced
2. Fees collected, with refunds shown separately
3. Client deposits

Also show GST, disbursements, and leftover trust money so the later choice can be made from real monthly numbers.

The current Admin Console monthly report is review only. It shows invoiced, fees collected, office receipts, refunds, deposits, disbursements, and GST. It does not freeze the month or invoice a branch.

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

Transfer is the controlled exception for moving a working or closed file. Basic-detail import is the lighter identity-only exception.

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
3. Transfer stays blocked while any matter belonging to the owner branch is still open.
4. The owner branch completes the transfer checklist and closes those matters.
5. After close, the owner branch can approve the transfer.
6. The receiving branch gets a frozen copy of the closed file and can start new work from that history.
7. The owner branch keeps the closed file, marked **Transferred**.

After close, the receiving branch starts the **next** piece of work with full history. It does not take over a live lodgement.

In this CRM, a matter is already treated as closed when it is discontinued (`matter_status = 0`), or when its stage is File Closed, Withdrawn, Refund, or Discontinued. Transfer should use that same closed state.

### Close every open matter

2,324 clients currently have more than one open matter. Closing one matter and leaving another open means the file is still live at the owner branch.

For client transfer, the gate is:

- every matter belonging to the owner branch is closed
- the transfer checklist is complete
- then that branch’s client record can transfer

A matter in another branch is a separate client file after the dual-branch split. It is not closed or transferred as part of the first branch’s transfer.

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

Every operational record needs a branch owner. A client is visible to a branch through that branch’s own client file and matters.

Lists, search, dashboards, exports, and APIs must filter by the logged-in staff member’s branch. Search returns only that branch’s people.

Cross-access grants stay inside the branch. A Melbourne user cannot request access to an Adelaide file.

### Must follow the branch

- Staff, teams, roles, principal
- Leads, clients, companies, matters
- Notes, documents, checklists, appointments
- Family members, related files, conflict parties, merge
- Accounts: invoices, receipts, client funds, fee transfers, refunds, numbering
- Client portal
- Sender mailboxes, SMTP, signatures
- Synced inbox and assignment
- Client Emails tab, sent mail, uploaded `.eml` / `.msg`
- Smart Email Import matching
- Email templates and labels
- System and invoice emails
- SMS sender, templates, and logs
- Calendar, booking, office check-in
- Global search, follow-up queues, My Day, visa sheets
- Notifications and activity feed
- Cost agreements and e-sign
- Reports, including professional fees
- Hubdoc or the branch accounts destination
- Super Admin / full-CRM access, which currently can see every file

### Can stay shared as a starting catalogue

- Visa types
- Country lists
- Blank templates
- Blank workflows

Once a branch edits a template, that copy belongs to the branch.

---

## 6. Decisions locked

| Topic | Decision |
|-------|----------|
| Platform shape | Independent branch CRMs on the same server and database. Walls are enforced in the software. |
| Branch data | Fully separate. No shared teams, staff, clients, emails, or accounts. |
| Same client at two branches | Two independent records. Each branch sees the client as its own. |
| Basic-detail import | Closed request. Owner branch matches. Copies identity only. No cross-branch browse. |
| Monthly billing | Platform owner invoices each branch from a monthly earnings report. |
| Earnings base | Not locked yet. Generate reports first, then decide the base, GST treatment, and platform fee. |
| Month close | Australia/Melbourne timezone. Calendar month. Close on the 1st of the next month. Later voids go on the next month. |
| Adelaide accounts | Freeze the old book at wall date. New Adelaide accounts for new work. Old Adelaide clients and money stay on the previous arrangement until those matters finish. |
| New branch accounts | Clean start. No run-off. |
| Transfer approval | Branch level. Owner branch approves. At first only the principal MARA agent can approve. Later, other staff in that branch can be given this permission. |
| Lead ownership | After go-live, a lead belongs to the branch that creates it. Current leads stay with Melbourne for now. |
| Lead transfer | Leads created after go-live: owner branch approves. Current Melbourne leads: other branch request auto-transfers with a note. |
| Client transfer | Owner branch completes the transfer checklist and closes the matter, then transfers. |
| Client transfer checklist | Draft list: cost agreement, invoices, money transfer, client notified, and related close-out items. Can be updated later. |
| After transfer | Source keeps a frozen **Transferred** record. Destination works from the frozen copy. |
| Valid branches | Melbourne, Adelaide, and Sydney are the live working branches. India and Remote are closed. |
| India and Remote close-out | Their records first move to Melbourne. Later they can be updated one by one. |
| Transfer start | A date will be set first. Transfers begin from that date. Account settlement on client transfer is confirmed then. |
| Current clients | Branch lives on each matter. A client can have matters in different branches until isolation. Dual-branch clients are split so each branch keeps its own matters. |
| Lead branch | Leads have their own `office_id`, because a lead has no matter yet. On conversion, that branch is copied onto the first matter. |
| Client branch | Branch lives on each matter. A client does not get one branch on the person record. |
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
| Principal MARA | One per branch. Selected on the branch create/edit page from existing MARA agents in that branch. A replacement can be selected if the principal leaves. |
| Clients with no matter branch | Matters with no office, and clients with no matter, are assigned manually. Dual-branch clients are split before isolation. |
| Public intake range | VIC → Melbourne, SA → Adelaide, NSW and Canberra → Sydney. Not strict yet. More likely based on who the client called. |
| Transfer matching | More than one match: principal chooses the file. No match: requesting branch is told only not found. |
| Sydney | Open on live as a branch record for NSW and Canberra. Not yet an independent CRM. |
| Create branch today | Saves the office record only. Does not open an independent CRM. |
| Create branch later | Can automatically open an empty independent CRM. Staff, mailbox, SMS, portal, and accounts credentials are still set by hand. |

---

## 7. Still to decide

Tackle these one by one:

1. **Client transfer checklist:** draft items are listed in section 4. Update the list when the close-out steps are confirmed.
2. **Earnings base, GST, and platform fee:** generate monthly reports first, then decide.
3. **Transfer start date and account settlement:** set the date first, then confirm how unpaid invoices or leftover trust money are settled before transfers begin.
4. **Go-live date:** start as soon as the no-disruption prep is done and isolation can be switched on safely.
5. **Sydney independence date:** the office record is already on live. Confirm when Sydney should run as its own CRM.
6. **Adelaide run-off wall date**, who can post to the old book, and how run-off fees appear on the monthly report.
7. **Basic-detail import:** confirm whether family names are included.

---

## 8. Practical steps

### Now, without disrupting live work

Leave live lists, search, portal, invoices, and staff access unchanged.

- [x] Lead branch, Incomplete files, Principal MARA, and monthly review report are in the code
- [ ] Apply those migrations on the live database
- [ ] Refresh the live cleanup counts
- [ ] Produce a cleanup list of clients with no matter
- [ ] Produce a cleanup list of clients whose matters have no office
- [ ] Produce a cleanup list of clients with matters in more than one branch
- [ ] Produce a cleanup list of matters with no office, including old office `4`
- [ ] Produce a cleanup list of staff with no office
- [x] Produce a cleanup list of India and Remote staff, matters, leads, documents, and accounts. Production close-out is already done. Local India records were moved to Melbourne on 2 January 2027.
- [ ] Produce a cleanup list of invoices and fee transfers sitting on matters with no office
- [ ] Assign missing matter branches manually
- [ ] Assign a branch to clients with no matter, or split them onto a matter branch
- [ ] List dual-branch clients, including any future Adelaide and Sydney mix, ready for split before isolation
- [ ] Choose the Melbourne principal from existing Melbourne MARA agents
- [ ] Choose the Adelaide principal from existing Adelaide MARA agents
- [ ] Generate monthly earnings reports by current matter office, for review only
- [ ] Leave teams, invoice numbers, portals, public forms, and staff access unchanged
- [ ] Do not switch on branch walls yet
- [x] India and Remote are closed on production, and locally on `bansallaw_crm_local` as of 2 January 2027.
- [ ] Do not split portals or change invoice numbering yet

### Then, at cutover

1. Give every staff member, lead, matter, invoice, and receipt a branch owner. Put all current leads with Melbourne. After go-live, new leads belong to the branch that creates them.
2. Leave client branch on the matters. Split dual-branch clients so each branch keeps its own matters, documents, emails, and notes.
3. Freeze the old Adelaide accounting book. Open the new Adelaide accounts for new work. Keep old Adelaide clients and money on the previous arrangement until those matters finish.
4. India and Remote records have been moved to Melbourne and those branches are closed on production and on local `bansallaw_crm_local`. Later, update those moved records one by one. Adelaide is still to be opened as a working branch on this local copy.
5. Create the per-branch setup listed in section 9: principal, staff, teams, portal, sending identity, intake, and numbering.
6. Enforce branch isolation on lists, search, files, emails, inbox, SMS, accounts, portal, dashboards, and exports.
7. Make email and phone uniqueness per branch.
8. Freeze monthly reports on the Melbourne-time month close.
9. Add lead transfer: after go-live, owner branch approves. For current Melbourne leads, the other branch request auto-transfers with a note. Freeze the source record and mark it Transferred.
10. Add basic-detail import on the closed request path.
11. Add client transfer: complete the checklist, close all matters, then freeze and transfer.

### Later, when opening a new branch

1. Create the branch.
2. Let the platform open the empty independent CRM automatically, once that provision exists.
3. Add staff, then choose the principal MARA agent.
4. Set mailbox, SMS, portal, invoice header, Hubdoc, booking, and check-in by hand.

---

## 9. What each branch needs

Each working branch needs its own copy of the following. Melbourne already has most of the live setup. Adelaide, and any later branch, needs these created or separated.

### Identity and access

- Branch record: name, address, city, state, postcode, phone, email, contact person
- Principal MARA agent, selected on the branch create/edit page, acting as super admin for that branch only
- Branch admin staff
- Normal staff logins that belong only to that branch
- Teams created by that branch after separation
- Roles and permissions for that branch’s staff

### CRM records

- Leads created by that branch after go-live
- Matters belonging to that branch, including company matters
- Clients visible as that branch’s own files
- Notes, documents, checklists, appointments, and emails for those matters
- Related files and family links that stay inside the branch

### Portal and public intake

- Branch client portal and portal login
- Public enquiry form routing by address, with branch choice when out of range
- Office check-in for that branch
- Appointment booking for that branch

### Sending and documents

- Email mailbox, SMTP, display name, and signature
- Synced inbox for that branch only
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
- For Adelaide only: old run-off book plus new accounts after the wall date

### Transfer and import

- Transfer inbox: incoming, outgoing, approve, reject
- Frozen transferred records
- Transfer matching against that branch’s own files
- Basic-detail import requests, matched inside the owner branch

### Catalogues the branch may later edit

- Workflow copies, if the branch will run its own stages
- Checklist templates
- Matter types used by that branch

Shared platform catalogues can still seed a new branch. Once the branch edits a template, that copy belongs to the branch.

---

## 10. Prep phase: incomplete files, lead branch, principal MARA, monthly report

**Status:** built in the code on 23 December 2026. Live cleanup and isolation are still ahead.

This phase added the admin tools needed to finish branch data, without switching on branch isolation. Live lists, search, portal, and staff access stay as they are.

**Phase summary**

1. **Lead branch:** `office_id` on `admins` for leads only. A client does not get one branch. Client branch comes from each matter.
2. **Incomplete files:** Admin Console list for leads with no branch, matters with no branch, dual-branch clients, clients with no matter, staff with no branch, and money on matters with no branch.
3. **Principal MARA:** `principal_staff_id` on the branch, chosen from active MARA agents in that branch.
4. **Monthly report:** Admin Console review report by matter office, including a No office row.
5. **Sydney:** create with the existing Create Branch screen. Isolation stays off.
6. **Not in this phase:** branch walls, transfer inbox, basic-detail import, closing India and Remote, per-branch invoice numbers, per-branch portals, Super Admin access changes, Adelaide run-off books.

### Facts after the prep build

- Matters already have `client_matters.office_id`, and staff can change it from the client file.
- Leads and clients share the `admins` table. Lead branch uses `admins.office_id`.
- Branches are managed in Admin Console → Offices.
- Branch create/edit uses **Principal MARA agent**.
- Monthly report is in Admin Console, review only.
- Incomplete files is in Admin Console, next to Offices.
- Live has three branch records: Sydney, Adelaide, and Melbourne. Creating a branch still does not open an independent CRM.
- Creating a branch still does not provision mail, portal, numbering, or walls.

### 10.1 Lead branch field, client branch from matters

A lead has no matter yet, so a lead needs its own branch. `admins.office_id` is used for leads.

A client can have one matter in Adelaide and another in Sydney. A client therefore does **not** get one branch on the person record. Client branch comes from each matter’s `client_matters.office_id`.

- New lead: default to the logged-in staff member’s `office_id`. Require a branch.
- Lead create, edit, and detail: show a branch dropdown.
- Lead conversion: the first matter takes the lead’s branch.
- New matter: staff choose the matter branch. Default to the logged-in staff member’s branch.
- Current leads: backfill to Melbourne, as already locked.
- Current clients: leave branch on the matters. Do not force one client-level branch.

If one client currently has an Adelaide matter and a Sydney matter, that is a dual-branch client. Before isolation, split that person into one client record per branch, so Adelaide keeps the Adelaide matter and Sydney keeps the Sydney matter.

After isolation, the same person dealing with two branches is two client files, unless a transfer or basic-detail import is approved.

Do not hide records by branch in this phase.

### 10.2 Incomplete files list in Admin Console

**Incomplete files** sits under Admin Console settings, next to Offices.

Show records that still need branch information:

| Type | Incomplete when |
|------|-----------------|
| Lead | `admins.office_id` is empty |
| Matter | `client_matters.office_id` is empty, or points at a closed/invalid office such as `4`, India, or Remote |
| Dual-branch client | matters exist in more than one office, for example Adelaide and Sydney |
| Client with no matter | no matter exists, so there is no matter branch to follow |
| Staff | `staff.office_id` is empty |
| Money | invoice or fee-transfer row whose matter has no office |

Columns: type, name, file number, current branch, missing item, link to open the record.

Actions:

- Assign branch on the row for leads, matters, and staff
- Dual-branch clients stay listed until they are split into one client per branch
- Filter by type
- Count of remaining incomplete rows

This list is the working queue for the manual cleanup.

### 10.3 Principal MARA agent on the branch

`principal_staff_id` is on `branches`.

On branch create and edit, **Principal MARA agent** replaces the old empty Choose Admin dropdown.

Rules:

- One principal per branch
- Dropdown shows only active staff with `is_migration_agent = 1` and `staff.office_id` equal to that branch
- A replacement can be selected later from the same list
- Saving the principal does not change live access in this phase

Show the principal name on the Offices list and branch view.

Sydney can be created with the existing Create Branch screen, then given a principal once a Sydney MARA agent is on staff.

### 10.4 Monthly report

It sits in Admin Console, next to Offices and Incomplete files. This report is for the platform owner to review branch earnings, not for daily CRM accounts work.

- Timezone: Australia/Melbourne
- Default period: previous calendar month
- One row per branch, including Sydney once it exists
- Columns: amount invoiced, fees collected, refunds, client deposits, disbursements, GST
- Attribute money by matter office
- Show a separate **No office** row for money that cannot yet be billed to a branch
- Drill-down to the invoice/receipt listing for that branch and month
- Review only. Do not freeze the month or invoice the branch in this phase

### 10.5 Sydney readiness

Sydney already exists on live as a branch record.

Now:

- It appears in branch dropdowns
- Incomplete files can assign records to Sydney
- Monthly report includes Sydney
- Principal can be selected once a Sydney MARA agent is on staff
- Sydney still shares the current CRM until walls go up

Do not switch on isolation just because Sydney exists.

### 10.6 Out of scope for this phase

- Branch walls on lists, search, portal, emails, and accounts
- Transfer inbox
- Basic-detail import
- Closing India and Remote
- Per-branch invoice numbering
- Per-branch portal
- Changing Super Admin access
- Adelaide old-book freeze and new Adelaide accounts

### 10.7 Prep build order

1. Migration: `admins.office_id` for leads, `branches.principal_staff_id`
2. Lead branch field on create/edit/detail. Conversion copies the lead branch onto the first matter. New matters keep their own branch.
3. Backfill current leads to Melbourne. Leave client branch on matters.
4. Incomplete files list with assign-branch actions
5. Principal MARA dropdown on branch create/edit
6. Monthly report in Admin Console
7. Tests for incomplete-file queries, lead branch save, principal MARA validation, and monthly totals by office

Tests must use PHPUnit with sqlite `:memory:`. Do not use `RefreshDatabase`.
