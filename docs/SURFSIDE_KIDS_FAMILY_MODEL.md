# Surfside Kids — family storage foundation

## Scope

Schema v6 introduces empty, site-local family tables through the existing explicit Tools Admin upgrade. No profile creation, import, public APIs, account linkage, or attendance is introduced. Keep KidCheck operational. Use synthetic fixtures only during development.

## Data model

| Table | Responsibility |
| --- | --- |
| families | A household/grouping with its own opaque identity and display name |
| guardians | Independent adult identity and private contact information |
| children | Independent child identity, preferred name, optional birth date, grade, and optional remembered ministry group |
| family_guardians | Many-to-many household/adult membership |
| family_children | Many-to-many household/child membership |
| child_guardians | Descriptive, child-specific adult relationship; no authorization implied |

Entity IDs are 32 lowercase hexadecimal characters generated from 128 bits of cryptographic randomness when writers are implemented. Membership tables have composite primary keys preventing duplicate relationships; reverse lookup indexes support independent person membership. The same child can belong to two households without duplicating their profile. Guardian phone and email are not unique identity keys. Do not infer shared household identity or authorization from similar names, contacts or birthdays. All timestamps are UTC. The preferred group is a remembered choice, not attendance or eligibility proof.

The new tables require InnoDB for future transactions. The installer verifies columns, primary keys and storage engine. No SQL foreign keys or cascades are introduced: before adding writers, validate referenced rows and protect multi-record changes transactionally in the repository. No delete, merge or unlink operation exists in this phase. The next family-writing milestone must address atomic registration, idempotency, input validation, auditability, least-privilege access and non-disclosing errors.

## Authorization boundaries

- A household grouping, guardian identity or descriptive child relationship is never sufficient proof of authorization. Future child-specific grants and restrictions are distinct records, with default-deny access.
- No Firebase UID, phone verification secret or password is stored here. Account linkage needs verified ownership and independent account-to-guardian mapping, not contact lookup or household membership.
- Guardian contact information is private and must not be exposed to other guardians by default.
- Introduce medical/care details, emergency contacts, pickup grants, restrictions and the restriction-removal approval/audit workflow in dedicated milestones with defined access and retention. These fields are intentionally not collected yet.
- Never create synthetic profiles automatically in production. No actual child information until authentication, authorization, privacy and operational controls have been reviewed.

## Acceptance

1. Finish any outstanding print jobs and stop the foreground print worker before deploying this schema change. The existing exact-version gate temporarily disables module operations until the upgrade completes.
2. Merge after CI succeeds, deploy and open Surfside Kids Settings as Tools Admin.
3. Select Upgrade database foundation and verify Database shows Up to date. Existing groups, stations, printer pairing and job history should remain intact.
4. Restart the existing print worker using the same command and confirm connection and printer status.
5. Verify a Kids Manager cannot install or upgrade the schema, and a volunteer still cannot access management settings.

There is intentionally no family management screen in this milestone. The next milestone implements guarded family creation and review using synthetic test records. Production deployment of automatic startup and print recovery is deferred until production hardware is available. Final dashboard polish remains tracked in #546.


## Test family registration (schema v7)

The Families tab now supports Kids Administrators over authenticated HTTPS. The initial form registers one guardian and one to eight children, including an optional descriptive guardian relationship and enabled preferred ministry for each child. All people are new identities; no automatic matching or linkage. A family is explicitly marked is_test=1 and records the creating WordPress user ID and timestamp. This is creation provenance, not yet a complete security audit log. Do not enter actual family information. The directory and profile queries expose test families only, and no volunteer, parent or public route is added.

Registration validates the entire input before writing. An opaque, nonce-bound request ID is the family ID; repeated successful submissions by its original creator do not add another household. A replay with changed fields does not edit the existing record. InnoDB writes run in one transaction. Inserts require a unique session marker set before BEGIN so a wpdb reconnect cannot silently retry them as standalone writes on a new session. A commit is checked by reading the family back. A failed/ambiguous outcome requires reviewing the directory before submitting a new registration. Fixture tests simulate rollback and connection loss; real database fault behavior remains to be verified.

