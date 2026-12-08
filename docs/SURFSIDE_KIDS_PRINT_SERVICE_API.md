# Surfside Kids print service connection — protocol v1

## Scope

The local Mac initiates outbound HTTPS connections to Surfside Tools. WordPress does not initiate connections to the Mac or printers. No router port forwarding, public printer endpoint, macOS printer installation, or additional Cloudflare worker is required for this phase.

This first connection milestone exposes only an authenticated heartbeat and explicitly scoped logical printer configuration. It does not expose jobs, claim jobs, submit labels, report printer readiness, or implement an automatic polling worker. All existing development print requests remain permanently non-dispatchable.

## Pairing and credential lifecycle

- A Tools Admin creates or replaces the single installation-level machine credential from Surfside Kids → Mac print service. Kids Admin and volunteer roles cannot provision it.
- Generate a fresh cryptographically random 32-byte token on the Mac, represented as 64 lowercase hex characters. Never reuse a previous token, commit it, put it in a URL or share it in chat. Format validation alone cannot establish randomness.
- Select the logical printer IDs the Mac is authorized to manage. Disabled/unvalidated profiles can be scoped for configuration discovery, not live dispatch.
- WordPress stores the SHA-256 digest of the random token, authorized printer IDs and an opaque credential generation in a non-autoloaded option. Plaintext is not retained by the plugin. Keep reverse proxy, WAF and application logging from recording authorization headers or credential form bodies.
- Replacement invalidates the previous token on subsequent authentication; revocation removes the credential and heartbeat. An in-flight request already authenticated before rotation may finish; its old-generation heartbeat cannot establish connectivity for the new credential.
- Module disablement or an unsupported database schema prevents machine authentication. Revocation is still available to Tools Admin over HTTPS while disabled.
- The token grants only the dedicated print-service API scope, not a WordPress or Firebase login.

## Mac pairing smoke test

Run on the Mac. Create a new local token file only if one does not exist:

```bash
TOKEN_DIR="$HOME/Library/Application Support/Surfside/PrintServiceDev"
mkdir -p "$TOKEN_DIR"
(umask 077; set -C; openssl rand -hex 32 > "$TOKEN_DIR/print-service-token")
chmod 600 "$TOKEN_DIR/print-service-token"
tr -d '\n' < "$TOKEN_DIR/print-service-token" | pbcopy
```

If the file already exists, the creation step refuses to overwrite it. Reuse the stored token only for an existing pairing, or deliberately generate a fresh file for a new pairing. Paste the copied token into the Tools Admin password field, select the permitted printer(s), and configure the credential. Clear the clipboard after pasting:

```bash
printf '' | pbcopy
```

Test the outbound connection without putting the token on the command line, printing it, or following redirects:

```bash
python3 - <<'PY'
import json
from pathlib import Path
from urllib.request import Request, build_opener, HTTPRedirectHandler
from urllib.error import HTTPError

class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

token = (Path.home() / "Library/Application Support/Surfside/PrintServiceDev/print-service-token").read_text().strip()
request = Request(
    "https://surfsidefellowship.org/wp-json/surfside/v1/kids-print-service/heartbeat",
    data=b'{"protocol_version":1}',
    headers={"Authorization": "Bearer " + token, "Content-Type": "application/json"},
    method="POST",
)
try:
    with build_opener(NoRedirect()).open(request, timeout=20) as response:
        print(json.dumps(json.load(response), indent=2))
except HTTPError as error:
    print("HTTP", error.code)
    raise SystemExit(1)
PY
```

Expected: HTTP 200, authorized printer identifiers only, dispatch disabled. Refresh the Mac print service panel: a recent heartbeat should appear. No physical label should print. If the request is rejected, verify the token, site TLS/origin configuration, module state, and authorization-header forwarding; do not bypass HTTPS or put the token in a query parameter.

## HTTP contract

POST `/wp-json/surfside/v1/kids-print-service/heartbeat`

