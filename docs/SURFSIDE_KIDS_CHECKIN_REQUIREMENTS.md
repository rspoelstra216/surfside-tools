# Surfside Kids Check-In
## Project requirements and development roadmap

**Date:** December 4, 2026  
**Status:** Requirements baseline — pre-development  
**Primary project:** Surfside Tools  
**Companion components:** Surfside App and Surfside Print Service

## 1. Purpose and scope

Replace KidCheck with an integrated Surfside children's ministry check-in and attendance system. Prioritize a simple parent experience, safe child release, reliable label printing, and practical volunteer workflows. Use existing Surfside infrastructure rather than introducing a separate church management platform.

The system will initially serve Nursery, Kids Cove, and Youth Group. It will support families using the Surfside app, families using a mobile browser without an app account, and visitors or people without smartphones using a station tablet. Historical KidCheck attendance will not be migrated.

### Design principles

- QR-first, universal family check-in: one scan at a station can check in all selected children, even when their ministries meet in separate buildings.
- Reuse My Surfside authentication, Surfside Tools Staff Access, calendar, integrations, and notifications where appropriate.
- One authoritative backend and one implementation of each core business rule.
- Keep child safety, access control, and operational reliability ahead of convenience when they conflict.
- Replace dedicated check-in laptops with tablets and network printers when the replacement is proven reliable.
- Preserve a workable manual process for outages.
- Develop in small, independently testable PRs; no unrelated cleanup or overlapping replacement modules.

## 2. Architecture and component ownership

**Confirmed:** The WordPress component will be built into Surfside Tools, not as a separate WordPress plugin.

| Component | Responsibility |
|---|---|
| Surfside Tools | Authoritative family, child, guardian, restriction, attendance, session, station, print-job and audit records; protected APIs; staff interfaces; browser registration and check-in; integrations |
| Surfside App | My Family, authenticated express check-in, digital claim tags, volunteer operations and parent notifications |
| Surfside Print Service | Independent Mac-based background process for retrieving jobs and printing to assigned printers; proposed separate repository |
| Firebase | Existing app identity/authentication; account linkage to authorized family records |
| Twilio | Proposed SMS transport and phone verification; shared Tools integration |
| Brother QL-820NWBc | Target network label printer at each station |

Implement the children's ministry feature as a self-contained Tools module with dedicated database tables, explicit capabilities, protected REST routes, and administrative/staff pages using the existing design system. A module-level enable/disable setting is proposed; disabling must not silently delete records or disrupt other modules.

Database migrations and page provisioning must run at explicit install/upgrade/administrative lifecycle points, not on ordinary public requests. Do not add global repair hooks, post-render compatibility layers, or redundant identity systems. Keep print transport separate from label/business logic. Verify actual repository conventions and interfaces before implementing.

## 3. Families and My Surfside

### Confirmed requirements

- Self-registration without staff approval for standard family registration.
- My Family within My Surfside, available to authenticated parents without phone-number lookup or additional sign-in.
- Multiple guardians may link their separate Surfside accounts to shared family/child records through invitations or staff assistance.
- Personal prayer requests, saved Scripture, preferences, and other individual My Surfside information remain separate.
- Families can exist without a Surfside app account; mobile-browser registration and verification are supported.
- Staff can assist with registration and management.

### Proposed record contents

| Family / guardian | Child |
|---|---|
| Family name; guardian names, relationships and contact details; emergency contacts; linked accounts | First/last/preferred name; date of birth; grade; ministry group; allergies; medical information; special care instructions |
| Guardian roles and child-specific authorization relationships | Child-specific authorized pickup people and restricted individuals |

Family membership must not by itself grant access to every child or every guardian's private information. Invitations and links to existing or imported profiles require proof of authorization, not merely knowing a phone number or name. Design for blended families and separate households without duplicating authoritative child records. Staff-assisted recovery and disputed linkage need defined verification procedures.

## 4. Guardian authorization and safety

Distinguish primary guardians, authorized pickup individuals, emergency contacts, and restricted individuals (the restricted pickup list). Emergency contact status does not confer pickup permission. Check-in/pickup authorization is child-specific; pickup-only access does not imply family administration access.

- Authorized parents may add ordinary pickup individuals and restrictions. A restriction takes effect immediately.
- Removal of a restriction requires designated children's ministry administrator approval; parents may submit a request through My Surfside.
- Restricted status overrides otherwise granted permissions, even if someone presents a valid claim tag.
- Restricted records may contain name, relationship, optional identifying photo and confidential notes for authorized staff.
- A distinct safety icon appears on affected child labels and staff rosters. Do not print the restricted person's identity or confidential details on the label.
- Check-out presents a prominent warning; verify identity and authorization before release. A matching family code is not proof of pickup authorization in a restricted or disputed case.
- Audit guardian and restriction changes, approval decisions and relevant overrides. Preserve restrictions against indirect removal through account relinking or profile edits.

**Design detail to validate:** formal staff escalation/identity verification procedures, especially custody disputes, compromised credentials, and lost claim tags. Notifications of safety changes must not disclose information to a restricted person or unsafe recipient.

## 5. Parent and visitor check-in

### App express check-in

1. Open Children's Check-In from My Surfside.
2. Select children and the applicable service/session. Choose whether to print the guardian claim tag.
3. Prepare check-in before arrival if desired; preparation is not attendance.
4. At church, scan the station QR code. A valid prepared check-in completes immediately without another confirmation screen.
5. Child labels and the optional guardian tag print at that station. Show the digital claim tag and accurate check-in/printing status in the app.

If no check-in has been prepared, the same scan opens the app's check-in flow. Select children and confirm once; no repeat scan if the station authorization remains valid.

### Mobile web and kiosk

- The same QR code opens a mobile web check-in flow for people without the app. Returning families verify their identity, select children and complete check-in. New families self-register without creating a Surfside account.
- Phone verification is planned for account-free access; offer optional account linkage later.
- Station tablets also provide interactive check-in for people without smartphones, with appropriate verification or staff assistance when they cannot receive a verification code.
- Kiosk sessions must clear all family information, credentials and receipts upon completion, cancellation or inactivity. No public family directory or unrestricted phone-number lookup.
- Digital claim tags are also available for browser check-ins through an appropriately protected session/recovery flow.