The v7 upgrade adds the test marker and creator attribution to the existing family table. No print or membership schema changes beyond those fields. Stop the test print worker before deployment, finish the explicit Settings database upgrade, then restart the worker. Review Families, create a fictional household with one guardian and two children, inspect their saved profile, and confirm volunteer access is denied. Check that prior printing/configuration still works. This stage intentionally does not edit existing profiles, add a second guardian to an existing household, link accounts, infer authorization, import or delete records. Later development must provide safe test-data cleanup before production; test records must not become real family registrations. Full actor-linked change auditing, child-specific permission and restriction records, care data, and self-registration remain separate milestones.


## Test family profile management

The authenticated Kids Administrator can rename a test household, edit its independent guardian and child records, create additional guardians and children, and explicitly set each child's descriptive relationship to each household guardian. Forms use the same validation as registration, including the shared relationship dropdown. Adding a person does not establish relationships or authorizations automatically. The new member's opaque ID is a nonce-bound idempotency key. Each write is scoped to an existing test household, and forms bind the action, household, person, child and displayed-row revision. Stale edits are rejected. Transactions serialize management within a household and reuse session-bound writes to prevent reconnect retries outside the transaction; durable values are checked after commit. Shared-person edits and shared-person relationship changes are intentionally blocked until cross-household authorization and review are designed. Existing disabled ministry assignments may be retained but cannot be newly selected. No unlink, delete, merge, account linkage or pickup grant is introduced.

No schema upgrade is needed. Full actor-linked edit auditing is still a prerequisite to real family data and production use. Acceptance: open Patterson, add Sarah Patterson with fictional contact details, set Mother separately for Ellie and Ben, edit one child and one guardian, and add a third fictional child. Reload to verify persistence, and verify the volunteer role cannot access management. Keep testing with fictional records only.


## Child care and emergency contact (schema v8)

Each child has an optional private care record, independent of household membership and guardian permissions. The allergy state distinguishes not reviewed, no known allergies reported, and allergies reported. Reported allergies require nonempty details; changing to either non-reported state requires explicitly clearing those details. Medical considerations and special care instructions are separate bounded fields. This initial milestone supports one optional primary emergency contact per child, with a name, phone number and descriptive relationship. Contact status grants no check-in, pickup, account or profile rights; no guardian identity is inferred from a matching name or number.

Care is visible and editable only in authenticated HTTPS Kids Administrator test-family profiles. Children shared across households are excluded from care reads and edits pending reviewed cross-household access rules. The existing nonce-bound, revision-checked transactional profile edit flow is reused. Last editor and timestamp are recorded; full change audit history, production retention/deletion policy, operationally scoped volunteer access, additional emergency contacts, label rendering, and parent-facing care entry remain future work. Do not use real medical or child data yet.

Acceptance: finish any print job, stop the worker, deploy after CI, upgrade schema to v8 in Settings and restart the worker. Open Patterson; Ellie and Ben should initially show Not reviewed. Save fictional reported allergy details, medical/care notes and a primary emergency contact for Ellie. Save No known allergies reported for Ben. Reopen and verify independent persistence, rejected inconsistent allergy state, and no new guardian or authorization records. Verify existing printing/configuration and volunteer denial. No Mac code update. Pickup grants and confidential restrictions are separate milestones.


## Child-specific pickup authorization (schema v9)

