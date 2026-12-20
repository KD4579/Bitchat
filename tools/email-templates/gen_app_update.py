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
    '<strong>2.</strong> Tap <strong>Update now</strong> and keep Bitchat open for a few seconds.<br>'
    '<strong>3.</strong> Tap <strong>Update</strong> when Android asks.'
    f'<div style="font-size:13px;color:{MUTED};margin-top:8px;">The update replaces your current app, so you keep one Bitchat icon. '
    'Your account and messages stay the same.</div>'
    '</td></tr></table>'
)

html = campaign_layout(
    "brand", "&#128241;", f"Bitchat {version} is here", "One Bitchat icon, no password to retype",
    p("Hi <strong>{{FIRST_NAME}}</strong>,")
    + p("The new Bitchat app for Android tidies up your phone: if you also have an old Bitchat web shortcut, "
        "the app offers to remove it, so you see Bitchat just once. And moving to the app no longer needs your password.")
    + steps
    + button(f"Get Bitchat {version} ({size})", link)
    + small('No app yet? The same button installs it, with every step shown. On iPhone, iPad or a computer, the page shows the steps for your device.', True)
    + '<div style="height:24px;"></div>'
    + eyebrow("What is new", BRAND[2])
    + feature_rows([
        ("&#129529;", "One icon", "The app finds the old Bitchat web shortcut and removes it with one tap on OK.", BRAND[0]),
        ("&#128273;", "No password to retype", "On the web shortcut, tap Open in the Bitchat app: the app opens already logged in.", BRAND[1]),
        ("&#9889;", "Updates that finish", "You see the download progress, and if you leave the app, an alert lets you tap to install.", BRAND[2]),
    ])
    + '<div style="height:8px;"></div>'
    + panel("&#128161;&nbsp; <strong>Saved your password for bitchat.live?</strong> It still works: it is the same account on bitchat.social. "
            "On the login screen, tap the username box, then the <strong>key icon</strong> above the keyboard, and choose your bitchat.live login.", border=BRAND[2]),
)
meta = dict(
    key="app_update", name="App update", icon="📱",
    description=f"Android app {version}: one Bitchat icon (removes the old web shortcut), no password to retype, saved bitchat.live passwords.",
    subject="{{FIRST_NAME}}, Bitchat " + version + ": one icon, no password to retype",
    preheader="The new app removes the old Bitchat web shortcut for you. Your account and messages stay the same.")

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