- HTTPS required at WordPress; the plugin does not accept an untrusted forwarded-protocol header as evidence of TLS.
- Header: `Authorization: Bearer <64-character-token>`
- Content-Type: application/json.
- Body: exactly `{"protocol_version":1}`, at most 1024 bytes.
- Response: private, no-store. Example:

```json
{
  "protocol_version": 1,
  "server_time": "2026-12-05T18:30:00Z",
  "credential_generation": "0123456789abcdef0123456789abcdef",
  "heartbeat_interval_seconds": 30,
  "dispatch_enabled": false,
  "printers": [
    {
      "printer_id": "kids-printer-1",
      "profile": "ql1110-dk1247",
      "enabled": true,
      "dispatch_supported": false
    }
  ]
}
```

No job IDs, queue records, token, digest, IP addresses, family data, or staff identities are returned. Current configured printers are filtered by authorized IDs on each request; enabled is a configuration preference, not online or ready status.

HTTP errors: 400 invalid JSON/protocol, 401 missing/invalid/revoked token, 403 HTTPS required, 503 module/schema unavailable or configuration/heartbeat persistence error. A client should stop and alert on authentication/protocol errors, back off on transient failures, and never infer print authorization from heartbeat success.

The server uses its own timestamp, limits normal heartbeat persistence to once per 15 seconds, and considers a heartbeat recent for 120 seconds. Recommended polling interval is 30 seconds. This is not a lease, proof of printer readiness, or an exclusive worker lock. A recently recorded heartbeat does not prove the Mac remains reachable.

## Next protocol milestone

Design durable, idempotent claims and result reporting before any live dispatch is enabled. Preserve printer/profile identity, recheck equipment state and scope, and reconcile lost responses using the Mac's persistent ledger. Never automatically resend a job with uncertain physical outcome. Keep v3 development-only jobs permanently excluded. Add authenticated actual printer health separately from agent presence. Final acceptance requires an explicit fresh live synthetic job, verified physical output, and accurate terminal status on the dashboard.


## Read-only printer health extension (protocol v1)

The original heartbeat request and response remain unchanged. POST /wp-json/surfside/v1/kids-print-service/health using the same HTTPS Bearer token, Content-Type application/json, and a JSON body no larger than 65,536 bytes:

```json
{"protocol_version":1,"printers":[{"printer_id":"kids-printer-1","profile":"ql1110-dk1247","monitoring":"responding","blockers":[]}]}
```

Response: HTTP 200 with {"protocol_version":1,"accepted":true,"dispatch_enabled":false}. The same authentication and no-cache policy as heartbeat applies. Invalid rows, duplicate IDs, unknown or unscoped IDs, disabled printers, profile mismatches and unsupported blocker codes fail with 400. Reports are full snapshots: omitted IDs become unknown, not ready. Send a new snapshot approximately every 30 seconds. Only the currently validated development profile may report responding or unavailable. Other local mappings can report not_configured or profile_unvalidated with an empty blocker list. The Mac must never infer readiness from heartbeat or from a failed hardware probe.

The monitoring enum is responding, unavailable, not_configured, profile_unvalidated. Responding requires successful SNMP and IPP checks; an empty blocker list means the existing combined preflight found no blockers, not that dispatch is authorized. Unavailable requires snmp_unavailable or ipp_unavailable. Other supported codes: no_media_error, cover_open, other_printer_error, no_media_detected, unrecognized_media, media_mismatch, non_normal_status, non_idle_phase, unrecognized_model, model_mismatch, ipp_not_ready. Never report speculative diagnoses, raw network addresses, raw SNMP output, credentials, job payloads or child data.

WordPress retains one credential-generation-bound snapshot with server receipt time. Both heartbeat and health observations expire after 120 seconds; readiness is hidden when heartbeat, health, printer scope or configured profile no longer match. Credential revocation removes health, and rotation invalidates prior observations. This is operational information, not proof of physical output, exclusive ownership or authorization to dispatch. A client must freshly sample hardware for each report, rather than repeatedly republishing a cached ready observation.

