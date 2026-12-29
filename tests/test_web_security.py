"""Behavioural tests of the endpoint guard, the save rules and the daemon scripts."""

from __future__ import annotations

import json
import os
import shutil
import signal
import subprocess
import sys
import time
from collections.abc import Iterator, Mapping
from pathlib import Path

import pytest

PKG = Path(__file__).resolve().parents[1] / "packaging" / "Apkg"
WEB = PKG / "web"
ENDPOINTS = sorted(p.name for p in WEB.glob("*.php") if p.name != "env_lib.php")
READS = {"config_get.php", "hsyncignore_get.php", "log_get.php"}
PAGE = {"HTTP_X_REQUESTED_WITH": "XMLHttpRequest", "HTTP_SEC_FETCH_SITE": "same-origin"}

requires_php = pytest.mark.skipif(shutil.which("php") is None, reason="php CLI not available")


def _php(
    tmp_path: Path,
    script: Path,
    server: Mapping[str, str],
    post: Mapping[str, str] | None = None,
    defines: Mapping[str, str] | None = None,
) -> str:
    """Run a script with the given request and return its output."""
    request = tmp_path / "request.json"
    request.write_text(
        json.dumps({"server": dict(server), "post": dict(post or {}), "def": dict(defines or {})})
    )
    prepend = tmp_path / "prepend.php"
    prepend.write_text(
        f"<?php $r = json_decode(file_get_contents('{request}'), true);"
        "foreach ($r['server'] as $k => $v) { $_SERVER[$k] = $v; }"
        "foreach ($r['def'] as $k => $v) { define($k, $v); }"
        "$_POST = $r['post'];"
    )
    result = subprocess.run(
        ["php", "-d", f"auto_prepend_file={prepend}", "-d", "display_errors=0", str(script)],
        capture_output=True,
        text=True,
        check=False,
    )
    return result.stdout


# ── request guard ────────────────────────────────────────────────────────
@requires_php
@pytest.mark.parametrize("endpoint", ENDPOINTS)
@pytest.mark.parametrize(
    "headers",
    [
        {},
        {"HTTP_X_REQUESTED_WITH": "XMLHttpRequest", "HTTP_SEC_FETCH_SITE": "cross-site"},
        {"HTTP_X_REQUESTED_WITH": "XMLHttpRequest", "HTTP_SEC_FETCH_SITE": "same-site"},
    ],
)
def test_every_endpoint_refuses_a_request_from_another_page(
    tmp_path: Path, endpoint: str, headers: dict[str, str]
) -> None:
    method = "GET" if endpoint in READS or endpoint == "service.php" else "POST"
    reply = json.loads(_php(tmp_path, WEB / endpoint, {"REQUEST_METHOD": method, **headers}))
    assert reply == {"ok": False, "error": "forbidden"}


@requires_php
@pytest.mark.parametrize("endpoint", [e for e in ENDPOINTS if e != "service.php"])
def test_every_endpoint_enforces_its_method(tmp_path: Path, endpoint: str) -> None:
    method = "POST" if endpoint in READS else "GET"
    reply = json.loads(_php(tmp_path, WEB / endpoint, {"REQUEST_METHOD": method, **PAGE}))
    assert reply["error"] == "method_not_allowed"


@requires_php
def test_service_actions_need_a_post(tmp_path: Path) -> None:
    script = tmp_path / "get.php"
    for action in ("start", "stop", "restart"):
        script.write_text(f"<?php $_GET['action'] = '{action}'; require '{WEB}/service.php';")
        reply = json.loads(_php(tmp_path, script, {"REQUEST_METHOD": "GET", **PAGE}))
        assert reply["error"] == "invalid_action"
    posted = _php(
        tmp_path, WEB / "service.php", {"REQUEST_METHOD": "POST", **PAGE}, {"action": "status"}
    )
    assert json.loads(posted)["error"] == "invalid_action"


def test_the_page_has_one_fetch_wrapper() -> None:
    """A direct fetch of an endpoint would miss the header and be refused."""
    app = (WEB / "app.js").read_text(encoding="utf-8")
    assert "fetch(`${BASE}/" not in app.replace("fetch(`${BASE}/i18n/", "")


# ── save rules ───────────────────────────────────────────────────────────
def _save(tmp_path: Path, fields: Mapping[str, str]) -> dict:
    out = _php(
        tmp_path,
        WEB / "config_set.php",
        {"REQUEST_METHOD": "POST", "CONTENT_TYPE": "application/x-www-form-urlencoded", **PAGE},
        fields,
        {"HSYNC_ENV": str(tmp_path / "hsync.env"), "HSYNC_CONFIG": str(tmp_path)},
    )
    return dict(json.loads(out))


