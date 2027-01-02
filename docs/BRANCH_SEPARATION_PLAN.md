# Branch separation plan

Working notes for making each branch an independent CRM.

**Status:** prep tools are in the code. Catalogue copy commands are in the code. Walls are not switched on. Portal split is later.  
**Last updated:** 2 January 2027

Live working branches: **Melbourne**, **Adelaide**, **Sydney**. India and Remote are closed.

---

## 1. What we are doing now

Leave live lists, search, portal, invoices, teams, numbering, and staff access unchanged. Do not switch on branch walls yet.

### Copy catalogues onto each branch

Each branch keeps its own copy of:

- Cost agreement DOCX files
- CRM email templates
- Matter first-email templates
- Matter other-email templates
- First-email template images
- SMS templates
- Email labels
- Workflow stage checklists
- Workflow portal task lists
- Tags
- Form 956 PDF template
- Invoice header and logo, as a starting copy only
- Chatbot FAQs
- Agent details used on Form 956
- Mailbox signatures, kept with that branch’s mailbox

These stay shared:

- Matter types
- Workflows and stages
- Document checklists
- Personal document types
- Visa document types
- Nomination document types
- Staff roles
- Country lists
- Occupation lists
- Other lookup lists that are the same for every branch

Copy commands, after the catalogue `office_id` migrations are applied:

```bash
php artisan branch:copy-melbourne-catalogues --dry-run
php artisan branch:copy-melbourne-catalogues
php artisan agreements:copy-melbourne-templates
php artisan branch:copy-catalogues-from-melbourne --branch=Adelaide --dry-run
php artisan branch:copy-catalogues-from-melbourne --branch=Sydney --dry-run
php artisan branch:copy-catalogues-from-melbourne --all
```

`branch:copy-melbourne-catalogues` assigns the current shared rows to Melbourne and copies Melbourne files into the Melbourne folders. `branch:copy-catalogues-from-melbourne` then copies those Melbourne catalogues to Adelaide and Sydney. Mailboxes, SMS sender IDs, Hubdoc, booking, and check-in are set up by hand and are not copied.

Cost agreements: each branch has its own DOCX copies under `storage/app/templates/{branch}`. For now those copies start as the current Melbourne documents. Later each branch edits its own copies.

### Current checklist

Do these now. Tick an item only when it is done on the live CRM.

1. [ ] Apply the December branch-prep migrations on live, if they are not already there.
2. [ ] Apply the catalogue `office_id` and per-branch uniqueness migrations.
3. [ ] Copy the current catalogues onto Melbourne.
4. [ ] Copy the Melbourne catalogues to Adelaide and Sydney.
5. [ ] Refresh the live cleanup counts.
6. [ ] Assign undefined offices to Melbourne by default: empty, old office `4`, India, Remote, or any office that is not a working branch.
7. [ ] Clean remaining live incomplete files: staff, leads, matters, money, and clients with no matter.
8. [ ] Choose a principal MARA agent for Melbourne, Adelaide, and Sydney.
9. [ ] Generate monthly earnings reports by matter office, for review only.
10. [ ] Set up Adelaide as its own firm: staff, principal, teams, mailbox, SMS, templates, invoice header.
11. [ ] Set up Sydney as its own firm: staff, principal, teams, mailbox, SMS, templates, invoice header.
12. [ ] Make email and phone uniqueness per branch.
13. [ ] Split dual-branch clients into one client file per branch. Keep each appointment with the booked office’s client file.
14. [ ] Give each branch its own invoice and receipt numbers.
15. [ ] Tag every booking and booking calendar with `office_id`. Adelaide location goes to Adelaide. Everything else currently goes to Melbourne.
16. [ ] Make new website bookings write `office_id` when they sync in. A phone or video booking belongs to the booked office.
17. [ ] Point check-in and the check-in webhook at the branch that received the visitor.

### Already done

- [x] Lead branch field, with current leads backfilled to Melbourne
- [x] Incomplete files list in Admin Console
- [x] Principal MARA agent on branch create/edit
- [x] Monthly earnings review report in Admin Console
- [x] Isolation stays off in this prep phase
- [x] India and Remote records moved to Melbourne, then those branches closed. Production was already done. Local `bansallaw_crm_local` was closed on 2 January 2027.
- [x] Sydney office record exists on live. It is not yet an independent CRM.
- [x] Undefined offices default to Melbourne in the code.
- [x] Per-branch cost agreement folders, with Melbourne fallback while a branch copy is missing.
- [x] Catalogue copy commands for Melbourne, then Adelaide and Sydney.