The Kids Admin dashboard polls a capability-checked, nonce-protected staff AJAX endpoint every 10 seconds while visible, without reloading the page. A refresh failure clears old readiness indicators. Staff status is intentionally separate from token provisioning, which remains Tools Admin-only. No new database schema upgrade is needed. Existing heartbeat-only clients remain compatible and show no health observation until the Mac health worker is deployed.

Testing: first deploy this server extension and run the existing heartbeat worker; verify the connection updates without page refresh, and printer health remains unknown. Stop the worker and verify stale after 120 seconds plus polling latency. The next Mac PR will integrate actual SNMP/IPP observations and local printer mappings. No labels may print.


## Durable claim/result protocol — non-printing acceptance phase

Schema v4 adds nullable claim_id (unique) and claim_generation columns. Upgrade explicitly from the Kids dashboard as Tools Admin. No existing queue job is promoted. The dashboard now creates a new kind, protocol_test, with dispatch_eligible=0. Earlier synthetic_test jobs are excluded from claims. Both kinds remain permanently ineligible for physical dispatch.

The claim and result endpoints use the existing HTTPS Bearer token, POST, application/json, no-store responses, and bounded exact JSON fields. They are separate from heartbeat and health. The heartbeat continues to report dispatch_enabled=false.

POST /wp-json/surfside/v1/kids-print-service/claim

```json
{"protocol_version":1,"printer_id":"kids-printer-1","claim_id":"0123456789abcdef0123456789abcdef"}
```

The client must persist its randomly generated claim_id before sending the request; retry the identical claim ID after ambiguous network failure or restart. One active request per printer; do not rotate the ID after a lost response. A claim returns either job:null or:

```json
{"protocol_version":1,"dispatch_enabled":false,"job":{"job_id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","claim_id":"0123456789abcdef0123456789abcdef","printer_id":"kids-printer-1","profile":"ql1110-dk1247","kind":"protocol_test","label_count":1,"state":"claimed","dispatch_eligible":false}}
```

A new claim checks current printer authorization, enabled state and validated development profile. An already recorded claim can be recovered using the same credential generation, even if printer configuration changes. The unique claim ID and conditional database update prevent competing claims from acquiring the same job. Replaying a completed or cancelled claim returns that original terminal row, not a new job. A null response means no eligible protocol test existed at that moment; retain the claim ID if the request outcome was ambiguous. No automatic expiry or requeue of claimed work.

POST /wp-json/surfside/v1/kids-print-service/result

```json
{"protocol_version":1,"printer_id":"kids-printer-1","claim_id":"0123456789abcdef0123456789abcdef","job_id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","outcome":"simulated"}
```

Only outcome=simulated is accepted. It transitions claimed to simulated, releases the printer slot, retains history and returns the same envelope with state=simulated. Identical result retries are idempotent. Neither physical completion nor physical failure is asserted. The request must match exact job, claim, printer and credential generation. Other scope gets 403; conflicting claim or state gets 409; malformed input gets 400; authentication failures get 401; transient database/module failures get 503. No physical print, local renderer, or job ledger action is authorized by either response.

An administrator may explicitly cancel a queued or claimed non-printing test, including an orphaned test after credential rotation. This is safe only because these kinds cannot cause physical output. Live jobs must never use this cancellation shortcut. Existing queue-only tests can be cancelled but never claimed. Do not run multiple workers with the same credential or discard a claim ID to bypass a conflict.

### Live smoke test (no paper)

After schema upgrade, create a fresh protocol test for Printer 1. The following one-off client stores its request ID in a private file before contacting WordPress. Stop any other protocol test client first; the existing heartbeat-only or health worker may continue. Run in the activated Mac virtual environment:

