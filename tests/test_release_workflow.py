"""Guard for the sibling checkouts of the release workflow."""

from __future__ import annotations

import re
from pathlib import Path


def test_releases_build_against_the_sibling_repositories_at_the_same_tag() -> None:
    """A tag push must build against the matching siblings, never a moving ``main``."""
    workflows = Path(__file__).resolve().parents[1] / ".github" / "workflows"
    for name in ("release.yml",):
        workflow = (workflows / name).read_text(encoding="utf-8")
        assert (
            "SIBLING_REF: ${{ github.event_name == 'push' && github.ref_name || 'main' }}"
            in workflow
        ), name
        refs = re.findall(r"repository: albertsdk/hsync-common\n\s+ref: (.+)", workflow)
        assert refs, name
        assert set(refs) == {"${{ env.SIBLING_REF }}"}, name