### Local copy note, 2 January 2027

The working local CRM database `bansallaw_crm_local` is not the production snapshot. Only Melbourne remains locally. Prep migrations were applied, empty offices were moved to Melbourne, and Arun Bansal was set as local Melbourne principal. One local client, Ravneet Rattan, still has no matter.

Live CRM has three branches: Sydney, Adelaide, and Melbourne. Principal MARA agent is still N/A on all three live branches. Cleanup counts later in this file remain the earlier live snapshot until they are refreshed from production.

The current Melbourne `Service_Agreement_*.docx` files are not on this local machine. Catalogue copy commands were not run against the live CRM from here.

Sydney prep on this local copy is recorded at the bottom of this file.

---

## 2. Objectives

Each branch works as its own CRM on the same server and the same database.

- A branch cannot see another branch’s data.
- Teams, staff, leads, files, emails, and accounts belong to one branch.
- A client’s branch comes from each matter. A lead has its own branch, because a lead has no matter yet.
- The same person at two branches is two client files.
- Nothing operational is shared: no shared teams, no staff on another branch’s files, no shared accounting.
- The platform owner receives a monthly earnings report for each branch and invoices that branch.
- Independence is enforced by branch walls in the software.
- Melbourne, Adelaide, and Sydney are the working branches. India and Remote stay closed.

Valid working branches on live, as of 2 January 2027:

| Branch | Live snapshot ID |
|--------|------------------|
| Melbourne | 6 |
| Adelaide | 7 |
| Sydney | office record exists |

These IDs are from the live snapshot. A local or restored database may use different IDs. Match branches by name when checking a non-live copy.

The client portal can stay shared for now. Portal screens already follow the selected matter. A separate portal per branch is a later branding and login choice, not a wall requirement.

---

## 3. Detail about the current work

### Prep on the live CRM

Leave live lists, search, portal, invoices, and staff access unchanged.

Prep tools already in Admin Console:

- Lead branch field
- Incomplete files
- Principal MARA agent on branch create/edit
- Monthly earnings review report

Undefined office means empty, `0`, old office `4`, India, Remote, or any office that is not Melbourne, Adelaide, or Sydney. Those records default to Melbourne.

A lead has no matter yet, so a lead has its own `admins.office_id`. Current leads stay with Melbourne. After go-live, a lead belongs to the branch that creates it. On conversion, that branch is copied onto the first matter.

A client does not get one branch on the person record. Client branch lives on each matter. Until isolation, one person can stay as one file, with each matter tagged to its branch.

Incomplete files is the working cleanup queue:

| Type | Incomplete when |
|------|-----------------|
| Lead | `admins.office_id` is empty or not a working branch |
| Matter | `client_matters.office_id` is empty, old office `4`, or a closed office |
| Dual-branch client | matters exist in more than one office |
| Client with no matter | no matter exists, so there is no matter branch to follow |
| Staff | `staff.office_id` is empty |
| Money | invoice or fee-transfer row whose matter has no office |

Assign a branch on leads, matters, and staff. Dual-branch clients stay listed until the split step.

Principal MARA rules:

- One principal per branch
- Dropdown shows only active staff with `is_migration_agent = 1` and `staff.office_id` equal to that branch
- Add the MARA agent to the branch first, then choose the principal
- Saving the principal does not change live access in this phase

The monthly report is review only. It attributes money by matter office and shows a **No office** row. Do not freeze the month or invoice a branch yet.

From the live database at the time of the December 2026 note:

- 91 clients already have matters in more than one branch
- 220 matters have no office
- 3 staff have no office
- 1 matter still points at old office `4`
- 3,322 leads are unassigned
- 390 invoice lines ($243,284) and 166 fee transfers ($181,873) sit on matters with no office

Refresh these counts from live before cutover.

### Adelaide and Sydney as their own firms

Creating a branch today only saves the office record. Sydney already exists on live as that kind of record. It is not yet an independent CRM.