### QR and attendance behavior

- Station QR codes rotate and expire; they identify/authorize a station, not a family, and contain no child information.
- One universal check-in may print all selected children's labels at any enabled universal station, even when ministries meet in different buildings. Optional station group restrictions may be configured if needed.
- Verify authorization, session, group eligibility/availability and existing attendance on the server. Prevent duplicate check-ins and unintended reprints from repeated scans or network retries.
- Separate family check-in from actual classroom arrival/handoff verification where needed. A label printed in another building does not establish that the child is in the care of a ministry volunteer.
- QR freshness reduces remote misuse but does not by itself prove physical presence; do not rely on QR possession as a child safety credential.

## 6. Labels and claim tags

- One unique, unpredictable security code per family per service session, unique among active check-ins in the relevant scope. All applicable children share that code, including siblings checked in separately during the same session.
- One child label for every selected child in a label-required ministry.
- One guardian claim tag per family check-in, printed only if requested; digital claim tag available for applicable families.
- Child label: name, ministry group, service/session identifier, family security code, prominent relevant allergy information, birthday cake icon when applicable, and distinctive pickup-restriction icon when applicable.
- Guardian tag: human-readable code, scannable QR, minimal session information. No sensitive medical or custody details.
- Reprints retain the original code; reprints are authorized and audited. Do not create another attendance record.
- Use consistent monochrome graphical icons rather than relying on emoji fonts. Brother black/red stock may be used if testing supports readability and cost; color must not be the only warning signal.
- Proposed birthday window: upcoming seven days, configurable. Exact label size, layout, allergy overflow behavior, and stock remain to be tested. Critical warnings must not disappear through truncation; staff roster contains complete authorized care information.
- The guardian QR must use a scoped, non-guessable token rather than expose sensitive information. Claim tag possession alone never overrides restrictions or authorization rules.

## 7. Printers, network and physical stations

### Confirmed direction

Two check-in locations currently use separate laptops and USB DYMO printers. Replace them, once validated, with Brother QL-820NWBc network printers and browser-based tablets displaying rotating QR codes, instructions, printer status, and interactive kiosk access.

The Mac mini is intended to host a separate Surfside Print Service process alongside the planned audio analysis system. Wi-Fi is the expected printer transport; Ethernet is not practical at the station locations. Prefer network segregation if feasible, but the final network placement is not settled. Nursery and Kids Cove may be in separate buildings.

Each station has a configurable name, physical location, assigned printer, enabled state, supported groups and QR-only/interactive mode. Stations are independent of ministry group records.

### Proposed print service behavior

- Authenticated outbound HTTPS connection to the Tools print queue; no public inbound printer or print-agent endpoint.
- Persistent job identifiers, station/printer assignment, queue status, limited retries and explicit handling of uncertain print results.
- Background startup/restart, health heartbeat, printer status as supported, useful staff error messages, controlled reprint or redirection to another station.
- Minimize sensitive print payloads, local retention and logging. Station/device credentials must be scoped and revocable.
- Do not report physical print success solely because a driver accepted a job. Distinguish queued, sent, failed and uncertain outcomes based on capabilities proven in testing.
- Prefer predictable IP addresses (e.g. DHCP reservations) and trusted printer access; avoid bridging the isolated audio network and general Wi-Fi or exposing printers to untrusted guest devices.

### Required hardware proof of concept

Validate one Brother before purchasing the second: Mac automation, label sizes and icons, black/red printing if desired, print latency, status capabilities, paper-out/recovery, interrupted jobs and Wi-Fi reconnection. Confirm that printers in both buildings can be reached by the Mac without unsafe network changes. If isolation or client isolation prevents access, resolve routing or use an appropriate site-local print agent rather than opening unrestricted access.

Keep current KidCheck/laptop/DYMO operations available during testing. Existing DYMO support in the new service is optional, not a committed production requirement.

## 8. Ministry groups and sessions

| Group | Eligibility guidance | Availability | Check-in / pickup policy |
|---|---|---|---|
| Nursery | Birth–age 5 | All services | Guardian check-in; child labels; verified guardian pickup |
| Kids Cove | Elementary and middle school | Applicable worship services; children begin in congregational worship | Guardian check-in; child labels; verified guardian pickup |
| Youth Group | Ages 13–18 | Saturday evening service | Youth self check-in/out; no printed labels or guardian claim tags; parent check-in optional |

Parents select ministry groups manually, with assignments remembered between visits and editable. Display age/grade guidance rather than hard-blocking overlapping eligibility. Administrators configure group names, guidance, locations, session participation, and label/pickup requirements. Capacity settings are optional.

Integrate with the existing Surfside calendar for regular service sessions and special events (e.g. VBS). Provide configurable opening windows and administrative open/close controls. Use distinct session identities for each occurrence. Staff control which groups participate in each session.

**Open implementation detail:** how Youth Group self-service establishes identity without creating inappropriate access to family data. An attendance-only flow is required; youth account creation is not assumed or required by this baseline.

## 9. Check-out and reconciliation

- Nursery and Kids Cove require volunteer-verified release. Scan printed/digital guardian claim QR or manually enter the family security code.
- Show the relevant children, pickup authorization and safety warnings; check out each child individually or in an authorized group action. One sibling's release does not release the others.
- Record release time, responsible volunteer and collecting guardian. Staff-assisted lost-tag handling must verify identity and authorization; do not bypass restrictions.
- Youth Group may self check out; no guardian tag or supervised release under its ordinary attendance policy. Establish staff escalation for any child-specific safety exception.
- End-of-service reconciliation identifies children with no recorded departure. Administrative closure is distinct from verified pickup; never automatically assert a child was safely released.
- Manual outage procedures must cover arrival, rosters, identity verification, pickup restrictions and later reconciliation. Do not rely solely on internet access or possession of a printed tag.