Pickup grants and revocations are recorded independently of family membership, descriptive relationships, emergency contacts and account permissions. The initial test-only workflow supports existing guardian records in the child's own exclusive test household. No existing relationship automatically authorizes pickup. Each change appends an event with a child ID, guardian ID, monotonic pair revision, state, authenticated staff actor and UTC timestamp; latest revision is the displayed state. A revoked or absent grant provides no authorization. Existing authorized state is not a live release decision. Shared-person changes remain blocked. Reuse the authenticated Kids Administrator HTTPS, action/target/revision nonce and serialized transaction; stale forms cannot restore a revoked grant. No event is written for an unchanged state.

This milestone intentionally does not implement pickup-only people outside the household, parent grant management, restrictions, identity verification, check-in or release. Those must be implemented before operational use; an active restriction must override a recorded grant. The append-only history is pickup-specific, not a complete audit trail for other family changes.

Care presentation also hides the unreviewed allergy summary, conditionally reveals allergy details (with explicit confirmation before clearing existing details), reduces the emergency contact heading, and formats profile birthdays MM/DD/YYYY. The underlying allergy status is preserved.

Acceptance: finish active print jobs and stop the worker, merge/deploy after CI, upgrade to schema v9 in Settings, restart the worker. Open Patterson and authorize Sarah for Ellie only. Confirm Ben is unaffected and relationships alone grant nothing. Revoke Sarah for Ellie and reopen to verify the result. Review care formatting and conditional allergy fields. Continue using fictional data only; no Mac update.


## Family safety bundle (schema v10)

One explicit schema upgrade adds append-only safety events and a metadata-only family activity log. Existing household guardian pickup history is retained. Test-family, authenticated HTTPS Kids Administrator scope remains mandatory.

- Additional pickup people are child-specific named records, independent of guardian identities, emergency contacts and accounts. They start with no permission. An explicit pickup grant is required. There is no automatic matching or merging by name or phone. Obvious duplicate names are rejected; genuine same-name people and disputed/alias identities need reviewed identity resolution. Additional person identity fields are immutable in this milestone, to avoid editing around a restriction.
- Check-in, pickup and managing a child profile are separate explicit child-specific permissions. Check-in and management grants are records for the future parent workflows, not usable account permissions yet. Additional pickup people cannot receive management or check-in permissions. Shared-child and shared-guardian safety changes remain unavailable pending reviewed cross-household authorization.
- A restriction for a known guardian or additional person immediately withdraws their existing child-specific grants (including check-in and management as a conservative safety choice). Active and removal-requested restrictions block re-granting. Removal requires a separate recorded request and explicit administrator approval or decline with a reason; pending removal is still restricted. Approval does not automatically restore any permissions. This staff-only prototype allows the same authorized administrator to record both steps; parent requests and approval notifications come later.
- Confidential text notes and removal decisions stay within the protected family profile. No upload or identifying photo support yet. Matching a real person to a restricted record, preventing aliases/duplicate records from defeating restrictions, and mandatory identity verification are prerequisites to live release. Do not use this screen to make actual release decisions.
- SMS consent is recorded separately for each guardian and current phone, with explicit staff attestation of agreement, draft disclosure version, actor, source and UTC timestamp. It is optional and withdrawable. Changing the phone revokes existing consent in the same transaction; changing back does not restore it. Consent collection in registration, final disclosure/provider compliance, SMS opt-out synchronization, verified phone ownership and actual sending are future work. Test consent is not production messaging permission.
- Recent activity displays the last 50 recorded mutations since v10, with action, subject, staff actor and time. Registration and profile changes now write audit metadata atomically alongside their actual mutations. Safety/consent and existing pickup events retain their state history. General profile activity is metadata, not an immutable historical copy of each changed medical or contact value; no retroactive audit reconstruction. No raw contact or medical text in the general activity log. Retention/deletion and restricted audit-history access policy must be finalized before real data.

### Acceptance

