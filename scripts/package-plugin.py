#!/usr/bin/env python3
"""Build uploadable OJS plugin archives (.tar.gz and .zip) and SHA256SUMS.txt.

Usage:
    python3 scripts/package-plugin.py [--version 1.0.0] [--out-dir dist]
"""

from __future__ import annotations

import argparse
import hashlib
import os
import re
import sys
import tarfile
import xml.etree.ElementTree as ET
import zipfile
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parent.parent
VERSION_XML = REPO_ROOT / "version.xml"

# Explicit allowlist of runtime plugin files/directories to include in OJS archives
PLUGIN_ROOT_FILES = ("VeracityPlugin.php", "version.xml", "README.md", "LICENSE")
PLUGIN_ROOT_DIRS = ("classes", "docs", "locale", "public", "registry", "templates")


def read_version_xml() -> dict[str, str]:
    if not VERSION_XML.is_file():
        sys.exit(f"ERROR: Missing {VERSION_XML}")

    tree = ET.parse(VERSION_XML)
    root = tree.getroot()
    fields = {
        tag: (root.findtext(tag) or "").strip()
        for tag in ("application", "type", "release", "date", "class")
    }
    missing = [k for k, v in fields.items() if not v]
    if missing:
        sys.exit(f"ERROR: Missing required tags in version.xml: {', '.join(missing)}")
    if not re.fullmatch(r"\d+\.\d+\.\d+\.\d+", fields["release"]):
        sys.exit(f"ERROR: Invalid OJS 4-part <release> in version.xml: {fields['release']}")
    return fields


def normalize_tag_to_version(tag: str) -> str:
    return tag[1:] if tag.startswith("v") else tag


def check_tag_matches_release(version: str, release: str) -> None:
    """Verify tag version (e.g. 1.0.0 or 1.0.0-1 or 1.0.0.0) aligns with OJS 4-part <release>."""
    parts = re.split(r"[.-]", version)
    if len(parts) == 3:
        expected = f"{parts[0]}.{parts[1]}.{parts[2]}.0"
    elif len(parts) == 4:
        expected = ".".join(parts)
    else:
        sys.exit(f"ERROR: Unsupported version format '{version}' (expected X.Y.Z, X.Y.Z-W, or X.Y.Z.W)")

    if expected != release:
        sys.exit(
            f"ERROR: Tag/version '{version}' (expects OJS release '{expected}') "
            f"does not match version.xml <release>{release}</release>"
        )


def collect_plugin_files(app_name: str) -> list[tuple[Path, str]]:
    files: list[tuple[Path, str]] = []

    for fname in sorted(PLUGIN_ROOT_FILES):
        fpath = REPO_ROOT / fname
        if fpath.is_file():
            files.append((fpath, f"{app_name}/{fname}"))

    for dname in sorted(PLUGIN_ROOT_DIRS):
        dpath = REPO_ROOT / dname
        if not dpath.is_dir():
            continue
        for root, dirs, filenames in os.walk(dpath):
            dirs[:] = sorted(d for d in dirs if not d.startswith("."))
            for filename in sorted(filenames):
                if filename.startswith("."):
                    continue
                full_path = Path(root) / filename
                rel_path = full_path.relative_to(REPO_ROOT).as_posix()
                files.append((full_path, f"{app_name}/{rel_path}"))

    return files


def build_packages(version: str, out_dir: Path, check_tag: bool) -> list[Path]:
    meta = read_version_xml()
    app_name = meta["application"]
    release = meta["release"]

    if check_tag:
        check_tag_matches_release(version, release)

    out_dir.mkdir(parents=True, exist_ok=True)
    files = collect_plugin_files(app_name)
    if not files:
        sys.exit("ERROR: No plugin files found to package")

    tgz_path = out_dir / f"{app_name}-{version}.tar.gz"
    with tarfile.open(tgz_path, "w:gz") as tf:
        for full_path, arcname in files:
            ti = tf.gettarinfo(str(full_path), arcname=arcname)
            ti.uid = 0
            ti.gid = 0
            ti.uname = "root"
            ti.gname = "root"
            ti.mode = 0o644
            ti.mtime = 0
            with full_path.open("rb") as fh:
                tf.addfile(ti, fh)

    zip_path = out_dir / f"{app_name}-{version}.zip"
    with zipfile.ZipFile(zip_path, "w", compression=zipfile.ZIP_DEFLATED) as zf:
        for full_path, arcname in files:
            zi = zipfile.ZipInfo(arcname, date_time=(2025, 1, 1, 0, 0, 0))
            zi.compress_type = zipfile.ZIP_DEFLATED
            zi.external_attr = 0o644 << 16
            zf.writestr(zi, full_path.read_bytes())

    sums_path = out_dir / "SHA256SUMS.txt"
    sum_lines = []
    for artifact in (tgz_path, zip_path):
        digest = hashlib.sha256(artifact.read_bytes()).hexdigest()
        sum_lines.append(f"{digest}  {artifact.name}")
    sums_path.write_text("\n".join(sum_lines) + "\n", encoding="utf-8")

    print(f"Packaged {len(files)} files for {app_name} (OJS release {release}):")
    for line in sum_lines:
        print(f"  {line}")
    return [tgz_path, zip_path, sums_path]


def main() -> None:
    parser = argparse.ArgumentParser(description="Package the Veracity OJS plugin for release.")
    parser.add_argument(
        "--version",
        help="Package version (e.g. 1.0.0 or v1.0.0). Defaults to version.xml <release>.",
    )
    parser.add_argument(
        "--out-dir",
        default="dist",
        help="Output directory for archives and SHA256SUMS.txt (default: dist).",
    )
    parser.add_argument(
        "--check-tag",
        action="store_true",
        help="Fail if --version does not match version.xml <release>.",
    )
    args = parser.parse_args()

    meta = read_version_xml()
    if args.version:
        version = normalize_tag_to_version(args.version)
    else:
        parts = meta["release"].split(".")
        version = ".".join(parts[:3]) if parts[3] == "0" else meta["release"]

    build_packages(version, Path(args.out_dir), check_tag=args.check_tag)


if __name__ == "__main__":
    main()