## 10. Staff dashboard and permissions

**Confirmed:** Two credential-based roles within existing Surfside Staff Access. No separate volunteer authentication system. Protect every operation server-side; hiding UI controls is insufficient.

| Capability | Administrator | Volunteer |
|---|---|---|
| Live rosters and operational safety information | Yes | Yes, within authorized operational scope |
| Check-in/out, assist registration and reprint labels | Yes | Yes |
| Contact parents and reconcile service attendance | Yes | Yes |
| Manage existing family records, guardian permissions, account links and family deletion | Yes | No, except explicitly permitted registration assistance |
| Approve restriction removal | Yes | No |
| Configure groups, sessions, stations and printers | Yes | No |
| Historical reporting, exports and audit logs | Yes | No |
| Development data cleanup and launch reset | Explicitly authorized administrators only | No |

Staff website provides management and operational interfaces. App provides mobile-friendly rosters, claim scanning, check-out, parent contact and other appropriate role-based functionality. Prefer minimum necessary access to children's records; use group/session scoping where practical without adding more roles.

Provide a dedicated Families management area accessible from the Kids staff dashboard for administrators. Consolidate existing family search, profile and contact edits, child/guardian membership and care management, child-specific permissions and restrictions, invitation issuance/cancellation and account linking/revocation/recovery. Add explicit deletion and duplicate-resolution workflows. Administrators need comprehensive corrective controls, including fixing mistaken account associations after identity review; ordinary volunteers must not receive these privileges. Preserve the distinction between linking an account and granting check-in, management or pickup permissions. Require appropriate confirmation and audit records for sensitive changes; never bypass current pickup restrictions or treat administrative closure as verified release. Reuse existing staff authorization and database services rather than create a separate management system.

Personal and church-owned device use can be supported subject to access policy. Avoid persistent sensitive data on personal devices; revoke access promptly when credentials/roles change. Final device policy and group-level access defaults need confirmation before rollout.

## 11. Notifications and SMS

- Reuse existing Surfside push notifications as primary parent communication.
- SMS via Twilio for parents without available push and appropriate fallback/escalation, with consent and applicable messaging requirements.
- Collect optional, explicit consent for children's ministry operational text messages in guardian registration/profile flows (app, mobile web and staff-assisted registration). Do not preselect consent or make routine messaging consent a condition of registration. Record consent per guardian and phone number, including timestamp, source and disclosure version; support withdrawal and opt-out handling, and require a fresh decision when the number changes. Do not treat phone verification as consent to ongoing messages. Keep marketing consent separate. Validate final disclosures and provider requirements before enabling SMS; use approved alternative contact methods when consent is absent or withdrawn.
- Use phone verification for account-free registration and returning families, with anti-abuse limits and secure account-linking procedures.
- Volunteer Contact Parent workflow includes configurable templates, custom messages and urgent requests. Prefer contacting the guardian responsible for the current check-in, subject to authorization and safety restrictions.
- Optional parent acknowledgment and checkout notifications; staff alerts for printer failure and unreconciled attendance.
- Distinguish notification delivery status from acknowledgment. Urgent situations require manual phone/in-person escalation when appropriate; SMS or push delivery is not guaranteed.
- Do not include sensitive medical, child safety or custody details in SMS or lock-screen notifications.
- Proposed shared Tools Integrations configuration for Twilio, usage monitoring, spending alerts, verification rate limits and restricted credentials.

Twilio is the preferred provider, not yet an activated service. Confirm current rates, fees, sender registration, nonprofit eligibility and verification configuration before subscribing. The earlier cost estimate was illustrative, not a budget commitment.

## 12. KidCheck migration, privacy and retention

- Migrate available family/child profiles and contact, allergy, care, authorization and restriction data where supported by the actual export.
- **Do not migrate historical attendance.** New Surfside attendance records begin with the new system.
- Securely match/verify family ownership before exposing imported records or linking accounts. Do not rely only on a matching phone number.
- Ask parents to review imported profiles at first use. Preserve safety restrictions pending administrator review.
- Inspect the real export format and identify missing fields before building the import. Use synthetic/redacted samples in development. Administrator-controlled import, validation, duplicate handling, dry run and reconciliation are proposed safeguards.
- Set retention and deletion procedures for family profiles, health information, restrictions, attendance, audit logs, print jobs and backups. No specific retention durations have been approved. Ensure deletion does not silently remove active safety restrictions or required records.
- Restrict API access, protect data in transit and at rest, keep credentials out of source control, and avoid collecting unnecessary information. Review privacy disclosures and applicable child-data obligations before launch.

### Dedicated reporting milestone

Reporting is a separate planned administrator-facing feature, not merely the live volunteer roster. Determine the actual reports, layout, filters, aggregation rules, export formats and access boundaries when this milestone begins. Potential scope includes attendance history by service/event, class and date range; unique children versus visits; trends; family participation; check-in/out and reconciliation; and operational exceptions. Exclude development records from production reports and minimize sensitive child information in exports. These examples are candidates, not a commitment to a specific report suite. No report implementation is authorized by this roadmap update.

### Pre-launch development database cleanup

Add a final, explicitly approved cleanup task before importing real KidCheck profiles or opening production registration. Remove all development/test families and test service/event occurrences, including their exclusively owned child/guardian records, care and permissions, test-only account bindings/invitations, attendance, security claims, audit records and print jobs/intents as appropriate. Inventory dependent records and identify development sessions explicitly: do not assume every existing session is disposable merely because its name resembles a test. Preview affected records/counts, take an appropriate backup, pause test check-ins and printing, reconcile outstanding print/attendance operations, and require explicit administrator confirmation before executing. Preserve shared or production data, ministry/class configuration, legitimate future calendar occurrences, station/printer settings and credentials, and unrelated My Surfside/Firebase accounts and content. Coordinate cleanup of development-only transient/session state and print-worker records where necessary without deleting active claims or jobs. Validate referential integrity, zero remaining test families/occurrences and no outstanding development attendance or queued jobs; regenerate legitimate service occurrences if needed. Define exact eligibility and deletion mechanics in the cleanup implementation PR; do not run a blanket table truncate or automatic cleanup. This task must occur after development acceptance tests and before real-data onboarding. If further testing occurs afterward, repeat the approved cleanup for the newly created test data only.