```sh
python - <<'PY'
import json, os, secrets
from pathlib import Path
from urllib.request import Request, build_opener, HTTPRedirectHandler
from urllib.error import HTTPError

class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

directory = Path.home() / "Library/Application Support/Surfside/PrintServiceDev"
token = (directory / "print-service-token").read_text().strip()
claim_file = directory / "protocol-smoke-claim"
if not claim_file.exists():
    fd = os.open(claim_file, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    with os.fdopen(fd, "w") as f:
        f.write(secrets.token_hex(16))
        f.flush()
        os.fsync(f.fileno())
claim_id = claim_file.read_text().strip()
body = {"protocol_version":1,"printer_id":"kids-printer-1","claim_id":claim_id}
def post(route, payload):
    req = Request("https://surfsidefellowship.org/wp-json/surfside/v1/kids-print-service/" + route,
        data=json.dumps(payload).encode(), headers={"Authorization":"Bearer "+token,
        "Content-Type":"application/json"}, method="POST")
    with build_opener(NoRedirect()).open(req, timeout=20) as response:
        result=json.load(response)
    if result.get("protocol_version") != 1 or result.get("dispatch_enabled") is not False:
        raise RuntimeError("Unexpected protocol")
    return result
try:
    claimed = post("claim", body)
    print(json.dumps(claimed, indent=2))
    job = claimed["job"]
    if job is not None:
        if job["kind"] != "protocol_test" or job["dispatch_eligible"] is not False or job["claim_id"] != claim_id or job["printer_id"] != body["printer_id"]:
            raise RuntimeError("Unexpected claim")
        if job["state"] == "claimed":
            result = post("result", {**body,"job_id":job["job_id"],"outcome":"simulated"})
            print(json.dumps(result, indent=2))
        else:
            print("Existing terminal claim; no new work.")
except HTTPError as exc:
    print("HTTP", exc.code, "- preserve claim file and review queue")
    raise SystemExit(1)
PY
```

Refresh the print queue to confirm Simulated result — no labels printed. Repeat the exact script to prove terminal replay. Keep the saved claim file until the result is confirmed; only after terminal confirmation, archive the file or choose a new filename for a separate test. No hardware or physical labels are involved. The smoke client is not a production worker.

Next: implement persistent Mac protocol claim handling and test interruption/replay, then add a separate explicitly enabled live synthetic job contract with verified IPP output evidence. Queue-only and protocol-only rows must never be converted.


## Explicit single-label physical test contract (schema v5)

This milestone adds a separate live_test kind and live_evidence field. Tools Admin must explicitly upgrade the schema. Existing synthetic_test and protocol_test rows are permanently ineligible for physical dispatch. The old claim/result, heartbeat and health contracts remain byte-for-byte compatible; their dispatch_enabled=false describes those non-printing protocols, not the new live contract.

A Tools Admin can authorize a fresh **Physical test — one label** in the queue, with a separate confirmation checkbox. A compatible Mac worker must be explicitly enabled for live tests (not implemented in this server PR). Do not queue a physical test until that worker is ready: authorization expires ten minutes after creation. Only the validated ql1110-dk1247 development printer, currently enabled and credential-authorized, is eligible. No real child data.

All routes are authenticated HTTPS POST JSON, scoped to the printer and original credential generation. Responses are private/no-store. Use the same persistent claim ID rules as the simulation, but a separate live ledger, never a simulation claim ID. Envelope:

```json
{"protocol_version":1,"live_test_only":true,"send_granted":false,"job":{"job_id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","claim_id":"bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb","printer_id":"kids-printer-1","profile":"ql1110-dk1247","kind":"live_test","label_count":1,"state":"claimed","dispatch_eligible":true,"evidence":null}}
```

