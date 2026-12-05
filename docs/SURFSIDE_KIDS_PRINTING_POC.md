# Surfside Kids Check-In — Phase 1: wireless printing proof of concept

Parent requirements: [SURFSIDE_KIDS_CHECKIN_REQUIREMENTS.md](SURFSIDE_KIDS_CHECKIN_REQUIREMENTS.md).

Status: proposed test procedure; no hardware result recorded. This is a development-only experiment, not a production print service. Do not connect it to live family records or deploy it as part of WordPress.

## Equipment

- One Brother QL-820NWBc (do not purchase a second until the first passes).
- Mac mini, initially on a network where the printer is reachable.
- 62 mm continuous black/white Brother-compatible stock for the first test (verify the installed roll; DK-2205 is an example). Optional DK-22251 black/red stock for a separate experiment.
- Printer IP address from its network settings; reserve it in DHCP when practical.

The printer and Mac may initially be tested at home. Repeat network checks at church from the Mac's intended network to each intended station location. Do not expose TCP printing ports to the internet, bridge networks, or open guest access to the printer.

## A. Test the normal Mac printing path

1. Connect the Brother to Wi-Fi using its documented setup procedure.
2. Add the printer in macOS System Settings > Printers & Scanners using the supported Brother/AirPrint option available for the device.
3. Print a test label; check media selection, orientation and cutting.
4. Record macOS version, printer firmware, connection type, stock, and whether a driver or AirPrint is used.
5. Run `lpstat -p -d` and `lpoptions -p QUEUE_NAME -l` (replace QUEUE_NAME with the actual queue) to identify the queue and supported media options. Use only media options reported by that queue. A successful submission is not proof of physical printing.

## B. Generate three synthetic labels

Run these commands in Terminal on the Mac. Use a dedicated directory and a virtual environment; no changes to the existing audio or development environments.

```sh
mkdir -p ~/surfside-print-poc
cd ~/surfside-print-poc
python3 -m venv .venv
source .venv/bin/activate
python -m pip install Pillow 'qrcode[pil]'
```

The following sample is deliberately limited to fictional data and a non-production QR payload. The 696-pixel printable width corresponds to the candidate 62 mm continuous stock. Height, stock, font sizes and margins are experimental.

```sh
python - <<'PY'
from PIL import Image, ImageDraw, ImageFont
import qrcode

W, H = 696, 540
CODE = "K7M4"

def font(size):
    return ImageFont.load_default(size=size)

def canvas():
    im = Image.new("RGB", (W, H), "white")
    return im, ImageDraw.Draw(im)

def text(d, pos, value, size, fill="black"):
    d.text(pos, value, font=font(size), fill=fill)

def child(filename, name, group, allergy=None, birthday=False, restricted=False):
    im, d = canvas()
    text(d, (24, 18), "SURFSIDE KIDS | TEST ONLY", 25)
    d.line((24, 62, 672, 62), fill="black", width=3)
    text(d, (24, 80), name, 56)
    text(d, (24, 150), group, 36)
    text(d, (24, 200), "Sunday service - sample", 25)
    d.rounded_rectangle((24, 250, 268, 348), radius=9, outline="black", width=4)
    text(d, (45, 260), CODE, 63)
    if birthday:
        # Cake icon: base, icing, and three candles.
        d.rectangle((310, 291, 382, 338), outline="black", width=4)
        d.line((310, 307, 382, 307), fill="black", width=4)
        for x in (325, 346, 367):
            d.line((x, 271, x, 291), fill="black", width=4)
            d.ellipse((x-3, 261, x+3, 268), fill="black")
        text(d, (300, 349), "Birthday", 20)
    if restricted:
        # Shield icon: do not reveal restricted person's identity.
        d.polygon([(470, 262), (532, 262), (532, 301),
                   (501, 336), (470, 301)], outline="black", width=4)
        d.line((501, 274, 501, 298), fill="black", width=5)
        d.ellipse((498, 305, 504, 311), fill="black")
        text(d, (445, 349), "Pickup alert", 20)
    if allergy:
        d.rectangle((24, 397, 672, 511), fill="black")
        text(d, (40, 407), "ALLERGY ALERT", 30, "white")
        text(d, (40, 451), allergy, 37, "white")
    im.save(filename)

child("test-child-1.png", "Sample Child A", "Kids Cove",
      allergy="Peanuts, dairy", birthday=True, restricted=True)
child("test-child-2.png", "Sample Child B", "Nursery")

im, d = canvas()
text(d, (24, 18), "SURFSIDE | GUARDIAN TEST", 27)
d.line((24, 62, 672, 62), fill="black", width=3)
text(d, (24, 95), CODE, 100)
text(d, (24, 220), "2 sample children", 32)
text(d, (24, 275), "Not a valid claim tag", 26)
qr = qrcode.QRCode(box_size=6, border=4)
qr.add_data("SURFSIDE-POC-NOT-VALID")
qr.make(fit=True)
im.paste(qr.make_image(fill_color="black", back_color="white").convert("RGB"),
         (432, 126))
im.save("test-guardian.png")
PY
open test-child-1.png test-child-2.png test-guardian.png
```