## 13. Proposed development roadmap

Phases are dependency-oriented, not necessarily one PR each. Validate requirements and inspect current repository interfaces before opening implementation PRs. Existing KidCheck remains operational until acceptance.

| Phase | Scope / exit criterion |
|---|---|
| 1. Printing proof of concept | One Brother and Mac service demonstrate reliable network printing, correct label formatting and failure handling |
| 2. Tools foundation | Self-contained module, schema/migrations, server-side permissions, protected API contracts, tests |
| 3. Family management | Self-registration, secure invitations/linkage, child profiles, guardian data; comprehensive administrator family management, account recovery/linking and safe deletion |
| 4. Safety | Child-specific authorization/restrictions, administrator approval, warning logic, audit trail |
| 5. Groups and sessions | Manual assignment, calendar integration, group policies and session lifecycle |
| 6. Web check-in and labels | Visitor/returning-family flows, claim codes, label templates and queue integration |
| 7. App integration | My Family, prepared check-in, deep links, digital claim tags |
| 8. QR station experience | Rotating tokens, station routing, kiosk fallback and printer health |
| 9. Volunteer operations | Arrival/attendance, pickup verification, Youth self-service, reconciliation |
| 10. Notifications | Push, Twilio verification and SMS, fallback/escalation, spending controls; deliver phone-based family linking as an early standalone Twilio milestone |
| 11. Reporting and administration | Dedicated reporting milestone (scope to be designed at that point); complete administrator family management and operational corrections |
| 12. Development data cleanup | Final approved removal of test families, test service/event occurrences and dependent development records before real-data onboarding |
| 13. Migration | Validated KidCheck profile import and safe ownership linkage; verified email and phone-based account linking available before imported families are invited to link |
| 14. Pilot and rollout | Parallel trial, volunteer training, outage drills, production acceptance and KidCheck retirement |

**Dependency clarification (updated December 10, 2026):** routine guest/returning check-in does not require SMS or a My Surfside account; review its limited authorization boundary before production. Deliver phone-based account linking as an early standalone Twilio milestone, before KidCheck import/onboarding and separate from general parent notifications. Phase 10 completes general notifications/SMS functionality. Printing proof of concept may be developed independently of Tools but must use only test data. No code or repository changes are authorized by this document alone.

### Critical acceptance scenarios

1. Existing authenticated parent prepares multiple children in different ministries, scans once, gets all required labels at that station, and sees one family claim code; no duplicate attendance or labels from a repeated scan.
2. First-time visitor registers and checks in without an app account; returning browser family verifies identity; kiosk clears personal data. Assisted path works without a smartphone.
3. Youth checks in/out independently, without generating labels or claim tags.
4. Allergy, birthday and restriction icons/alerts render legibly. Restricted pickup cannot be approved by a code match; administrator approval is required to remove restrictions.
5. Guardian checks out individual children at different ministries; roster and audit records correctly reflect release and outstanding children. Reconciliation does not imply verified release.
6. Two network printers route jobs to the correct station. Wi-Fi loss, paper-out, service restart and uncertain outcomes produce actionable status without silent duplicate printing.
7. Volunteer credentials permit operational tasks but deny administrator functions and unauthorized data access; family accounts cannot read other families' records.
8. Push/SMS unavailable or unacknowledged urgent contact produces an escalation path; no sensitive details appear in notification payloads.
9. Imported records preserve available safety data, are not exposed before ownership verification, and exclude historical attendance.
10. Internet or device outage can be handled using the approved manual safety process; later reconciliation preserves the distinction between recorded and unverified events.

## 14. Outstanding validation and implementation decisions

These are not blockers to adopting this requirements baseline, but must be settled before the affected functionality is released.

| Item | Status |
|---|---|
| Brother/Mac wireless print protocol, label stock and health/status support | Hardware proof of concept required |
| Network reachability across buildings and safe printer network placement | Site validation required |
| Actual KidCheck export coverage and data quality | Export inspection required |
| Exact family linking, verification, recovery and disputed-guardian procedures | Security design required |
| Youth identity and self-service implementation | Design required |
| Personal-device policy and volunteer group/session access boundaries | Operational decision required |
| Exact calendar mappings, session timing, station names and locations | Configuration decisions |
| Birthday window, code format, QR lifetime, claim recovery, label dimensions | Configurable/proposed defaults; finalize during design |
| Twilio pricing, eligibility, consent and sender setup | Verify before enrollment |
| Retention durations, backup and deletion policy, privacy review | Operational/privacy decision required |
| Administrative family deletion | Planned; define test-family cleanup and production retention safeguards before implementation |
| Offline/manual procedure, staff identity verification and release escalation | Agree and test before replacing KidCheck |

**Next recommended action:** validate the Mac/Brother printing path with one printer and synthetic labels. Do not start the full check-in implementation or retire KidCheck until the relevant design, permissions, and operational safeguards are established.

### Universal QR entry rollout — December 8, 2026

App PR #191 adds compatibility for the canonical HTTPS station URL. The Tools display switches to that URL on the canonical production origin only; other installations retain raw tokens. A valid scan exchanges the rotating token for a 15-minute HttpOnly, Secure station-only browser cookie, bound to the current station credential generation. The landing page removes the scan token from the visible URL and performs no family lookup, registration, attendance or printing. Routine check-in is planned without SMS/MFA; the authorization boundary for existing-family lookup remains to be designed before exposing any child information. Guest registration, browser completion, interactive kiosk and volunteer dashboard follow separately. No second QR scan within the valid browser session. CI and device verification pending.


### Print service operational alerts