Each of Adelaide and Sydney needs:

- Principal MARA agent
- Staff who belong only to that branch
- Its own teams
- Mailbox, SMS, templates, invoice header
- Booking and check-in for that branch

Melbourne already has most of the live setup. Current teams move to Melbourne. After separation, each branch creates its own teams.

A new branch starts clean. It has no Adelaide-style accounting run-off.

Portal address is not part of this setup. Look at the portal later.

People still set up mailbox, SMS, invoice header, Hubdoc, booking, and check-in by hand.

### Per-branch uniqueness and numbering

Today `admins.email` is unique across the whole CRM. That check must become per branch before isolation. The same person can then exist in two branches with the same email, because those are two separate businesses.

Each branch later gets its own invoice and receipt numbers, for example `MEL-INV-0001` and `ADL-INV-0001`.

### Booking, calendars, and check-in

Tag every `booking_appointments` and `appointment_consultants` row with `office_id`. Adelaide location goes to Adelaide. Everything else currently goes to Melbourne.

New website bookings must write `office_id` when they sync in. Location stays the public booking hint. The branch owner is `office_id`.

A phone or video booking belongs to the booked office. A Melbourne phone booking stays with Melbourne, even if the client later has an Adelaide matter.

Check-in and the check-in webhook belong to the branch that received the visitor. A new lead created at Adelaide check-in belongs to Adelaide.

Leave live calendar lists unchanged until cutover.

### Split dual-branch clients

If one client has matters in more than one branch, split that person into one client record per branch before walls go up.

- Each branch keeps its own matters, documents, emails, and notes
- After the split, the same person dealing with two branches is two client files
- Company clients follow the same rule
- Each appointment stays with the booked office’s client file

Two controlled exceptions come later:

1. Basic-detail import: identity only
2. Transfer: frozen pack after the owner branch closes the work

### Later, when opening another new branch

1. Create the branch.
2. Let the platform open the empty independent CRM automatically, once that provision exists.
3. Add staff, then choose the principal MARA agent.
4. Set mailbox, SMS, invoice header, Hubdoc, booking, and check-in by hand.
5. Copy catalogues from Melbourne, then let the new branch edit its own copies.
6. Portal split stays later unless it has already been decided.

---

## 4. Issues or questions for the current work

Tackle these one by one:

1. **Live cleanup counts:** refresh staff, leads, matters, dual-branch clients, clients with no matter, and money with no office from the live CRM.
2. **Live principals:** Melbourne, Adelaide, and Sydney still show Principal MARA as N/A. Choose each principal from active MARA agents in that branch.
3. **Clients with no matter:** assign a branch, or open a matter, before walls. Local leftover: Ravneet Rattan.
4. **Melbourne agreement files:** the current `Service_Agreement_*.docx` set is not on this local machine. Copy from the live CRM or the machine that holds those files.
5. **Sydney independence:** the office record is already on live. Confirm when Sydney should run as its own CRM, after catalogues are copied.
6. **Client portal:** look at this later. Confirm whether one shared portal is enough after the dual-branch split, or whether each branch later needs its own portal address.
7. **Public intake:** address ranges are not strict yet. Confirm whether VIC / SA / NSW-Canberra routing should become strict at go-live.
8. **Current Melbourne leads:** confirm the auto-transfer rule still applies to Adelaide and Sydney requests.
9. **Basic-detail import:** confirm whether family names are included.

### Decisions already locked

