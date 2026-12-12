"""Build versioned WebPulse release assets from a clean checkout."""
from pathlib import Path
import hashlib
import json
import zipfile

root = Path(__file__).resolve().parents[1]
destination = root / "dist"
destination.mkdir(exist_ok=True)
version = json.loads((root / "version.json").read_text(encoding="utf-8"))["version"]
allowed_directories = {"src", "bin", "database", "locales", "public"}
allowed_root_files = {
    ".htaccess", "README.md", "LANGUAGES.md", "CHANGELOG.md",
    "LICENSE", "index.php", "config.example.php", "version.json",
}
files = {}
for path in sorted(root.rglob("*")):
    if not path.is_file() or path.is_symlink():
        continue
    relative = path.relative_to(root)
    if relative.parts[0] in allowed_directories or relative.as_posix() in allowed_root_files:
        files[relative.as_posix()] = path
for name in ("webpulse-installer.zip", "webpulse-update.zip"):
    with zipfile.ZipFile(destination / name, "w", zipfile.ZIP_DEFLATED) as archive:
        for relative, path in files.items():
            archive.write(path, relative)
        if name == "webpulse-installer.zip":
            archive.writestr("var/.htaccess", "Require all denied\n")
            archive.writestr("var/.gitkeep", "")
    with zipfile.ZipFile(destination / name) as archive:
        assert archive.testzip() is None
manifest = {
    "version": version,
    "minimum_php": "8.2",
    "compatible_schemas": [1, 2],
    "sha256": hashlib.sha256((destination / "webpulse-update.zip").read_bytes()).hexdigest(),
    "files": {name: hashlib.sha256(path.read_bytes()).hexdigest() for name, path in files.items()},
}
(destination / "update-manifest.json").write_text(
    json.dumps(manifest, indent=2) + "\n", encoding="utf-8"
)
names = ("webpulse-installer.zip", "webpulse-update.zip", "update-manifest.json")
(destination / "SHA256SUMS").write_text(
    "".join(hashlib.sha256((destination / name).read_bytes()).hexdigest() + "  " + name + "\n" for name in names),
    encoding="utf-8",
)
print(f"Built WebPulse {version} assets in {destination}")