@requires_php
@pytest.mark.parametrize(
    ("key", "value"),
    [
        ("HSYNC_MODE", "lan"),
        ("HSYNC_BUCKET", "bad bucket"),
        ("HSYNC_SYNC_DIRECTION", "sideways"),
        ("HSYNC_DELETION_POLICY", "maybe"),
        ("HSYNC_DEVICE_NAME", "é" * 65),
        ("HSYNC_DEVICE_NAME", "NAS\u202egnp"),
        ("HSYNC_FILTER_PATH", "../other"),
        ("HSYNC_P2P_PASSPHRASE", "abcdefghijk"),
        ("HSYNC_P2P_TRUST", "none"),
        ("HSYNC_SERVER_FINGERPRINTS", "sha256:1234"),
        ("HSYNC_RENDEZVOUS_SERVER_FINGERPRINTS", "zz"),
        ("HSYNC_RENDEZVOUS_SERVER_ENDPOINTS", "https://node.example"),
        ("HSYNC_SERVER_TRUST", "chain"),
        ("HSYNC_SERVER_URL", "http://server.example"),
        ("HSYNC_CA_CERT", "/nonexistent/ca.pem"),
        ("HSYNC_MIN_FREE_DISK", "500"),
        ("HSYNC_MAX_BW_UPLOAD", "fast"),
        ("HSYNC_PATH", "/etc"),
        ("HSYNC_PATH", "relative"),
        ("HSYNC_PATH", "/shares/Public/../../etc"),
        ("HSYNC_PATH", "/mnt/HD/HD_a2"),
        ("HSYNC_PATH", "/shares/Volume_1"),
        ("HSYNC_PATH", "/mnt/HD/HD_a2/hsync"),
        ("HSYNC_PATH", "/mnt/HD/HD_a2/hsync/config"),
        ("HSYNC_PATH", "/mnt/HD/HD_a2/Nas_Prog/hsync"),
        ("HSYNC_PATH", "/shares/Volume_1/Nas_Prog"),
        ("HSYNC_TRASH_DIR", "/etc/trash"),
        ("HSYNC_TRASH_DIR", "/mnt/HD/HD_a2/hsync/data/trash"),
        ("HSYNC_TRASH_DIR", "/mnt/HD/HD_a2/hsync/state"),
    ],
)
def test_an_invalid_value_refuses_the_whole_save(tmp_path: Path, key: str, value: str) -> None:
    env_file = tmp_path / "hsync.env"
    env_file.write_text("HSYNC_BUCKET='kept'\n")
    assert _save(tmp_path, {key: value}) == {
        "ok": False,
        "error": "invalid_fields",
        "fields": [key],
    }
    assert env_file.read_text() == "HSYNC_BUCKET='kept'\n"


@requires_php
def test_a_trash_folder_around_the_share_is_refused(tmp_path: Path) -> None:
    reply = _save(
        tmp_path, {"HSYNC_PATH": "/shares/Public/sync", "HSYNC_TRASH_DIR": "/shares/Public"}
    )
    assert reply["fields"] == ["HSYNC_TRASH_DIR"]


@requires_php
@pytest.mark.parametrize(
    "fields",
    [
        {"HSYNC_PATH": "/mnt/HD/HD_a2/hsync/data"},
        {"HSYNC_PATH": "/shares/Public/sync"},
        {"HSYNC_PATH": "/shares/Volume_1/Documents"},
        {"HSYNC_PATH": "/mnt/HD/HD_b2/Backup"},
        {"HSYNC_PATH": "/mnt/USB/USB1_c1/Backup"},
        {"HSYNC_TRASH_DIR": "/mnt/HD/HD_a2/hsync/state/trash"},
        {"HSYNC_TRASH_DIR": "/mnt/HD/HD_a2/hsync/trash"},
    ],
)
def test_data_volume_folders_are_saved(tmp_path: Path, fields: dict[str, str]) -> None:
    assert _save(tmp_path, fields)["ok"] is True
    (key, value) = next(iter(fields.items()))
    assert f"{key}='{value}'\n" in (tmp_path / "hsync.env").read_text()


# ── log view and binary runner ───────────────────────────────────────────
@requires_php
def test_the_log_view_survives_a_cut_character(tmp_path: Path) -> None:
    """The tail window can start in the middle of a UTF-8 sequence."""
    log = tmp_path / "hsync.log"
    log.write_bytes("é".encode() * 40000 + b"x")
    out = _php(
        tmp_path,
        WEB / "log_get.php",
        {"REQUEST_METHOD": "GET", **PAGE},
        defines={"HSYNC_LOG": str(log)},
    )
    reply = json.loads(out)
    assert reply["ok"] is True
    assert reply["offset"] == log.stat().st_size