After CI passes, merge/deploy and upgrade database foundation to v10. Open Patterson and add Morgan Patterson as an additional pickup person for Ellie, grant pickup, and confirm Ben is unaffected. Grant Sarah check-in and profile management for Ellie, add a fictional restriction for Sarah and confirm existing grants are withdrawn and cannot be restored while restricted. Request removal, decline, request again, approve; confirm no grants automatically return. Restrict Morgan and verify the external pickup grant is also withdrawn. Record test SMS consent for a fictional guardian, change their phone and confirm consent is no longer recorded; change back and confirm it stays revoked. Review Recent activity. Test only with fictional records and verify volunteer denial. Actual parent access, identity matching, photos, live attendance/release, messaging, retention and broader production audit requirements remain outstanding.


## Family profile workflow (schema v10 unchanged)

Child profiles use visible Child information, Health & care, Guardians, Authorized pickup and Pickup restrictions sections. Guardians combine descriptive relationships and child-specific check-in/profile management in the same edit area. Pickup uses a unified view of existing guardian and additional-person grants, excluding restricted people. Existing eligible people can be authorized from that section, or a new person can be added and explicitly authorized in one transaction. Restrictions are independent, with visible active/pending names and status, confidential notes and removal actions in a single edit disclosure. An existing person can be selected for restriction, or a new restricted identity can be added directly. Direct additions use the existing safety event store, validation, actor attribution, household locks and audit transaction; no schema or authorization-policy changes. A new restricted identity is never granted permission. Existing restrictions still revoke grants and block reauthorization until approved removal; removal does not restore grants.

Care summaries display saved information without opening the form. Child jump links and post-save focus reduce navigation after editing. Guardian contact information and SMS consent stay at family level, as does Recent activity. Profiles remain test-only.

Acceptance: deploy after CI; no database upgrade. Open Patterson and check that saved health, permissions, pickup and restriction data remain intact. Verify both guardian and external authorized people appear together, restricted people do not appear as candidates to authorize, and active restrictions are visible without opening guardian settings. Add a new authorized person directly, add a new restricted person directly, restrict an existing person, and review/remove a restriction through the independent section. Confirm sibling permissions remain unchanged and saving returns to the appropriate child. Check desktop and narrow mobile widths.


## My Family authenticated registration foundation (schema v11)

Development-only REST API: GET and POST /wp-json/surfside/v1/kids-family. Use the existing My Surfside Firebase ID token as an Authorization: Bearer header over HTTPS. No WordPress user, staff bridge, or new password is required. The existing Firebase project signature verifier is reused. This preview requires a verified email claim and an explicit administrator-controlled allowlist of test Firebase UIDs, configured in wp-config.php using `define('SURFSIDE_KIDS_PARENT_TEST_UIDS', array('REPLACE_WITH_TEST_FIREBASE_UID'));` before the WordPress bootstrap. Without that constant (or if the module is disabled or the schema is not ready), access is denied. This is a temporary development gate, not the intended production registration experience.

GET returns unregistered status and available enabled ministry groups/relationships, or the bound test family, the account holder's own contact information, and only exclusively scoped children with current child-management grants and no active/pending restriction. No family identifier accepted from the caller; no other adult contact information, safety notes, or arbitrary family lookup. POST accepts the existing family registration shape plus boolean confirm_test_data and confirm_authority, both true. The initial relationship is Mother, Father or Legal guardian. The server creates new synthetic records only, with explicit initial child-specific check-in, pickup and management grants, a unique UID hash binding, and audit attribution in one transaction. It does not link existing families by matching names, contact details or submitted identifiers. One initial family per UID; repeat POST returns conflict; GET recovers the committed profile. Existing staff permissions and login flows are unchanged. Firebase actor hashes are recorded separately from WordPress actors.

Acceptance: deploy after CI and upgrade schema to 11. Do not enable the test UID allowlist for ordinary users. Use dedicated test accounts and fictional records; confirm unauthenticated, unverified, non-allowlisted and disabled-module calls are denied. Register two synthetic families under separate accounts, verify profile isolation, and verify removing a child's management permission or adding a restriction hides that child. No production data or releases. The API fixture models database behavior; actual InnoDB and Firebase end-to-end testing are still required.

