#!/usr/bin/env python3
"""Generate the "app update" campaign template (assets/email-campaigns/app_update.html).

Adds or replaces only its own entry in manifest.json, so the other templates stay listed.
Usage: python3 gen_app_update.py 1.0.8 "2.8 MB" [preview_dir]
"""
import json, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from gen_emails import FONT, INK, MUTED, SOFT, BRAND, THEMES, LOGO, SITE, button, p, small, panel
from gen_campaigns import campaign_layout, eyebrow, feature_rows, UTM, SAMPLE

version = sys.argv[1] if len(sys.argv) > 1 else "1.0.8"
size = sys.argv[2] if len(sys.argv) > 2 else "2.8 MB"
link = "{{SITE_URL}}/get-app.html?" + UTM + "&amp;utm_campaign=app_update"

steps = (
    '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:6px 0 20px;">'
    f'<tr><td style="background:{SOFT};border-radius:16px;padding:18px 22px;font-family:{FONT};font-size:15px;line-height:26px;color:{INK};">'
    f'<div style="font-size:12px;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;color:{MUTED};margin-bottom:6px;">Already have the app?</div>'
    '<strong>1.</strong> Open Bitchat on your phone.<br>'
    '<strong>2.</strong> Tap <strong>Update now</strong> in the message that appears.<br>'
    '<strong>3.</strong> Tap <strong>Update</strong> when Android asks.'
    f'<div style="font-size:13px;color:{MUTED};margin-top:8px;">The update replaces your current app, so you keep one Bitchat icon. '
    'Your account and messages stay the same.</div>'
    '</td></tr></table>'
)

html = campaign_layout(
    "brand", "&#128241;", f"Bitchat {version} is here", "Updating now takes one tap",
    p("Hi <strong>{{FIRST_NAME}}</strong>,")
    + p(f"A new version of the Bitchat app for Android is ready. From now on, updates install right inside the app: "
        "no hunting for downloaded files, and no second Bitchat icon on your phone.")
    + steps
    + button(f"Get Bitchat {version} ({size})", link)
    + small('No app yet? The same button installs it. On iPhone, iPad or a computer, the page shows the steps for your device.', True)
    + '<div style="height:24px;"></div>'
    + eyebrow("Why use the app", BRAND[2])
    + feature_rows([
        ("&#128276;", "Alerts when the app is closed", "New messages and followers, even when Bitchat isn&rsquo;t open.", BRAND[0]),
        ("&#128222;", "Better calls", "Voice and video calls with the loudspeaker and earpiece switch.", BRAND[1]),
        ("&#9889;", "One-tap updates", "New versions install themselves when you say yes.", BRAND[2]),
    ])
    + '<div style="height:8px;"></div>'
    + panel("&#128161;&nbsp; <strong>Two Bitchat icons?</strong> If you once added Bitchat to your home screen from Chrome, "
            "press and hold that icon and tap <strong>Remove</strong>. Keep the app.", border=BRAND[2]),
)
meta = dict(
    key="app_update", name="App update", icon="📱",
    description=f"Android app {version}: update in one tap from inside the app; same app, one icon.",
    subject="{{FIRST_NAME}}, Bitchat " + version + " is here: update in one tap",
    preheader="Open the app and tap Update now. You keep one Bitchat icon, and your account stays the same.")

if __name__ == "__main__":
    root = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", ".."))
    out = os.path.join(root, "assets", "email-campaigns")
    os.makedirs(out, exist_ok=True)
    assert len(html) < 60000
    open(os.path.join(out, "app_update.html"), "w").write(html)
    mpath = os.path.join(out, "manifest.json")
    manifest = json.load(open(mpath)) if os.path.exists(mpath) else []
    manifest = [m for m in manifest if m.get("key") != "app_update"] + [meta]
    json.dump(manifest, open(mpath, "w"), ensure_ascii=False, indent=1)
    if len(sys.argv) > 3:
        os.makedirs(sys.argv[3], exist_ok=True)
        s = html.replace(LOGO, "../email-logo.png").replace("<!--BONUS-->", "").replace("<!--/BONUS-->", "")
        for a, b in SAMPLE.items():
            s = s.replace("{{" + a + "}}", b)
        open(os.path.join(sys.argv[3], "c_app_update.html"), "w").write(
            '<!doctype html><html><head><meta charset="utf-8"></head><body style="margin:0">' + s + '</body></html>')
    print("app_update", len(html), "bytes; manifest entries:", len(manifest))
