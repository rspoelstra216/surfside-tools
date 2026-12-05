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