Tools Admins may explicitly enable heartbeat email monitoring and designate an operations email in Surfside Kids > Settings > Print service alerts. Disabled by default; no congregation push messages. A one-minute WordPress scheduled check detects at least five minutes without an authenticated heartbeat, with an initial five-minute grace period after enabling or credential rotation. One email attempt per outage and one per confirmed recovery; the transition is persisted before sending to prevent duplicate or ambiguous retries. Last mail acceptance/failure is visible in settings. Disable alerts during maintenance and re-enable afterward. The service heartbeat and individual printer readiness remain separate: this alert does not establish printing readiness or detect individual printer failures.

Requires healthy WordPress cron, database advisory locking and outbound mail; scheduling may be delayed on low-traffic sites, and a complete website outage cannot be independently detected. Mail acceptance is not inbox delivery. No schema or Mac worker update. Live validation: enable using an explicit operations address, allow an initial monitoring check, stop the development worker for at least five minutes, verify one offline email, restart and confirm one recovery email, then verify no duplicates and disable if not needed. Never stop or replace a worker with unresolved print jobs. Temporary development Mac daemon remains disabled until background LAN connectivity is resolved; foreground operation is validated. Uninstall the daemon during permanent server migration, reconcile existing jobs and credentials before enabling the replacement.



### Browser phone lookup preview

The existing universal station QR now opens a phone entry form after the station-bound cookie exchange. US ten-digit phone numbers (including common formatting and optional +1) are normalized at lookup time. Match only existing test-family guardian membership records, with a maximum of two distinct matches to identify ambiguity. This preview does not alter guardian records or require a schema upgrade. The form POST requires the canonical HTTPS origin, valid unexpired station session and cookie-bound CSRF proof; submitted numbers are not included in URLs, responses, limiter keys or application diagnostic logs. Existing public IP throttling (60 attempts per 15 minutes) and a separate session bucket (10 attempts per 15-minute session) limit repeated lookups; these lightweight transient counters are not atomic under concurrent requests and are not identity authentication.

All public match outcomes display the same generic completion message, without names, family IDs, phone existence, or check-in authority. An authenticated Tools Admin testing the same page can see the category (one test family, no test family, or ambiguous). No attendance, printing, account linkage, guest registration or family editing. Staff can continue using the established app workflow. Next milestones: safe returning-family continuation, reusable guest registration, child selection and shared backend check-in/printing. Decide the minimal appropriate check-in-only verification before disclosing real children's records; do not require an app account or SMS for initial web check-in. At production scale use an indexed normalized lookup rather than relying on formatted-column matching.

Live acceptance: scan the current QR with an ordinary camera, enter a known test-family phone, an unmatched number and a formatted equivalent while authenticated as Tools Admin in the same browser. Verify match classification, and verify ordinary visitors cannot distinguish the outcomes. Check invalid format, expired station session, no new attendance or print jobs. Existing app QR workflow unchanged.

### Deferred alert enhancements

Allow multiple validated comma-separated operations email recipients in the print service alert settings. When Twilio is integrated, consider opt-in SMS delivery for operational offline/recovery alerts with the same incident suppression. Operational SMS is separate from parent phone lookup and is not a prerequisite for initial browser check-in.



### Browser returning-family confirmation preview

The first screen says “Enter your phone number to get started.” A unique test-family match routes directly to a single last-name field; accept the guardian's surname or an eligible child's surname. No match routes to the welcome screen: “Welcome to Surfside, we're glad you're here. Please take a few moments to tell us about your children.” The guest registration form and persistence are the next milestone, not implemented in this routing preview. Ambiguous numbers are not treated as unregistered; offer another phone number or volunteer assistance for this exception. No repeated guardian first name, child names or birth date. This replaces the five-field interim form following live user feedback. The station-bound candidate remains test-only and short-lived. Confirm one unambiguous guardian matching the phone and guardian or eligible child surname; do not disambiguate multiple matching guardians by their permissions. Require at least one eligible child with exclusive membership, current explicit guardian_checkin grant and no current restriction. Multiple eligible siblings are normal. No roster or attendance authority, child identifiers, profile edits, labels or print writes in this preview. First visit remains a registration placeholder. Phone and last name are low-assurance knowledge checks, not proof of identity; before enabling real family data and final check-in, review the minimal check-in-only access boundary and enforce eligibility at completion. No mandatory app, account or SMS; normal registration and check-in remain self-service.

Live acceptance: enter known test-family phone and associated guardian surname; confirm success. Try an incorrect surname and an unmatched number; neither may confirm. No attendance or labels. Next: child selection and self-service registration.

This routing preview intentionally reveals the match category for synthetic/test-family numbers after a valid station scan. No actual family records, names, contact fields or child roster are exposed. Before production, review the phone-existence disclosure and abuse controls. No new authentication, account or SMS requirement.


### Returning-family browser child selection preview

After phone and guardian/eligible-child surname confirmation, show only eligible children in the confirmed test family, with saved ministry assignments when available in an open session. Each child has a checkbox and ministry override. If multiple sessions are open, present the session name with its own selection form. Already recorded children are marked checked in and cannot be selected. If no session is open, explain that check-in is not currently available. A temporary server-side confirmation is bound to the station cookie, original guardian and original expiration, and is cleared by starting over or submitting a new valid phone lookup. Revalidate the phone/surname, exact guardian, current grants/restrictions, available sessions and ministries, and existing attendance before accepting the selection. No profile management, attendance write, claim, print job or persistent selection is produced. This is strictly a test-family preview; phone/surname is a low-assurance check and real-family access boundaries must be reviewed before production. The next milestone integrates the existing transactional check-in and printing flow without inventing a parent-account identity for browser users.

Live acceptance: open a development session, scan a fresh QR, confirm the test family, verify eligible children and saved ministries, select children, override one ministry, and press Continue. Expect selection confirmation only, with no attendance or print jobs. Repeat with no selection or an unavailable session. Guest registration remains pending.


### Browser check-in completion (test families)

