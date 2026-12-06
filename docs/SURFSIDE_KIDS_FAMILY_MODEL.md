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