| Topic | Decision |
|-------|----------|
| Platform shape | Independent branch CRMs on the same server and database. Walls are enforced in the software. |
| Valid branches | Melbourne, Adelaide, and Sydney. India and Remote are closed. |
| Branch data | Fully separate. No shared teams, staff, clients, emails, or accounts. |
| Same client at two branches | Two independent records. Each branch sees the client as its own. |
| Client branch | Branch lives on each matter. |
| Lead branch | Leads have their own `office_id`. Current leads stay with Melbourne. |
| Undefined office | Defaults to Melbourne. |
| Basic-detail import | Closed request. Owner branch matches. Copies identity only. |
| New branch accounts | Clean start. No run-off. |
| Transfer approval | Owner branch approves. At first only the principal MARA agent. |
| Client portal | Keep the current shared, matter-wise portal for now. Separate portal per branch is later. |
| Create branch today | Saves the office record only. Does not open an independent CRM. |
| Cost agreements | Each branch has its own agreement documents. Start by copying the current Melbourne files. Later each branch edits its own copies. |
| Branch catalogues | Each branch keeps its own email templates, SMS templates, first-email images, labels, stage checklists, portal task lists, tags, Form 956 template, invoice header, chatbot FAQs, agent details, and mailbox signatures. |
| Shared catalogues | Matter types, workflows and stages, document checklists, personal/visa/nomination document types, staff roles, country lists, and occupation lists stay shared. |
| Invoice and receipt numbers | Each branch gets its own invoice and receipt numbers. |
| Booking office | Every booking and booking calendar has an `office_id`. New website bookings write that office on sync. |
| Phone and video bookings | Belong to the booked office. |
| Dual-branch appointments | After the client split, each appointment stays with the booked office’s client file. |
| Check-in | Check-in and the check-in webhook belong to the branch that received the visitor. |
| Legal CRM | Totally separate from this CRM. |

---

## 5. Cutoff date and cutover

These steps wait until the current catalogue copy, cleanup, and firm setup are done. Do not switch them on during prep.

### Cutoff checklist

18. [ ] Lock Adelaide accounting run-off: wall date, who can post to the old book, and how run-off fees appear on the monthly report.
19. [ ] Freeze the old Adelaide accounting book. Open new Adelaide accounts for new work. Keep old Adelaide clients and money on the previous arrangement until those matters finish.
20. [ ] Switch on branch walls on lists, search, files, emails, inbox, SMS, accounts, dashboards, and exports.
21. [ ] Switch on calendar walls. Each branch sees only its own calendars, booking lists, and check-in. Melbourne cannot see Adelaide or Sydney calendars. Adelaide cannot see Melbourne or Sydney calendars. Sydney cannot see Melbourne or Adelaide calendars.
22. [ ] Make Super Admin and principal access branch-only.
23. [ ] Freeze monthly reports on the Melbourne-time month close, then decide the earnings base and platform fee.
24. [ ] Build the transfer inbox.
25. [ ] Build basic-detail import.
26. [ ] Look at the client portal later. Keep the current shared portal for now. The portal is already matter-wise.

### Lock Adelaide run-off

When the walls go up for Adelaide:

1. Freeze the current accounting book for existing Adelaide clients and money.
2. Create a new Adelaide accounting section.
3. Professional-fee reporting for new Adelaide work uses the new book.
4. Old Adelaide clients and money keep the previous arrangement until those matters finish.
5. Sydney and any later new branch start with their own accounts from day one.

| Work | Accounts | Professional-fee reporting |
|------|----------|----------------------------|
| Adelaide matter already open at wall date | Old frozen book, previous arrangement | Old run-off until that matter finishes |
| New Adelaide matter after wall date | New Adelaide accounts | New Adelaide reporting |
| Melbourne matter | Current Melbourne books | Current Melbourne reporting |
| Sydney | Sydney’s own new accounts | Sydney’s own reporting |

The freeze is on the old ledger. Old Adelaide matters still need deposits, invoices, fee transfers, refunds, and leftover trust settled until they close. Those postings stay on the old book.

Money follows the matter’s branch. One payment is not split across branches.

### Cutover and walls

Give every staff member, lead, matter, invoice, and receipt a branch owner.

Then enforce branch isolation on lists, search, files, emails, inbox, SMS, accounts, dashboards, and exports. A missed branch filter is a leak.

Calendar walls go up in the same cutover. Leave the current shared calendar switcher unchanged until then.

After calendar walls:

- Melbourne staff see Melbourne calendars only: JRP, Education, Vijay, Ajay, and Arun
- Adelaide staff see Adelaide calendars only: Adelaide and Adelaide Education
- Sydney staff see Sydney calendars only, once Sydney booking is set up
- Dashboard calendar, booking calendar, appointment lists, and consultant transfer lists follow the same branch
- Office check-in shows that branch’s appointments only
- Phone and video bookings stay with the booked office

Until cutover, every staff member can still open the shared calendars.

Each branch has a principal MARA agent. That person is super admin for that branch only. Under them sit admin and normal staff access.

