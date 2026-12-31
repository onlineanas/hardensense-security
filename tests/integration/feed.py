"""Makes answers in the shape of the vulnerability services, with invented records."""
import json, os, tempfile, uuid

def record(kind, slug, title="Invented flaw", to="*", to_in=True, frm="*", score=None, fixes=(), informational=False, cve=None):
    return {"id": str(uuid.uuid5(uuid.NAMESPACE_URL, kind + slug + title)), "title": title, "informational": informational, "description": "x" * 600,
        "software": [{"type": kind, "name": slug, "slug": slug, "affected_versions": {f"{frm} - {to}": {"from_version": frm, "from_inclusive": True, "to_version": to, "to_inclusive": to_in}}, "patched": bool(fixes), "patched_versions": list(fixes), "remediation": "Update"}],
        "references": ["https://example.org/a"], "cwe": None, "cvss": None if score is None else {"vector": "CVSS:3.1/AV:N", "score": score, "rating": "High"}, "cve": cve, "cve_link": None, "researchers": ["Test"], "published": "2026-01-01 00:00:00", "updated": None,
        "copyrights": {"message": "Notice", "defiant": {"notice": "Copyright 2012-2026 Defiant Inc.", "license": "L", "license_url": "https://example.org"}, **({"mitre": {"notice": "Copyright 1999-2026 The MITRE Corporation", "license": "L", "license_url": "https://example.org"}} if cve else {})}}

def members(records):
    """The records as members of an object, without the outer braces."""
    return ",".join(json.dumps(r["id"]) + ":" + json.dumps(r) for r in records).encode()

def filler(megabytes):
    """A file with many records about plugins that nobody has. Titles hold signs that could confuse a reader."""
    path = os.path.join(tempfile.gettempdir(), f"hs-filler-{megabytes}.json")
    if not os.path.exists(path):
        with open(path + ".new", "wb") as f:
            i = 0
            while f.tell() < megabytes * 1048576:
                r = record("plugin", f"nobody-has-{i}", 'Odd "title" {with] \\ signs \u00e9 \\" ' + str(i), score=5.0)
                r["description"] = "d" * 1900
                f.write(b"," + members([r])); i += 1
        os.replace(path + ".new", path)
    return path