- POST /wp-json/surfside/v1/kids-print-service/live-claim: same exact request as the protocol-only claim route (protocol_version, printer_id, claim_id). Returns job:null when no eligible live job exists, or the durable claimed/replayed row. Never grants transmission. A claim ID belonging to another kind, printer or generation conflicts.
- POST /wp-json/surfside/v1/kids-print-service/live-start: same request plus job_id. Only the successful claimed -> sending compare-and-set returns send_granted=true. Requires current scope, enabled validated profile, recent ready health and heartbeat, and authorization within ten minutes. Replay always returns send_granted=false. A lost response is NOT permission to transmit; preserve local state and reconcile. The Mac must commit its local sending intent before this request and independently verify fresh printer preflight and pinned identity before any transmission. Never send on a claim alone, after timeout or after restart from sending. A start grant cannot recall an already transmitted label.
- POST /wp-json/surfside/v1/kids-print-service/live-result: start request plus outcome and evidence. Accepted outcomes submitted, completed, uncertain. The original authenticated agent must report actual IPP observations after matching the physical printer UUID, exact job ID, job UUID and job name. Use job name surfside-<claim_id> when submitting. A submitted observation is nonterminal and retains the printer slot; completed requires IPP state completed, exact reason job-completed-successfully and impressions_completed=1. Evidence is an exact object:

```json
{"printer_uuid":"urn:uuid:00000000-0000-4000-8000-000000000001","ipp_job_id":42,"ipp_job_uuid":"urn:uuid:00000000-0000-4000-8000-000000000002","ipp_job_name":"surfside-bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb","job_state":"completed","job_state_reasons":"job-completed-successfully","impressions_completed":1}
```

Submitted evidence uses pending, pending-held, processing or processing-stopped, machine-readable IPP reason(s) (comma-delimited), and null/0/1 impressions. Identity cannot change and observed counts cannot decrease. A completed observation releases the slot. Uncertain uses evidence:null, retains any previously recorded evidence and holds the printer slot. It can only be resolved to completed on verified matching evidence through this contract; there is deliberately no automatic retry, lease expiry, discard or release of potentially printed jobs. Evidence is an authenticated Mac report, not an independent WordPress query of the printer. Do not claim completion from submission success or printer idle state.

Results are accepted only after a send grant was durably recorded, even if the printer is subsequently disabled. Exact result replay is idempotent. A Tools Admin may cancel a live job only while queued or claimed, before a grant; a cancelled claim replay never grants transmission. Credential rotation invalidates access to the old claim; do not rotate or revoke during unresolved physical jobs, or bypass the hold by deleting job records. Operator reconciliation and credential recovery for those cases remain separate work. Existing protocol-only cancellation cannot touch live jobs.

Server acceptance: after CI, merge/deploy, explicitly upgrade schema v4 to v5. Verify configuration, existing queue history, normal heartbeat and health remain intact and a protocol-only test still simulates. Confirm physical test form is separate. **Do not queue a physical job or manually exercise live-start until the opt-in Mac live worker is implemented and reviewed.** No labels should print in this PR. The next Mac milestone will integrate the one-label renderer, persistent send intent, one-time grant, pinned IPP identity and verified results. Production QL-820NWBc remains unvalidated.


### Opt-in session-aware family discovery

Legacy heartbeat request {"protocol_version":1} and its exact response fields are unchanged. A compatible worker may send {"protocol_version":1,"session_poll_hint":true}; its authenticated response adds only the integer family_poll_seconds (2 or 60). The server returns 2 while any valid session is open (including manually opened sessions), within 60 seconds before a scheduled opening, or when the schedule query fails; otherwise it returns 60. UTC session boundaries are used, closed/expired sessions excluded. No session names, IDs, child information or new authorization are provided. This is advisory only: pending claims, active print verification, synthetic test discovery, health and heartbeat retain their independent requirements. A future worker must re-evaluate idle deadlines when a heartbeat changes the hint, preserve fast recovery on unknown schedule, and never slow outstanding claims. Existing workers incur no schedule query. No schema migration or global background work. Deploy Tools before enabling the new worker negotiation. CI and live verification pending.