There is no platform support access into a branch CRM at this stage. The platform owner receives monthly reports and invoices the branch.

Public intake can use address as a default hint:

- VIC belongs to Melbourne
- SA belongs to Adelaide
- NSW and Canberra belong to Sydney

These ranges are not strict yet. Staff can still set or change the branch. Until isolation, public enquiry still writes new leads to Melbourne.

Legal CRM stays totally separate from this CRM.

### What must follow the branch when walls go up

- Staff, teams, principal
- Leads, clients, companies, matters
- Notes, documents, checklists, appointments
- Family members, related files, conflict parties, merge
- Accounts: invoices, receipts, client funds, fee transfers, refunds, numbering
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
- Super Admin / full-CRM access

The client portal must still show only that branch’s client file and matters. A separate portal product is later.

### Monthly reports and platform fee

Each branch already records money against a matter, and the matter already has an office.

All-time totals attributed by matter office, at the time of the December 2026 note:

| Branch | Invoiced | Fees transferred | Client deposits |
|--------|----------|------------------|-----------------|
| Melbourne | $9,118,124 | $8,657,950 | $9,497,056 |
| Adelaide | $4,036,981 | $3,847,200 | $4,064,095 |
| India | $44,779 | $44,117 | $48,684 |
| No office on the matter | $243,284 | $181,873 | $235,098 |

Until the earnings base is decided, monthly reports should show invoiced, fees collected, and client deposits side by side, plus GST, disbursements, and leftover trust.

Month close:

- Timezone: Australia/Melbourne
- Period: calendar month
- Close: 1st of the next month
- After close, the month is frozen
- Voids or corrections after close go on the next month

### Transfer and basic-detail import

Transfer is branch level. The owner branch approves or rejects. The receiving branch cannot browse the source CRM.

- Leads created after go-live: owner branch approves
- Current Melbourne leads: the other branch request auto-transfers with a note
- Clients: owner branch completes the transfer checklist and closes every matter in that branch, then transfers
- Source keeps a frozen **Transferred** record
- Destination works from the frozen copy

At first only the principal MARA agent can approve. Later, other staff in that branch can be given this permission.

Basic-detail import copies identity only: name, date of birth, gender, phone, email, address, passport number and country. Family names wait for confirmation. It does not copy notes, emails, documents, matters, accounts, portal history, or checklists.

Closed path:

1. The requesting branch enters name, email, and phone.
2. The request goes to the owner branch.
3. The owner branch matches inside its own CRM.
4. If approved, the requesting branch receives a new client file with basic details only.
5. If there is no match, the requesting branch is told only **not found**.

Transfer matching uses the same rule. More than one match: the principal chooses the file.

Client transfer checklist, draft only:

- Cost agreement completed
- Invoices raised and settled, or the outstanding position recorded
- Money transfer completed
- Client notified
- Required documents and checklists done
- Agreement / Form 956 status recorded
- Matter closed with an outcome
- Accounts summary frozen for the receiving branch

2,324 clients currently have more than one open matter. Client transfer stays blocked until every matter belonging to the owner branch is closed.

Account settlement on client transfer is not locked yet. A transfer start date will be set first.

### Client portal, later

Keep the current shared portal for now.

The portal is already matter-wise for dashboard, billing, documents, and messages. Login is still by client email, against one client record. After dual-branch clients are split, that login opens one branch’s client file, and that file’s matters already belong to one branch.

A separate portal per branch can be looked at later, if each branch needs its own portal address or branding. Walls do not wait for that.

### Cutoff questions still open

1. **Adelaide run-off wall date**, who can post to the old book, and how run-off fees appear on the monthly report.
2. **New matter on an old Adelaide client:** new work after the wall date should use the new Adelaide accounts. Confirm that rule.
3. **Earnings base, GST, and platform fee:** generate monthly reports first, then decide.
4. **Go-live date:** start isolation as soon as the no-disruption prep is done and walls can be switched on safely.
5. **Transfer start date and account settlement:** set the date first, then confirm how unpaid invoices or leftover trust money are settled.
6. **Client transfer checklist:** draft items are listed above. Update the list when the close-out steps are confirmed.

### Cutoff decisions already locked