The child selection screen has one final Check In button, without a separate confirmation or label-printing action. It submits to the existing transactional attendance repository through a distinct browser entry point. Revalidate station cookie expiry/signature and current station configuration under the credential/station locks; revalidate the confirmed family and guardian under the family lock and apply existing child grants, restrictions, session, ministry and duplicate rules. No Firebase identity is created for browser users; the existing non-null actor_firebase_hash column contains an empty string for these test browser records, while the actual matched guardian and station are recorded. The same transaction creates the existing automatic print intent for newly checked-in children requiring labels and one guardian tag for a pickup-required batch. Youth-only groups do not print labels. Repeated submissions use existing attendance idempotency and do not create another print intent. A committed attendance receipt is not proof of physical printing. An unavailable printer is handled by the existing queue/needs-printer workflow. No schema or worker update. CSS is content-versioned to avoid stale cached checkbox styles.

Live acceptance: use a fresh open development session with a paired station, available printer and running family worker. Confirm a test family, select children and ministries, press Check In once, verify attendance and actual labels including the guardian tag if required, then repeat the request or rescan and verify no duplicate attendance or print jobs. The existing 10-minute automatic promotion window still applies. Real-family enablement remains blocked pending production access/abuse-control review; guest registration and secure checkout remain separate milestones.


### Self-service web guest registration (test families)

An unmatched phone lookup automatically opens the welcome/registration form. The normalized phone is carried only in the short-lived station-bound transient for unmatched lookups, removed when registration succeeds or the session is reset/expired, and displayed read-only. Collect one parent/legal guardian's first and last name, optional email, and one to eight children with first/last name, optional preferred name, birth date, relationship, selected ministry, allergy status/details and optional medical notes. No grade, Firebase account, SMS, or second surname prompt. Use a simple parent/legal-guardian authority attestation for first-time registration. Unknown allergy information remains distinct from explicitly reported none.

Validate the station session, CSRF, phone-specific form proof, bounds and existing registration rules. Serialize browser registrations for the same normalized phone using a keyed DB advisory lock and recheck test-family phone candidates before writing. Do not attach to existing families, including ambiguous matches. New household, guardian, children, memberships, care, check-in grants and audit are one transactional write with connection marker and station revalidation before commit. No profile-management or pickup grants or Firebase binding. Replays do not create another household; if registration was committed but continuation is lost, start over with the same phone and use the returning route. Cross-channel registration/phone uniqueness and production privacy/rate limits remain future work; test-only restriction is unchanged.

After registration, establish the existing station-bound returning-family confirmation for that exact new guardian and render the same child selection screen. Check In records attendance and automatic label intents through the existing shared transaction. Registration itself does not record attendance or print labels. Test with two children, differing allergy statuses and ministries; confirm both labels and one guardian tag as appropriate, then rescan using the same phone/surname and confirm family reuse without duplicate records or labels. No database schema, app or print worker changes.

Infrastructure note: Dec 8, 2026 8:22–9:00 PM EST (Dec 9 01:22–02:00 UTC) repeated TLS handshake timeouts interrupted heartbeat delivery. Worker remained active, retried with bounded backoff, recovered without intervention, and offline/recovery emails were received. Hosting/network cause is unconfirmed; investigate separately without blocking feature development.


### Planned administrative feature: family deletion

Add a Delete family action to the authorized Tools family management interface, with a clear confirmation and an explanation of affected records. Support removal of obsolete development/test families first, including dependent child, guardian, care, permission and account-link records where exclusively owned by that family. Handle attendance, claim, print and audit records explicitly; do not leave orphaned references or delete shared records. Prevent deletion during active check-in, outstanding child pickup or unresolved print operations. For real families, define retention, archival/anonymization, restrictions, audit and backup handling before enabling permanent deletion; preserve records required for safety or applicable retention obligations. Invalidate family access and outstanding credentials when deletion is completed. No automatic expiration of registered families is proposed. Implement as a separate administrative feature after the current parent/kiosk workflow work; no live data changes in this roadmap update.


### Interactive touchscreen station (test families)

The existing station mode setting selects QR display only or QR display + interactive check-in. In interactive mode a paired browser displays a prominent Check In Here action below the rotating universal QR. Starting locally requires the current paired browser and a same-origin station-bound form proof; no QR scan, staff login or additional account is needed. Use the existing phone lookup, surname confirmation, guest registration, child/class selection, attendance transaction and automatic printing. The kiosk has its own HttpOnly cookie, signed credential version and active session binding to the current station pairing. Verify pairing, station mode, expiry and session binding on requests and within the shared write transaction. A fresh start invalidates the previous kiosk session. The mobile QR flow remains separate and unchanged.

On successful check-in, invalidate the family session and show the receipt for eight seconds, then return to the QR/start screen. Done and Cancel return immediately. Two minutes of inactivity or the existing 15-minute hard session limit trigger client-side clearing/reset. Disable form autocomplete on the kiosk; scrub outgoing document contents and return to idle on cached back/forward restore. The browser pairing survives resets. Dedicated kiosk-browser setup (autofill/password managers, back/navigation controls, operating-system keyboard/fullscreen behavior and unattended device policy) still needs physical validation; browser scripts are not a substitute for device lockdown. No schema, app or printer-worker changes.

Acceptance: switch a paired development station to interactive; verify QR and local check-in button, complete returning and guest test-family check-in and inspect labels at that station, then verify completion, cancel, inactivity and browser back do not expose the prior family. Switch back to QR-only and verify local check-in is unavailable while phone scans still work. Check browser pairing revocation, station mode changes, expiration and connection recovery.


### Kiosk layout and service terminology

Parent-facing station welcome screen: keep scan instructions immediately above the QR code, followed by a separate touchscreen alternative with Check In Here as the bottom primary action. Keep connection, rotation and preview indicators visually secondary. In Kids administration, label the Sessions view Services & Events; use service/event or check-in dates in the controls. Retain the existing internal session identifiers, calendar mapping, attendance boundaries and storage. The actual configured service or event name remains visible on the parent selection screen. Verify on the paired display in both QR-only and interactive modes, with a currently open test service/event. No data migration, attendance behavior change or app/print-service update.


### Optional My Surfside invitation after check-in