Next: My Family app registration/profile UI, secure invitations/linking to existing records (including imported families), account link revocation/recovery, current Firebase revocation/disabled-account verification, scoped profile writes with actor attribution, care/consent entry, parent pickup and restriction operations, privacy/account deletion integration, abuse protection, visitor phone verification, and rollout authorization. Do not enable for production until these safeguards are implemented and tested.


## My Family profile management (schema v11)

The existing authenticated preview now returns the enabled group catalog, a contact revision, per-child profile revisions, and the authorized child's allergies/special care and care revision. PATCH /wp-json/surfside/v1/kids-family accepts action (edit_contact, edit_child, edit_care), revision, profile and child_id for child-specific actions. The account binding determines the family and guardian; the caller cannot select another family. Writes recheck current authorization under the same household transaction lock used by staff, require exclusive membership and reject stale revisions. A phone change revokes previously granted SMS consent in the same transaction. Legal first/last names and relationships remain staff-managed during this preview; contact edits affect only the account holder's phone/email, child edits only preferred name, birthday, grade and ministry assignment. Allergy clearance requires confirm_clear_allergies=true when changing from reported to another status. All changes have Firebase audit attribution and roll back if the audit write fails. Care updates record updated_by_user_id=0 for the non-WordPress actor; the family audit identifies the Firebase actor.

Acceptance: verify own contact, child and care changes in staff and app views; reject another family's child, stale revisions, and restricted or ungranted children. Confirm phone change revokes consent and allergy clearance requires confirmation. No new schema migration. Fixture checks model transaction and authorization behavior; actual database/device integration testing is still required. App edit UI is a separate companion change. Preview restrictions and outstanding production safeguards remain in force.


## My Family pickup, restrictions and consent (schema v11)

Development-only GET/PATCH /wp-json/surfside/v1/kids-family/safety uses the same verified Firebase test-account gate as the parent profile API. GET returns child-specific pickup and restriction states for currently authorized, exclusive children; only minimal person identity (name, type, external relationship) and state/revision counters are included. Other adults' phone/email and confidential restriction notes are never returned. Eligible household guardian names are available for pickup selection; shared guardian identities are not selectable. Own SMS consent includes the exact current disclosure, version, phone and revision.

PATCH accepts action, revision, profile and child_id for child operations, plus subject_id for an existing pickup person. New person IDs are server-generated. Supported actions: add_authorized_person, add_restricted_person, edit_pickup (other eligible guardians), external_pickup, restrict_pickup, request_restriction_removal, sms_consent (own consent only). The child-level revision is based on projected people and permission event counters; consent has a separate revision. All writes lock the same test household as staff, recheck current child management rights and exclusive membership, use the existing safety validators and append audited events attributed to Firebase. Restriction creation atomically revokes grants; requested removal remains restricted until staff approval, and approval never restores old grants. Parents cannot modify their own pickup rights, grant management/check-in authority, approve restriction removal or change another adult's consent. Existing staff access checks remain intact; shared repository readers are internal only. Name collision detection is a conservative exact-name check, not verified identity resolution.

SMS consent is optional and uses explicit attest=true with current phone/version; it can be withdrawn at any time. This records draft consent only, with no message sending. Existing contact update invalidates consent when the phone changes.

Acceptance: verify multiple children and two test accounts, add/revoke pickup, restrict an existing authorized person or add a restricted person, request removal and approve/decline from staff. Confirm pending restriction cannot be bypassed, other siblings/accounts remain unchanged, confidential notes stay staff-only, stale writes and revoked management fail closed, and consent changes and withdrawals appear in staff history. No additional schema migration. Database, Firebase and app integration testing still required. Secure invitation/recovery, adding family members, production identity resolution/revocation, abuse protection and privacy safeguards remain outstanding.