| Topic | Decision |
|-------|----------|
| Adelaide accounts | Freeze the old book at wall date. New Adelaide accounts for new work. Old Adelaide work stays on the previous arrangement until those matters finish. |
| Monthly billing | Platform owner invoices each branch from a monthly earnings report. |
| Month close | Australia/Melbourne timezone. Calendar month. Close on the 1st of the next month. |
| Calendars | After walls, each branch sees only its own calendars. Melbourne cannot see Adelaide calendars. Adelaide cannot see Melbourne calendars. Switch this on at cutover, not during prep. |

---

## 6. Sydney, opening February 2027

Sydney opens in February. Create the Sydney firm now. Keep Melbourne access until the walls go up.

This is prep. Live lists, search, portal, invoices, teams, numbering, and staff access stay unchanged. Do not switch on branch walls for Sydney in January.

### Decision

| Topic | Decision |
|-------|----------|
| When to create Sydney | Now, in January, so February is an opening. |
| Melbourne access | Melbourne can still see and work Sydney setup and Sydney files until walls. |
| Walls | Stay off until cutover. Do not hide Sydney from Melbourne during prep. |
| Accounts | Sydney starts clean, with its own accounts from day one. No Adelaide-style run-off. |
| Catalogues | Copy Melbourne catalogues to Sydney now. Sydney edits its own copies later. |
| Firm setup by hand | Staff, principal MARA, address, mailbox, SMS, Hubdoc, booking, and check-in. |
| Opening vs independence | Creating Sydney now does not make it an independent CRM. Independence starts when walls go up. |

If Sydney takes real clients in February and walls are still down, Melbourne can still see those clients. That is acceptable for a short handover. It is not yet an independent Sydney CRM. If the February opening is meant to be independent, walls need to be ready by then.

### Create now

1. Keep the Sydney office record.
2. Copy Melbourne catalogues to Sydney.
3. Add Sydney staff, then choose the principal MARA agent from those staff.
4. Fill Sydney address, phone, invoice header, mailbox, SMS sender, and Hubdoc.
5. Create a Sydney team.
6. Add a Sydney booking consultant and point check-in at Sydney.
7. Tag Sydney leads, matters, bookings, and calendars with the Sydney office.
8. Give Sydney its own invoice and receipt numbers when that numbering work is ready.

### Keep shared until walls

- Lists, search, files, emails, calendars, and staff access stay as they are today.
- Melbourne can still open Sydney setup and Sydney files.
- Super Admin still sees the whole CRM.
- Public enquiry can keep writing new leads to Melbourne until isolation.

### Hold until February / cutover

- Do not switch on branch walls just because Sydney is provisioned.
- Do not hide Sydney calendars, inbox, or files from Melbourne yet.
- Do not treat Sydney as independent for access, numbering freeze, or monthly branch invoices until walls.

### Local copy, 2 January 2027

Working local database: `bansallaw_crm_local`. The app `.env` currently points at `migration_manager_crm_local4`, which has no branch tables.

Done on `bansallaw_crm_local`:

- [x] Applied the pending branch-prep catalogue and setup migrations. Unrelated pending migrations were left alone.
- [x] Assigned the 12 current mailboxes to Melbourne.
- [x] Created the Sydney office record. Local ID is `4`. Live IDs may differ; match by name.
- [x] Assigned current SMS templates and email labels to Melbourne.
- [x] Copied those Melbourne SMS templates and email labels to Sydney. Sydney now has 11 SMS templates and 4 email labels.
- [x] Walls remain off. Melbourne staff can still see Sydney.

Still needed locally, and on live:

- [ ] Sydney staff. Local Sydney currently has no staff.
- [ ] Sydney principal MARA agent. Choose after a MARA agent belongs to Sydney.
- [ ] Sydney address, phone, invoice header, mailbox, SMS sender, and Hubdoc.
- [ ] Sydney team. The local `teams` table was created empty.
- [ ] Sydney booking consultant and check-in.
- [ ] Cost agreement DOCX files, Form 956 PDF, tags, workflow checklists, portal task lists, chatbot FAQs, and agent details. Those sources are missing on this local machine.
- [ ] Live Sydney setup. The live office record already exists. Copy catalogues and complete firm setup on live from the live CRM.

Live Sydney office record exists. It is not yet an independent CRM.
