"""Validate localization coverage and generated release archive integrity."""
from pathlib import Path
import hashlib
import json
import re
import zipfile

root = Path(__file__).resolve().parents[1]
catalogs = {
    language: json.loads((root / f"locales/{language}.json").read_text(encoding="utf-8"))
    for language in ("en", "ru", "uk")
}
keys = set(catalogs["en"]["messages"])
for language, catalog in catalogs.items():
    assert set(catalog["messages"]) == keys, f"Incomplete {language} catalog"
    for key, translated in catalog["messages"].items():
        assert sorted(re.findall(r"\{[a-zA-Z0-9_]+\}", key)) == sorted(
            re.findall(r"\{[a-zA-Z0-9_]+\}", translated)
        ), f"Placeholder mismatch in {language}: {key}"
manifest = json.loads((root / "dist/update-manifest.json").read_text(encoding="utf-8"))
package = root / "dist/webpulse-update.zip"
assert hashlib.sha256(package.read_bytes()).hexdigest() == manifest["sha256"]
with zipfile.ZipFile(package) as archive:
    assert archive.testzip() is None
    assert set(archive.namelist()) == set(manifest["files"])
    assert "config.local.php" not in archive.namelist()
    assert not any(name.startswith("var/") or name.endswith(".sqlite") for name in archive.namelist())
    for name, digest in manifest["files"].items():
        assert hashlib.sha256(archive.read(name)).hexdigest() == digest
print("All catalog and release integrity checks passed.")
