"""Keep the configuration reference honest against the code that enforces it.

`docs/configuration.md` is the user-facing reference for every `HSYNC_*` key.
The ranges it documents are enforced by `packaging/Apkg/web/config_set.php`
(`INT_RANGES`), so a change there without a docs change would leave operators
with a wrong reference: this test fails in that case.
"""

from __future__ import annotations

import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
CONFIG_SET = ROOT / "packaging" / "Apkg" / "web" / "config_set.php"
ENV_LIB = ROOT / "packaging" / "Apkg" / "web" / "env_lib.php"
REFERENCE = ROOT / "docs" / "configuration.md"

_RANGE_RE = re.compile(r"'(HSYNC_[A-Z0-9_]+)' => \[(\d+), (\d+), (\d+)\],")


def _clamped_ranges() -> dict[str, tuple[int, int, int]]:
    """Map each clamped key to (min, max, fallback) from config_set.php."""
    php = CONFIG_SET.read_text(encoding="utf-8")
    block = php.split("const INT_RANGES = [", 1)[1].split("\n];", 1)[0]
    ranges = {
        key: (int(minimum), int(maximum), int(fallback))
        for key, minimum, maximum, fallback in _RANGE_RE.findall(block)
    }
    assert len(ranges) == block.count("=>"), "INT_RANGES entry not understood"
    return ranges


def _documented_rows() -> dict[str, tuple[str, str]]:
    """Map each documented key to (default cell, allowed cell)."""
    rows: dict[str, tuple[str, str]] = {}
    for line in REFERENCE.read_text(encoding="utf-8").splitlines():
        if not line.startswith("| `HSYNC_"):
            continue
        cells = [cell.strip() for cell in line.strip().strip("|").split("|")]
        if len(cells) < 3:
            continue
        rows[cells[0].strip("`")] = (cells[1], cells[2])
    return rows


def test_every_documented_key_is_whitelisted() -> None:
    """A documented key that the web UI cannot persist is a dead instruction."""
    php = ENV_LIB.read_text(encoding="utf-8")
    block = php.split("const HSYNC_CONFIG_KEYS = [", 1)[1].split("];", 1)[0]
    whitelisted = set(re.findall(r"'(HSYNC_[A-Z0-9_]+)'", block))
    documented = set(_documented_rows())
    assert documented, "no HSYNC_* rows found in docs/configuration.md"
    assert documented <= whitelisted, sorted(documented - whitelisted)


def test_documented_ranges_match_the_clamping_code() -> None:
    """Every clamped key documents the same default, minimum and maximum."""
    rows = _documented_rows()
    problems: list[str] = []

    for key, (minimum, maximum, fallback) in sorted(_clamped_ranges().items()):
        row = rows.get(key)
        if row is None:
            problems.append(f"{key}: missing from docs/configuration.md")
            continue
        default_cell, allowed_cell = row

        if default_cell.strip("`") != str(fallback):
            problems.append(
                f"{key}: docs default {default_cell!r} != config_set fallback {fallback}"
            )
        for label, value in (("min", minimum), ("max", maximum)):
            if not re.search(rf"(?<![\d.]){value}(?![\d.])", allowed_cell):
                problems.append(
                    f"{key}: docs do not mention the {label} {value} ({allowed_cell!r})"
                )

    assert not problems, "\n".join(problems)