Offer an optional Get Started with My Surfside action only on successful personal-phone browser check-in, after the receipt and label instructions. The shared kiosk retains Done and its automatic reset, with no account offer. The link opens the existing app My Surfside route without transferring a station credential, phone, family ID or account-linking secret; include store links and manual navigation instructions. During the test preview, existing staff-verified invitations remain the only supported way to link an already registered family. Do not register the family again. Self-service linking is a separate pending milestone: require proof independent of phone/surname lookup (a one-time secret delivered to an already recorded guardian email and a matching verified Firebase identity, or a reviewed recovery route), exclusive guardian/family membership, no conflicting or revoked binding, current grants and restrictions, expiration, throttling, atomic redemption and no new management or pickup grants. Never expose children's information or issue a persistent account binding from a station credential alone. Keep the preview allowlist until rollout. Verify the offer on successful personal-phone check-in only, dismissal, app launch/store fallback, and unchanged kiosk reset. No new email delivery, link issuance, schema or grant changes in this PR.


### Roadmap refinement — December 10, 2026

Retain the current parent check-in and volunteer/checkout development sequence. Reporting is a distinct future milestone with its precise design deferred. The administrator dashboard must provide comprehensive family-management controls, including account linkage/recovery and safe deletion, while volunteer access remains operational and scoped. Complete the development-data cleanup as a launch gate before real-family onboarding; preserve reusable configuration and unrelated app data. This update records requirements only and does not implement or execute deletion, migration, reporting or account changes.


### Self-service email family linking (test families)

An authenticated, verified, preview-allowlisted My Surfside identity can request an email linking code via POST /kids-family/invitation/request. No caller-supplied email, phone, family identifier or station token is used. Resolve the verified email to exactly one existing guardian/family membership (including ambiguity across non-test and unassigned records), then require an exclusive test guardian with an existing current check-in grant and no active or pending-removal restriction. Reject active/revoked account bindings and preserve unexpired staff invitations; a staff-cancelled invite requires reviewed recovery. Under the existing family transaction and audit rules, reserve a 15-minute single-use 256-bit secret in the existing invitation table using email_pending state. Only its hash is stored; email the code to the saved guardian address using WordPress mail. The request receipt is generic, not a claim of successful delivery. IP throttling, a short UID transient cooldown and the locked guardian invitation validity window limit duplicate email sends. If a mail attempt fails or a code is lost, wait until expiry or contact staff. Staff can issue and cancel email invitations through existing controls. Redemption uses the same verified Firebase email, invitation and atomic link transaction as staff-issued codes; recheck unique email membership and eligible grant/restrictions for email_pending immediately before linking. No new permissions, duplicate records, schema, mandatory SMS or production allowlist changes. A web-registered check-in-only guardian can use native check-in but requires explicit management grants to see or edit child profiles in My Family. Missing/shared email, revoked or restricted accounts and disputed records remain staff-assisted. Before production, review mail logging/retention, delivery, cross-household email uniqueness/concurrent changes and rate limiting. Test using synthetic records and an inbox controlled by an allowlisted verified account not already linked; check code expiry, invalid/replayed code, existing family ID, current permissions, native check-in, and unchanged staff invitation behavior. CI and physical email/device testing pending.


### Planned near-term milestone: phone-based My Surfside family linking

Extend the existing verified-email and staff-assisted linking choices with Link using phone number. An authenticated My Surfside user can verify possession of the existing guardian phone number through a short-lived one-time SMS challenge delivered via the planned Twilio integration. Normalize phone numbers consistently for lookup and import, resolve the exact guardian and family without creating duplicate records, and require independent verification before issuing a persistent account binding. A phone/surname check-in or station QR alone is not sufficient. Recheck current permissions, restrictions, exclusive membership, existing/revoked account links and phone changes at redemption; ambiguous, shared, recycled, missing or disputed numbers require staff-reviewed recovery unless a safe additional verification process is explicitly designed. Preserve existing grants and restrictions; do not automatically grant management or pickup rights. Use expiration, attempt limits, delivery throttling, spend controls, generic responses, and audited atomic redemption. SMS verification is not consent to ongoing operational or marketing messages. Keep email optional for guest registration and do not add SMS verification to routine check-in. Prioritize this small Twilio capability in the near term rather than wait for the entire notifications phase, and require successful synthetic testing before importing or inviting KidCheck families. Inspect the actual export for usable guardian phone/email data and resolve ambiguous or incomplete records safely. Production enablement and provider setup remain pending; no runtime changes, SMS sends or account links are made by this roadmap update.


### Digital guardian claim tags — parent preview

Display the existing six-character family/session security code (not the six-digit account-linking code) on personal-phone check-in receipts for eligible pickup-required attendance recorded by that guardian. The shared kiosk does not display the digital tag. Render a local QR with the existing vendored generator; token format skc1.<session_id>.<security_code>.<server-keyed signature> contains no family or child identifiers and is scoped to the family/session/code. The signed-in app can recover tags from GET /kids-family/checkin/claims after reopening either check-in entry: only active verified allowlisted accounts, exclusive current guardian/family/child membership, current check-in permission, no active or pending-removal restriction, actual station-authorized outstanding test attendance recorded by that guardian and requiring pickup. Collapse sibling rows to one tag per session. Display expires 24 hours after the latest qualifying attendance, independent of check-in closure; this does not release a child. No youth-only tags, production data, schema or checkout changes. Personal-browser receipt is immediate only; keep the printed tag as backup. Persistent browser recovery, staff scanning/validation and replacement of the existing inert printed QR are separate follow-ups. Claim possession or a valid signature is never pickup authorization; volunteer checkout must revalidate current guardian identity, restrictions and permissions. CI and physical testing pending. Six-digit account-linking code live retest deferred by user; do not create another test family solely for it.


### Six-digit email linking codes and guardian permission follow-up