@requires_php
def test_the_binary_runs_without_a_shell(tmp_path: Path) -> None:
    script = tmp_path / "run.php"
    script.write_text(
        f"<?php require '{WEB}/env_lib.php';"
        "echo json_encode(hsync_run(['-c', 'import json, os, sys;"
        'print(json.dumps([sys.argv[1:], os.environ["HSYNC_STATE_DIR"], os.getppid()]))\','
        " 'a b', '$(id)']) + [3 => getmypid()]);"
    )
    ok, out, _err, php_pid = json.loads(
        _php(tmp_path, script, {}, defines={"HSYNC_EXE": sys.executable})
    )
    assert ok is True
    argv, state, parent = json.loads(out)
    assert argv == ["a b", "$(id)"]
    assert state == "/mnt/HD/HD_a2/hsync/state"
    assert parent == php_pid, "a shell between PHP and the binary would show its command line"


@requires_php
def test_a_recycled_pid_is_not_the_daemon(tmp_path: Path) -> None:
    pid_file = tmp_path / "hsync.pid"
    pid_file.write_text(str(os.getpid()))
    script = tmp_path / "pid.php"
    script.write_text(f"<?php require '{WEB}/env_lib.php'; var_export(hsync_service_running());")
    defines = {"HSYNC_PID": str(pid_file)}
    assert _php(tmp_path, script, {}, defines={**defines, "HSYNC_EXE": "/bin/sh"}) == "false"
    assert _php(tmp_path, script, {}, defines={**defines, "HSYNC_EXE": sys.executable}) == "true"


# ── lifecycle scripts ────────────────────────────────────────────────────
@pytest.fixture
def package(tmp_path: Path) -> Path:
    """An installed package whose data root is inside tmp_path."""
    pkg = tmp_path / "pkg"
    (pkg / "bin" / "hsync").mkdir(parents=True)
    for name in ("env", "start.sh", "stop.sh"):
        shutil.copy(PKG / name, pkg / name)
        text = (pkg / name).read_text().replace("/mnt/HD/HD_a2/hsync", str(tmp_path / "root"))
        (pkg / name).write_text(text)
    (tmp_path / "root" / "run").mkdir(parents=True)
    return pkg


@pytest.fixture
def foreign() -> Iterator[subprocess.Popen[bytes]]:
    proc = subprocess.Popen(["sleep", "60"])
    yield proc
    proc.kill()
    proc.wait()


def _daemon(binary: Path) -> subprocess.Popen[bytes]:
    """A copy of the shell that waits on its input until a signal ends it."""
    return subprocess.Popen([str(binary), "-c", "read line"], stdin=subprocess.PIPE)


def _script(package: Path, name: str) -> None:
    subprocess.run(["sh", str(package / name), str(package)], check=True, timeout=30)


def test_stop_ends_the_daemon_and_spares_a_recycled_pid(
    package: Path, tmp_path: Path, foreign: subprocess.Popen[bytes]
) -> None:
    binary = package / "bin" / "hsync" / "hsync"
    shutil.copy(os.path.realpath("/bin/sh"), binary)
    pid_file = tmp_path / "root" / "run" / "hsync.pid"

    pid_file.write_text(str(foreign.pid))
    _script(package, "stop.sh")
    assert foreign.poll() is None
    assert not pid_file.exists()

    daemon = _daemon(binary)
    try:
        pid_file.write_text(str(daemon.pid))
        reaper = subprocess.Popen(["sh", str(package / "stop.sh"), str(package)])
        assert daemon.wait(timeout=10) == -signal.SIGTERM
        assert reaper.wait(timeout=30) == 0
    finally:
        daemon.kill()
        daemon.wait()


def test_start_gives_the_log_to_the_client_and_keeps_startup_errors(
    package: Path, tmp_path: Path
) -> None:
    binary = package / "bin" / "hsync" / "hsync"
    binary.write_text('#!/bin/sh\necho "console copy"\necho "refused: $*" >&2\n')
    binary.chmod(0o755)
    _script(package, "start.sh")
    log = tmp_path / "root" / "log" / "hsync.log"
    deadline = time.monotonic() + 10
    while "refused:" not in log.read_text() and time.monotonic() < deadline:
        time.sleep(0.02)
    text = log.read_text()
    assert f"--log-file {log}" in text
    assert "console copy" not in text


def test_start_does_nothing_while_the_daemon_runs(package: Path, tmp_path: Path) -> None:
    binary = package / "bin" / "hsync" / "hsync"
    shutil.copy(os.path.realpath("/bin/sh"), binary)
    pid_file = tmp_path / "root" / "run" / "hsync.pid"
    daemon = _daemon(binary)
    try:
        pid_file.write_text(str(daemon.pid))
        _script(package, "start.sh")
        assert pid_file.read_text() == str(daemon.pid)
        assert daemon.poll() is None
    finally:
        daemon.kill()
        daemon.wait()


def test_no_script_writes_to_a_shared_temporary_directory() -> None:
    """A predictable name in /tmp lets a local user plant a link for root."""
    for script in PKG.glob("*.sh"):
        assert "/tmp/" not in script.read_text(encoding="utf-8"), script.name