Check that the three images are readable and share the same sample code. The sample generator is not the final label engine and does not accept real family data.

## C. Test driverless raster transport

Brother provides raster command documentation for the QL-820NWB/QL-820NWBc. The third-party brother_ql CLI lists the QL-820NWB, not explicitly the c revision, so compatibility is an open test. It also documents that its network backend does not report printer status (including paper-out). Do not adopt it as the final production transport solely because these tests print.

Use a separate virtual environment for the experimental transport to isolate dependency conflicts.

```sh
python3 -m venv .transport-venv
source .transport-venv/bin/activate
python -m pip install brother_ql
brother_ql --version
brother_ql info labels
```

If dependency or model errors occur, capture the error and Python/package versions; do not change system Python or other project environments to force compatibility. The package is GPL-3.0; review licensing and maintenance before any production adoption. This procedure uses the external CLI only and does not vendor it.

Set the actual printer IP in the following command; the address shown is a placeholder. Confirm raw network printing is enabled only on the trusted network.

```sh
PRINTER_IP=192.168.1.21
nc -vz -w 3 "$PRINTER_IP" 9100
brother_ql -b network -m QL-820NWB -p "tcp://$PRINTER_IP:9100" print -l 62 -r 0 test-child-1.png
```

Observe the physical result before continuing. If the roll is not 62 mm continuous black/white, stop and select the correct stock/CLI media option; do not send mismatched jobs.

After the first successful print, try the other child and guardian labels with the same command, substituting the image filename. Then try a single submission with all three image paths and count the physical labels and cuts. Scan the sample guardian QR with a phone; it should contain only the literal test string. Compare with the normal Mac queue path. Never automatically retry a job with an uncertain outcome.

For black/red stock, use only after checking the CLI media list and red option against the exact installed stock. Black/red support is optional; monochrome warnings must remain legible. Record results independently.

## D. Hardware acceptance checklist

| Test | Evidence / pass condition | Result |
|---|---|---|
| Single label | Readable, correct size, no clipping, clean cut | Not run |
| Family batch | Two child labels and one guardian tag, same code, no extra copies | Not run |
| No guardian tag | Only two requested child labels | Not run |
| Safety and birthday icons | Legible icons and allergy text, including monochrome | Not run |
| QR | Phone reads synthetic payload consistently | Not run |
| Repeated jobs | Ten test batches; count labels, record latency and any errors | Not run |
| Paper out | Record actual printer/driver status, queue behavior and recovery; no blind retries | Not run |
| Printer offline | Confirm observed failure vs uncertain outcome, reconnect and inspect for duplicates | Not run |
| Interrupted submission | On test data only, disconnect Wi-Fi during a job; inspect physical output before retrying | Not run |
| Restart | Mac and printer restart, reconnect, inspect pending jobs before resubmitting | Not run |
| Two-building reachability | Mac on intended church network can reach printer in both intended locations without exposing it to guests | Not run |
| Black/red media | Optional: verify correct red/black rendering, cost and readability | Not run |

Record exact commands, package versions, elapsed time, physical label count and driver/printer messages for each test. If transport cannot establish whether a label printed, mark it uncertain rather than successful. Do not use children’s information in evidence or logs.

## E. Exit criteria and next PR

Select the production transport only after the above results are reviewed. If the normal Mac queue or raster CLI lacks required status handling, investigate a supported status-capable protocol or driver and explicitly design uncertain-job reconciliation.

The production print service belongs in its own repository (proposed `surfside-print-service`); no WordPress runtime, schema, APIs, credentials, or background services are introduced by this document. A later PR will implement the service with synthetic jobs, station routing, authenticated outbound queue access, scoped credentials, status reporting and conservative retry handling. The second printer and live rollout remain gated on hardware acceptance.

References:
- [Brother QL-820NWB/820NWBc manuals and raster command reference](https://support.brother.com/g/b/manualtop.aspx?c=us&lang=en&prod=lpql820nwbeus)
- [brother_ql CLI documentation and network backend limitations](https://github.com/pklaus/brother_ql)