Live testing confirmed existing-family email linking. New email invitations use a random six-digit code (leading zeroes retained) with the existing 15-minute validity period, scoped to the requesting verified Firebase UID, stored guardian, email and issuance timestamp using a server-keyed digest. Resolve short codes through the unique verified-email candidate, not a global code search. Persist a five-incorrect-attempt budget in the existing invitation state under the family lock; exhausted invitations cannot be renewed until the original validity window ends. Shared IP throttling supplements the durable per-invitation limit. Existing unexpired long email codes and staff-issued 64-character invitations remain supported. Staff cancellation and recovery remain available. No new schema or child grants.

Review standard family registration and imported-family onboarding permissions in a later focused milestone. Confirm sensible defaults for verified parent/legal guardian check-in, child-profile management and pickup while keeping child-specific exceptions and restrictions intact. The extra manual permission needed in the development family test is not a reason to automatically elevate every linked guardian. Make ordinary new-family setup simple; retain fine-grained controls for exceptional households. Do not alter existing authorization defaults until reviewed.


### Volunteer attendance dashboard — first operational view

Attendance becomes the default Kids staff workspace for authorized administrators and volunteers over HTTPS. Select a service/event (recent 48 hours through upcoming 24 hours) and all classes or an individual class. Prefer an open service on entry; retain recent closed/expired services because closing check-in is not checkout. Show total and per-class outstanding test check-ins, preferred child names, check-in time, full allergy/care notes and current pickup restriction warnings without revealing restricted identities, claim codes, guardian contact details or unrelated family data. Missing or inconsistent child membership produces an anonymous warning rather than exposing another household's profile. Explicitly distinguish unknown allergy information from no allergies reported. Refresh automatically every 15 seconds on a visible screen, with manual refresh, a timestamp and fail-closed stale-data handling. Existing Kids role grants are rechecked for each AJAX read; no new role, database schema, production activation or mutations. For this synthetic-data milestone volunteers can select any configured service/class in the bounded window; specific volunteer group assignments and longer-lived outstanding attendance/reconciliation rules remain production decisions. Family management, settings and printing remain administrator-only; the roster is not confirmation of physical classroom arrival or authority to release children. Next: classroom arrival/handoff, then secure checkout and staff mobile access. CI and physical testing pending.


### Planned milestone: unified Surfside Kids design and usability polish

Live feedback after deployment of PR #623: the attendance dashboard is visible and functional, but the overall Kids workspace is text-heavy. Preserve a dedicated design and usability pass across the entire Surfside Kids staff section, not just the attendance roster. Schedule it after the principal volunteer, classroom arrival, checkout and family-management workflows are established and before pilot/production acceptance. Continue functional development in the meantime.

Review Attendance, Families, Services & Events, Printing and Settings as one cohesive workspace, including their administrator and volunteer variants and the operational views added later. Establish consistent visual hierarchy, typography, spacing, cards, compact status summaries, purposeful icons, clear primary actions, mobile/tablet layouts and reusable form/list components. Reduce redundant explanatory text and move secondary technical/development details into appropriate disclosures; retain visible critical safety alerts, complete allergy/care information, meaningful empty/error/loading states, accessible labels, keyboard operation and clear confirmation for consequential actions. Favor glanceable, practical Sunday-morning workflows over dense administrative screens. Keep staff and parent experiences consistent with the established Surfside design language where appropriate; evaluate each workflow on its own device and audience. Do not conceal warnings, change authorization, or sacrifice functional clarity for appearance. Review screenshots and real device use across all tabs before sign-off. Specific layouts and visual choices remain for the dedicated design milestone.

This is a documentation-only commitment, not a request to redesign the current screens immediately. Native digital claim display and recovery after app restart have been physically confirmed; printed-code comparison, personal-phone claim confirmation and six-digit email-code live testing remain unconfirmed. The #623 attendance view has been seen on the deployed site; its full live-refresh and volunteer-role acceptance tests remain to be confirmed.


### Classroom arrival confirmation — operational preview

The existing staff Attendance dashboard distinguishes total outstanding check-ins, physically received children, and those awaiting arrival. For each valid test attendance record a volunteer or Kids administrator may select Mark arrived only once the child is physically received by the class. Record UTC arrival timestamp and authenticated WordPress staff user ID together in nullable attendance columns (explicit additive schema v19 upgrade); existing check-ins retain null arrival evidence. A single conditional update checks the exact session, child, recorded class, current outstanding test state, exclusive child membership and bounded service window. It never changes the original check-in, guardian claim, labels, pickup permissions or release state. First successful confirmation wins; duplicate or ineligible submissions do not overwrite evidence. Keep closed check-in sessions eligible within the roster window. Existing HTTPS staff permission checks and row-specific nonce protect the POST; redirect back to selected attendance view, with clear outcome and automatic refresh across other screens. Invalid membership or inconsistent arrival evidence requires administrator review. No arrival reversal, transfer, barcode scanning or checkout in this milestone; corrective/reconciliation workflows and class-specific volunteer scope are deferred. Test against existing synthetic records; verify count changes, persistence, duplicate safety, and claim tag still available. Back up before upgrading schema and use the explicit Settings upgrade action. CI and live acceptance pending.

### Twilio sequencing and provisioning update (December 10, 2026)

The church has established a funded Twilio account and acquired 1-877-748-7873 (877-748-SURF), a toll-free voice/SMS/MMS number. Impact Access application submitted; business compliance profile uses the pastor as authorized representative and identity verification is pending. Toll-free messaging verification remains pending; use the toll-free process, not local A2P 10DLC. Do not enable real messaging until approved and consent/opt-out and usage controls are implemented. Resume classroom arrival and secure checkout while account approval proceeds independently. Then build shared Tools Twilio configuration, optional post-check-in SMS claim link, and phone-based account linking via Verify before KidCheck migration; subsequently Contact Parent and print-service SMS alerts. Claim text should be one per eligible family/service by default, independent of check-in/printing success, to a consenting guardian's current recorded phone; use a private, unguessable expiring revocable claim URL rather than embedding the security code, no required app/account, and do not treat possession as pickup authorization. Finalize consent UX, privacy/terms, recipient verification policy, revocation, opt-out and delivery controls before production. No credentials, identity documents or real recipient data in the repository. These are planned integration requirements, not implemented SMS features.
