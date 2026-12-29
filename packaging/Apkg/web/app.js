/*
 * HSYNC web UI controller.
 *
 * - Loads / persists configuration through config_get.php and config_set.php.
 * - Drives the daemon (start/stop/restart/status) through service.php.
 * - Lightweight i18n: JSON dictionaries under i18n/, language selectable
 *   from the header and remembered in localStorage.
 *
 * No external dependencies; runs on any modern browser.
 */
(function () {
    'use strict';

    // Absolute base path: the dashboard injects this HTML via jQuery .load()
    // into a page served from a different URL, so relative fetch() calls
    // would resolve against the dashboard origin instead of /apps/hsync/.
    const BASE = '/apps/hsync';

    const SUPPORTED = ['en', 'it', 'de', 'fr', 'es', 'pt', 'zh', 'ru', 'nl', 'pl', 'ja'];
    // Native language names for the selector, mirroring the desktop client's
    // SUPPORTED_LANGUAGES so the two front-ends present the same list.
    const LANGUAGE_NAMES = {
        en: 'English',
        it: 'Italiano',
        de: 'Deutsch',
        fr: 'Français',
        es: 'Español',
        pt: 'Português (Brasil)',
        zh: '中文（简体）',
        ru: 'Русский',
        nl: 'Nederlands',
        pl: 'Polski',
        ja: '日本語',
    };
    // Fields whose stored unit differs from the unit the form shows: the client
    // reads HSYNC_TRASH_MAX_SIZE in bytes, while the form edits whole GB.
    const BYTES_PER_GB = 1073741824;
    const BYTES_PER_GB_FIELDS = ['HSYNC_TRASH_MAX_SIZE'];
    const CHECKBOX_KEYS = [
        'HSYNC_PREFER_MASTER',
        'HSYNC_NEVER_MASTER',
        'HSYNC_MAP_DATA_PORT',
        'HSYNC_P2P_QUIC',
        'HSYNC_MDNS',
        'HSYNC_RENDEZVOUS_SERVER_TOFU',
        'HSYNC_SERVER_TOFU',
        'HSYNC_INSECURE',
        'HSYNC_P2P_SERVE_BLOCKS', 'HSYNC_P2P_FETCH_FROM_PEERS', 'HSYNC_P2P_PUBLISH_INVENTORY',
        'HSYNC_P2P_ALLOW_UNAUTHENTICATED_WRITES',
        'HSYNC_P2P_ALLOW_UNAUTHENTICATED',
        'HSYNC_COMPRESSION_ENABLED', 'HSYNC_DELTA_ENABLED', 'HSYNC_EARLY_TRANSFER', 'HSYNC_VERBOSE',
        'HSYNC_QUIET', 'HSYNC_DRY_RUN',
        'HSYNC_AUTOTUNE',
        'HSYNC_MASS_DELETE_GUARD',
        'HSYNC_ALLOW_DELETIONS',
    ];

    // Fields whose values are interpolated into the generated connect command;
    // editing any of them must re-render the section.
    const CONNECT_FIELDS = ['HSYNC_BUCKET', 'HSYNC_P2P_GROUP', 'HSYNC_P2P_PASSPHRASE', 'HSYNC_RENDEZVOUS_SERVER_ENDPOINTS', 'HSYNC_RENDEZVOUS_SERVER_FINGERPRINTS', 'HSYNC_RENDEZVOUS_SERVER_TOFU', 'HSYNC_RENDEZVOUS_SERVER_TRUST', 'HSYNC_RENDEZVOUS_SERVER_EXTRA_PORTS', 'HSYNC_RENDEZVOUS_TRANSPORT'];

    function isConnectField(id) {
        return CONNECT_FIELDS.includes(id);
    }

    // Placeholder shown for the local folder on the *other* device (unknowable
    // from the NAS) and the fixed mask used for the shared password in the
    // generated connect command (fixed length so it does not leak the key length).
    const PATH_PLACEHOLDER = '<local-folder>';
    const KEY_MASK = '••••••••';

    // Reveal state + last computed unmasked command, preserved across re-renders
    // so typing in another field does not re-mask an already-revealed key.
    let keyRevealed = false;
    let connectUnmasked = '';
    // Persisted deletion-policy state, used to ask for confirmation before a save
    // that would start propagating deletions.
    let persistedDeletionPolicy = 'keep';

    // ID lookups use getElementById: querySelector can miss nodes while the
    // WD dashboard is still injecting the fragment (jQuery .load / remotewd).
    function $(sel) {
        if (sel.charAt(0) === '#' && /^#[A-Za-z][\w-]*$/.test(sel)) {
            return document.getElementById(sel.slice(1));
        }
        const root = document.getElementById('hsync-app');
        try {
            return (root || document).querySelector(sel);
        } catch (_) {
            return null;
        }
    }
    function $$ (sel) {
        const root = document.getElementById('hsync-app');
        try {
            return Array.from((root || document).querySelectorAll(sel));
        } catch (_) {
            return [];
        }
    }

    let dict = {};

    // -----------------------------------------------------------------
    // i18n
    // -----------------------------------------------------------------
    function pickLang() {
        const stored = localStorage.getItem('hsync.lang');
        if (stored && SUPPORTED.includes(stored)) return stored;
        const nav = (navigator.language || 'en').slice(0, 2).toLowerCase();
        return SUPPORTED.includes(nav) ? nav : 'en';
    }

    async function loadLang(lang) {
        try {
            const r = await fetch(`${BASE}/i18n/${lang}.json`, { cache: 'no-store' });
            dict = await r.json();
        } catch (_) {
            dict = {};
        }
        document.documentElement.lang = lang;
        applyDict();
        // Re-render the connect command so the reveal-toggle label tracks the
        // new language (applyDict resets it to the data-i18n default).
        renderConnectCommand();
    }

    function t(key, fallback) {
        return dict[key] || fallback || key;
    }

    // {braced} tokens, so a translated string owns the word order.
    function fill(text, values) {
        return text.replace(/\{(\w+)\}/g, (match, name) => (
            Object.prototype.hasOwnProperty.call(values, name) ? String(values[name]) : match
        ));
    }

    function applyDict() {
        $$('[data-i18n]').forEach((el) => {
            const key = el.getAttribute('data-i18n');
            if (dict[key]) el.textContent = dict[key];
        });
    }

    function buildLangSelect() {
        const sel = $('#hsync-lang-select');
        if (!sel) return;
        SUPPORTED.forEach((code) => {
            const opt = document.createElement('option');
            opt.value = code;
            opt.textContent = LANGUAGE_NAMES[code] || code.toUpperCase();
            sel.appendChild(opt);
        });
        sel.value = pickLang();
        sel.addEventListener('change', () => {
            localStorage.setItem('hsync.lang', sel.value);
            loadLang(sel.value);
        });
    }

    // -----------------------------------------------------------------
    // Form ⇄ config
    // -----------------------------------------------------------------
    function applyConfig(cfg) {
        Object.keys(cfg).forEach((key) => {
            const el = document.getElementById(key);
            if (!el) return;
            if (el.type === 'checkbox') {
                el.checked = (cfg[key] === 'true' || cfg[key] === '1');
            } else {
                // Firefox throws / logs if <input pattern> is not valid under
                // the unicodeSets (`v`) flag; never let that abort applyConfig.
                try { el.value = cfg[key] || ''; } catch (_) { /* ignore */ }
            }
        });
        // Stored units that differ from the unit the form shows.
        BYTES_PER_GB_FIELDS.forEach((key) => {
            const el = document.getElementById(key);
            if (el) el.value = String(Math.floor((Number(cfg[key]) || 0) / BYTES_PER_GB));
        });
        if (cfg.__VERSION__) $('#hsync-app-version').textContent = cfg.__VERSION__;
        persistedDeletionPolicy = (cfg.HSYNC_DELETION_POLICY || 'keep');
        syncModeVisibility();
    }

    function collectConfig() {
        const out = {};
        $$('#hsync-config-form [name]').forEach((el) => {
            if (el.type === 'checkbox') {
                out[el.name] = el.checked ? 'true' : 'false';
            } else {
                out[el.name] = el.value;
            }
        });
        // Normalize booleans we know about (defensive).
        CHECKBOX_KEYS.forEach((k) => { if (!(k in out)) out[k] = 'false'; });
        // The client reads these in bytes; the form edits whole GB.
        BYTES_PER_GB_FIELDS.forEach((k) => {
            if (k in out) out[k] = String((Number(out[k]) || 0) * BYTES_PER_GB);
        });
        return out;
    }

    function syncModeVisibility() {
        const modeEl = $('#HSYNC_MODE');
        const mode = modeEl ? modeEl.value : 'p2p';
        const p2p_section = $('#hsync-p2p-options');
        const srv = $('#hsync-server-options');
        if (p2p_section) p2p_section.hidden = (mode !== 'p2p');
        if (srv) srv.hidden = (mode !== 'server');
        renderConnectCommand();
    }

    // -----------------------------------------------------------------
    // "Connect another device" command
    // -----------------------------------------------------------------
    // Builds the hsync command to run on a second device to join the sync
    // group coordinated by this NAS. Only the connection-matching fields are
    // emitted (share, mode, group, shared password); per-device
    // sync-behaviour flags (keep deleted files, compression, ...) are
    // intentionally omitted — they do not need to match between peers. The
    // role is also omitted: p2p primary election resolves the remote device's
    // role automatically.
    function buildConnectCommand() {
        const bucketEl = $('#HSYNC_BUCKET');
        const bucket = (bucketEl && bucketEl.value.trim())
            || (bucketEl && bucketEl.placeholder)
            || '<bucket>';
        const groupEl = $('#HSYNC_P2P_GROUP');
        const passEl = $('#HSYNC_P2P_PASSPHRASE');
        const group = groupEl ? groupEl.value.trim() : '';
        // The user-typed shared password; the client derives the group key.
        const passphrase = passEl ? passEl.value.trim() : '';

        // POSIX single-quote every interpolated value so the generated command
        // is safe to paste into a shell regardless of its contents (no $ /
        // backtick / " expansion, no < > redirection from the placeholder).
        let cmd = 'hsync p2p -b ' + shellQuote(bucket)
            + ' -p ' + shellQuote(PATH_PLACEHOLDER);
        if (group) cmd += ' --group ' + shellQuote(group);

        // Cross-network rendezvous: the other device must use the same rendezvous,
        // so it travels as an env prefix (HOST[:PORT], no scheme), together
        // with the optional fingerprint pin / trust-on-first-use.
        const rendezvousEl = $('#HSYNC_RENDEZVOUS_SERVER_ENDPOINTS');
        const rendezvous = rendezvousEl ? rendezvousEl.value.trim() : '';
        const fpEl = $('#HSYNC_RENDEZVOUS_SERVER_FINGERPRINTS');
        const fp = fpEl ? fpEl.value.trim() : '';
        const tofuEl = $('#HSYNC_RENDEZVOUS_SERVER_TOFU');
        const tofu = !!tofuEl && tofuEl.checked;
        const trustEl = $('#HSYNC_RENDEZVOUS_SERVER_TRUST');
        const trust = trustEl ? trustEl.value : '';
        const portsEl = $('#HSYNC_RENDEZVOUS_SERVER_EXTRA_PORTS');
        const ports = portsEl ? portsEl.value.trim() : '';
        const transportEl = $('#HSYNC_RENDEZVOUS_TRANSPORT');
        const transport = transportEl ? transportEl.value : '';
        let envPrefix = '';
        if (rendezvous) envPrefix += 'HSYNC_RENDEZVOUS_SERVER_ENDPOINTS=' + shellQuote(rendezvous) + ' ';
        if (fp) envPrefix += 'HSYNC_RENDEZVOUS_SERVER_FINGERPRINTS=' + shellQuote(fp) + ' ';
        if (tofu) envPrefix += 'HSYNC_RENDEZVOUS_SERVER_TOFU=true ';
        if (trust) envPrefix += 'HSYNC_RENDEZVOUS_SERVER_TRUST=' + shellQuote(trust) + ' ';
        if (ports) envPrefix += 'HSYNC_RENDEZVOUS_SERVER_EXTRA_PORTS=' + shellQuote(ports) + ' ';
        if (transport) envPrefix += 'HSYNC_RENDEZVOUS_TRANSPORT=' + shellQuote(transport) + ' ';
        if (envPrefix) cmd = envPrefix + cmd;

        const showKey = passphrase.length > 0;
        const masked = showKey ? ('HSYNC_P2P_PASSPHRASE=' + shellQuote(KEY_MASK) + ' ' + cmd) : cmd;
        const unmasked = showKey ? ('HSYNC_P2P_PASSPHRASE=' + shellQuote(passphrase) + ' ' + cmd) : cmd;
        return { masked, unmasked, showKey };
    }

    // POSIX shell single-quoting: wrap in '...' and escape embedded ' as '\''.
    function shellQuote(v) {
        return "'" + String(v).replace(/'/g, "'\\''") + "'";
    }

    function renderConnectCommand() {
        const cmdEl = $('#hsync-connect-command');
        if (!cmdEl) return;

        const modeEl = $('#HSYNC_MODE');
        const isP2p = !!modeEl && modeEl.value === 'p2p';

        // Resolve the command text first: it is the core of this section, so
        // a missing optional element (note/button) can never leave it empty.
        let showKey = false;
        if (isP2p) {
            const built = buildConnectCommand();
            connectUnmasked = built.unmasked;
            showKey = built.showKey;
            cmdEl.hidden = false;
            // textarea uses .value; a <div>/<code> uses textContent. Set both
            // so the command is visible regardless of which tag the markup uses.
            const text = keyRevealed ? built.unmasked : built.masked;
            cmdEl.value = text;
            cmdEl.textContent = text;
        } else {
            connectUnmasked = '';
            cmdEl.hidden = true;
            cmdEl.value = '';
            cmdEl.textContent = '';
        }

        const noteP2p = $('#hsync-connect-note-p2p');
        const noteServer = $('#hsync-connect-note-server');
        if (noteP2p) noteP2p.hidden = !isP2p;
        if (noteServer) noteServer.hidden = isP2p;

        const copyBtn = $('#hsync-btn-copy');
        const revealBtn = $('#hsync-btn-reveal-key');
        if (copyBtn) copyBtn.hidden = !isP2p;
        if (revealBtn) {
            revealBtn.hidden = !isP2p || !showKey;
            revealBtn.textContent = keyRevealed
                ? t('action.hide_key', 'Hide password')
                : t('action.reveal_key', 'Show password');
        }
    }

    async function copyConnectCommand() {
        if (!connectUnmasked) return;
        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(connectUnmasked);
            } else {
                const ta = document.createElement('textarea');
                ta.value = connectUnmasked;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
            }
            toast(t('action.copy_done', 'Copied'), 'ok');
        } catch (e) {
            toast(t('toast.save_error', 'Failed') + ': ' + e.message, 'error');
        }
    }

    // -----------------------------------------------------------------
    // Backend calls
    // -----------------------------------------------------------------
    // The endpoints answer only requests that carry this header: a page of
    // another origin cannot add it (env_lib.php::hsync_require_request).
    function request(url, options) {
        const opts = options || {};
        const headers = Object.assign({}, opts.headers, { 'X-Requested-With': 'XMLHttpRequest' });
        return fetch(url, Object.assign({}, opts, { headers: headers }));
    }

    async function loadConfig() {
        const r = await request(`${BASE}/config_get.php`, { cache: 'no-store' });
        if (!r.ok) throw new Error(`HTTP ${r.status}`);
        return r.json();
    }

    // The text of the form label, so a refused field is named as the user sees it.
    function fieldLabel(key) {
        const el = $('#' + key);
        const label = (el && el.labels && el.labels[0]) || $(`label[for="${key}"]`);
        const text = label && label.querySelector('[data-i18n]') ? label.querySelector('[data-i18n]') : label;
        return text && text.textContent.trim() ? text.textContent.trim() : key;
    }

    async function saveConfig(cfg) {
        const body = new URLSearchParams();
        Object.keys(cfg).forEach((k) => body.append(k, cfg[k] == null ? '' : cfg[k]));
        const r = await request(`${BASE}/config_set.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString(),
        });
        const j = await r.json().catch(() => ({}));
        if (r.status === 400 && Array.isArray(j.fields)) {
            throw new Error(fill(t('toast.invalid_fields', 'Nothing was saved. Check: {fields}'), {
                fields: j.fields.map(fieldLabel).join(', '),
            }));
        }
        if (!r.ok) throw new Error(j.error || `HTTP ${r.status}`);
        return j;
    }

    async function service(action) {
        const r = action === 'status'
            ? await request(`${BASE}/service.php?action=status`, { cache: 'no-store' })
            : await request(`${BASE}/service.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: action }).toString(),
            });
        if (!r.ok) throw new Error(`HTTP ${r.status}`);
        return r.json();
    }

    function setStatus(running) {
        const b = $('#hsync-status-badge');
        if (!b) return;
        b.classList.remove('hsync-badge-running', 'hsync-badge-stopped', 'hsync-badge-unknown');
        if (running === true)       { b.classList.add('hsync-badge-running'); b.textContent = t('status.running', 'running'); }
        else if (running === false) { b.classList.add('hsync-badge-stopped'); b.textContent = t('status.stopped', 'stopped'); }
        else                        { b.classList.add('hsync-badge-unknown'); b.textContent = t('status.unknown', 'unknown'); }
    }

    function toast(msg, kind) {
        const el = $('#hsync-toast');
        if (!el) return;
        el.textContent = msg;
        el.className = kind ? ('hsync-toast-' + kind) : '';
        el.hidden = false;
        setTimeout(() => { el.hidden = true; }, 4000);
    }

    async function refreshStatus() {
        try { setStatus((await service('status')).running); }
        catch (_) { setStatus(null); }
    }

    // -----------------------------------------------------------------
    // Live log viewer (incremental polling)
    // -----------------------------------------------------------------
    // The backend returns only the bytes appended since the byte offset we
    // last received, so a short poll feels real-time without re-transferring
    // the whole file. A negative offset asks the server for the tail window.
    const LOG_POLL_MS = 2000;
    let logOffset = -1;
    let logTimer  = null;

    async function pollLog() {
        const q = logOffset >= 0 ? `?offset=${logOffset}` : '';
        let j;
        try {
            const r = await request(`${BASE}/log_get.php${q}`, { cache: 'no-store' });
            if (!r.ok) throw new Error(`HTTP ${r.status}`);
            j = await r.json();
        } catch (e) {
            stopLog();
            toast(t('toast.log_error', 'Failed to load log') + ': ' + e.message, 'error');
            return;
        }
        logOffset = j.offset;
        if (j.data) {
            const v = $('#hsync-log-view');
            v.textContent += j.data;
            if ($('#hsync-log-follow').checked) v.scrollTop = v.scrollHeight;
        }
    }

    function startLog() {
        if (logTimer === null) logTimer = setInterval(pollLog, LOG_POLL_MS);
    }

    function stopLog() {
        if (logTimer !== null) { clearInterval(logTimer); logTimer = null; }
    }

    function openLog() {
        const view = $('#hsync-log-view');
        const modal = $('#hsync-log-modal');
        if (view) view.textContent = '';
        logOffset = -1;                 // first poll requests the tail window
        if (modal) modal.hidden = false;
        pollLog();                      // immediate first paint
        startLog();
    }

    function closeLog() {
        stopLog();
        const modal = $('#hsync-log-modal');
        if (modal) modal.hidden = true;
    }

    // -----------------------------------------------------------------
    // Ignore rules (.hsyncignore at the shared folder root)
    // -----------------------------------------------------------------
    async function openIgnoreEditor() {
        const modal = $('#hsync-ignore-modal');
        const text = $('#hsync-ignore-text');
        try {
            const r = await request(`${BASE}/hsyncignore_get.php`, { cache: 'no-store' });
            if (!r.ok) throw new Error(`HTTP ${r.status}`);
            const j = await r.json();
            if (text) text.value = j.content || '';
            if (modal) modal.hidden = false;
        } catch (e) {
            toast(t('toast.ignore_error', 'Failed to load the ignore rules') + ': ' + e.message, 'error');
        }
    }

    function closeIgnoreEditor() {
        const modal = $('#hsync-ignore-modal');
        if (modal) modal.hidden = true;
    }

    async function saveIgnoreRules() {
        const text = $('#hsync-ignore-text');
        try {
            const r = await request(`${BASE}/hsyncignore_set.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ content: text ? text.value : '' }).toString(),
            });
            const j = await r.json();
            if (!r.ok || !j.ok) throw new Error(j.error || `HTTP ${r.status}`);
            toast(t('toast.ignore_saved', 'Ignore rules saved'), 'ok');
            closeIgnoreEditor();
        } catch (e) {
            toast(t('toast.ignore_error', 'Failed to save the ignore rules') + ': ' + e.message, 'error');
        }
    }

    // -----------------------------------------------------------------
    // Trusted servers & devices
    // -----------------------------------------------------------------
    function trustKind() {
        const sel = $('#hsync-trust-kind');
        return sel ? sel.value : 'rendezvous';
    }

    async function trustRequest(payload) {
        const r = await request(`${BASE}/trust.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams(payload).toString(),
        });
        const j = await r.json();
        if (!r.ok || !j.ok) throw new Error(j.error || `HTTP ${r.status}`);
        return j;
    }

    async function renderTrustList() {
        const list = $('#hsync-trust-list');
        if (!list) return;
        list.textContent = '';
        try {
            const j = await trustRequest({ action: 'list', kind: trustKind() });
            const entries = j.entries || [];
            if (!entries.length) {
                const empty = document.createElement('div');
                empty.textContent = t('trust.empty', 'No entries.');
                list.appendChild(empty);
                return;
            }
            entries.forEach((entry) => {
                const row = document.createElement('div');
                const host = entry.host || entry.cid || '';
                const port = entry.port ? ':' + entry.port : '';
                const extra = entry.peer || entry.bucket || '';
                const name = entry.name ? entry.name + ' · ' : '';
                row.textContent = name + (host + port + ' ' + extra).trim() + '  ' + (entry.fingerprint || '');
                list.appendChild(row);
            });
        } catch (e) {
            const err = document.createElement('div');
            err.textContent = t('toast.trust_error', 'Failed to read the trusted keys') + ': ' + e.message;
            list.appendChild(err);
        }
    }

    async function trustAction(action) {
        const hostEl = $('#hsync-trust-host');
        const fpEl = $('#hsync-trust-fingerprint');
        const host = hostEl ? hostEl.value.trim() : '';
        if (!host) {
            toast(t('toast.trust_host_missing', 'Enter the host first'), 'error');
            return;
        }
        try {
            await trustRequest({
                action: action,
                kind: trustKind(),
                host: host,
                fingerprint: fpEl ? fpEl.value.trim() : '',
            });
            await renderTrustList();
        } catch (e) {
            toast(t('toast.trust_error', 'The operation failed') + ': ' + e.message, 'error');
        }
    }

    // -----------------------------------------------------------------
    // Probes, maintenance and certificate upload
    // -----------------------------------------------------------------
    async function testEndpoint(target) {
        const hostEl = $(target === 'server' ? '#HSYNC_SERVER_URL' : '#HSYNC_RENDEZVOUS_SERVER_ENDPOINTS');
        // The rendezvous-server field accepts a comma-separated list; probe the
        // first entry so the button always tests one concrete node.
        const raw = hostEl ? hostEl.value.trim() : '';
        const host = target === 'server' ? raw : raw.split(',')[0].trim();
        if (!host) {
            toast(t('toast.test_missing', 'Set the address first'), 'error');
            return;
        }
        try {
            const r = await request(`${BASE}/test.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ target: target, host: host }).toString(),
            });
            const j = await r.json();
            if (!r.ok || !j.ok) throw new Error(j.error || `HTTP ${r.status}`);
            toast(t('toast.test_ok', 'Reachable') + ' — ' + (j.fingerprint || ''), 'ok');
        } catch (e) {
            toast(t('toast.test_fail', 'Not reachable') + ': ' + e.message, 'error');
        }
    }

    async function resetSyncState() {
        if (!window.confirm(t('confirm.reset_state', 'Forget the sync history of this folder? The next sync re-scans every file.'))) return;
        try {
            const r = await request(`${BASE}/state_reset.php`, { method: 'POST' });
            const j = await r.json();
            if (!r.ok || !j.ok) throw new Error(j.error || `HTTP ${r.status}`);
            toast(t('toast.reset_ok', 'Sync state reset'), 'ok');
        } catch (e) {
            toast(t('toast.reset_fail', 'The sync state could not be reset') + ': ' + e.message, 'error');
        }
    }

    // -----------------------------------------------------------------
    // Trash: list, restore and empty the local store (trash.php)
    // -----------------------------------------------------------------
    // The store lives outside the share (ADR-0056), so the endpoint runs
    // `hsync trash` on this device. A restore is a plain local write: the
    // running sync propagates it, which is why neither action stops the service.
    async function trashRequest(payload) {
        const r = await request(`${BASE}/trash.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams(payload).toString(),
        });
        const j = await r.json();
        if (!r.ok || !j.ok) throw new Error(j.detail || j.error || `HTTP ${r.status}`);
        return j;
    }

    function formatBytes(bytes) {
        const n = Number(bytes) || 0;
        if (n >= 1073741824) return (n / 1073741824).toFixed(1) + ' GB';
        if (n >= 1048576) return (n / 1048576).toFixed(1) + ' MB';
        if (n >= 1024) return (n / 1024).toFixed(1) + ' KB';
        return n + ' B';
    }

    function trashRow(text) {
        const row = document.createElement('div');
        row.textContent = text;
        return row;
    }

    async function renderTrashList() {
        const list = $('#hsync-trash-list');
        if (!list) return;
        list.textContent = '';
        let j;
        try {
            j = await trashRequest({ action: 'list' });
        } catch (e) {
            list.appendChild(trashRow(t('toast.trash_error', 'The trash operation failed') + ': ' + e.message));
            return;
        }
        // The store's usage: the budget is shared by every share, so this line
        // speaks for the whole store, not for the folder being listed.
        if (j.stats && Number(j.stats.budget) > 0) {
            list.appendChild(trashRow(fill(
                t('trash.usage', 'Store: {used} of {budget} ({count} files)'),
                {
                    used: formatBytes(j.stats.bytes),
                    budget: formatBytes(j.stats.budget),
                    count: Number(j.stats.entries) || 0,
                },
            )));
        }
        // The store may sit on another volume: a move then copies the bytes.
        if (j.same_volume === false) {
            list.appendChild(trashRow(t('trash.cross_volume',
                'The trash is on another volume than the share: moving a file into it or back copies the bytes.')));
        }
        const entries = j.entries || [];
        if (!entries.length) {
            list.appendChild(trashRow(t('trash.empty', 'No deleted files.')));
            return;
        }
        entries.forEach((entry) => {
            const row = document.createElement('div');
            const when = new Date((Number(entry.deleted_at) || 0) * 1000).toLocaleString();
            // A record whose bytes are gone cannot be restored: say so on the row
            // and offer no button that can only fail (ADR-0056).
            const restorable = entry.payload_present !== false;
            const note = restorable ? '' : '  (' + t('trash.not_restorable', 'no stored copy') + ')';
            const label = document.createElement('span');
            label.textContent = when + '  ' + formatBytes(entry.size) + '  ' + (entry.path || '') + note;
            row.appendChild(label);
            if (restorable) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'hsync-btn';
                btn.textContent = t('trash.restore', 'Restore');
                btn.addEventListener('click', () => restoreTrashEntry(entry.path));
                row.appendChild(btn);
            }
            list.appendChild(row);
        });
    }

    async function restoreTrashEntry(path) {
        try {
            await trashRequest({ action: 'restore', path: path });
            toast(t('toast.trash_ok', 'Done'), 'ok');
            await renderTrashList();
        } catch (e) {
            toast(t('toast.trash_error', 'The trash operation failed') + ': ' + e.message, 'error');
        }
    }

    async function restoreAllTrash() {
        // One client call for the whole list (`hsync trash restore --all`): a
        // bulk deletion can leave hundreds of entries in the store.
        let j;
        try {
            j = await trashRequest({ action: 'restore_all' });
        } catch (e) {
            toast(t('toast.trash_error', 'The trash operation failed') + ': ' + e.message, 'error');
            return;
        }
        // The entries that could not return are exactly the ones still listed
        // after the refresh, so the message only counts them.
        const restored = Number(j.restored) || 0;
        const left = (Number(j.skipped) || 0) + (Number(j.failed) || 0);
        if (left > 0) {
            toast(fill(t('toast.trash_restore_all_partial',
                'Restored {restored} files; {left} stay in the trash.'),
                { restored: restored, left: left }), 'error');
        } else if (restored > 0 || j.complete) {
            toast(fill(t('toast.trash_restore_all_done', 'Restored {restored} files.'),
                { restored: restored }), 'ok');
        } else {
            // Non-zero exit without a single accounted entry: the batch aborted
            // before touching the store, so "0 restored" would be a lie.
            toast(t('toast.trash_error', 'The trash operation failed'), 'error');
        }
        await renderTrashList();
    }

    async function emptyTrash() {
        if (!window.confirm(t('confirm.empty_trash',
            'Delete the trashed files for good? This cannot be undone.'))) return;
        try {
            await trashRequest({ action: 'empty' });
            toast(t('toast.trash_ok', 'Done'), 'ok');
            await renderTrashList();
        } catch (e) {
            toast(t('toast.trash_error', 'The trash operation failed') + ': ' + e.message, 'error');
        }
    }

    async function uploadCaCert(file) {
        const form = new FormData();
        form.append('file', file);
        try {
            const r = await request(`${BASE}/ca_cert_upload.php`, { method: 'POST', body: form });
            const j = await r.json();
            if (!r.ok || !j.ok) throw new Error(j.error || `HTTP ${r.status}`);
            const field = $('#HSYNC_CA_CERT');
            if (field && j.path) field.value = j.path;
            toast(t('toast.ca_uploaded', 'Certificate uploaded'), 'ok');
        } catch (e) {
            toast(t('toast.ca_error', 'Upload failed') + ': ' + e.message, 'error');
        }
    }

    // -----------------------------------------------------------------
    // Wiring
    // -----------------------------------------------------------------
    // The dashboard injects this HTML via jQuery .load() after its own
    // DOMContentLoaded has already fired, so listening for that event
    // would never run init(). The script is placed at the end of the
    // body, so all referenced elements already exist when it runs.
    async function init() {
        // The dashboard may insert the fragment without the #hsync-app wrapper
        // (jQuery .load('index.html #hsync-app') injects children only). Proceed
        // as long as the config form or the connect-command node is present.
        if (!$('#hsync-app') && !$('#hsync-config-form') && !$('#hsync-connect-command')) {
            return;
        }

        buildLangSelect();
        await loadLang(pickLang());

        try { applyConfig(await loadConfig()); }
        catch (e) { toast(t('toast.load_error', 'Failed to load configuration') + ': ' + e.message, 'error'); }
        renderConnectCommand();
        // The dashboard (and remotewd's injectedScript) can replace nodes after
        // first paint; re-apply so the command survives that pass.
        [50, 200, 1000].forEach((ms) => setTimeout(renderConnectCommand, ms));

        // Delegate on document: the WD dashboard / remotewd can re-inject input
        // nodes after init(), which would orphan per-element listeners. A
        // delegated listener survives node replacement. Listen to input,
        // change and keyup: old WebKit builds (OS5 dashboard) can miss `input`
        // events on some fields (autofill, password managers, select helpers).
        document.addEventListener('input', (e) => {
            if (isConnectField(e.target.id)) renderConnectCommand();
        });
        document.addEventListener('change', (e) => {
            if (e.target.id === 'HSYNC_MODE') { syncModeVisibility(); return; }
            if (isConnectField(e.target.id)) renderConnectCommand();
        });
        document.addEventListener('keyup', (e) => {
            if (isConnectField(e.target.id)) renderConnectCommand();
        });

        const copyBtn = $('#hsync-btn-copy');
        if (copyBtn) copyBtn.addEventListener('click', copyConnectCommand);
        const revealBtn = $('#hsync-btn-reveal-key');
        if (revealBtn) revealBtn.addEventListener('click', () => {
            keyRevealed = !keyRevealed;
            renderConnectCommand();
        });

        const saveBtn = $('#hsync-btn-save');
        if (saveBtn) saveBtn.addEventListener('click', async () => {
            // Switching from "keep" to "propagate" starts applying client
            // deletions on this NAS. Ask once, like the desktop dialog, and put
            // the previous policy back when the answer is no.
            const policyEl = $('#HSYNC_DELETION_POLICY');
            if (policyEl && persistedDeletionPolicy === 'keep' && policyEl.value === 'propagate'
                && !window.confirm(t('confirm.deletion_policy', 'Apply client deletions to this NAS? Files deleted on a client will be deleted here too. Continue?'))) {
                policyEl.value = 'keep';
                return;
            }
            try {
                const cfg = collectConfig();
                const passphrase = (cfg.HSYNC_P2P_PASSPHRASE || '').trim();
                if (passphrase && Array.from(passphrase).length < 12) {
                    toast(t('toast.password_too_short',
                        'The shared password must be at least 12 characters.'), 'error');
                    return;
                }
                const saved = await saveConfig(cfg);
                toast(t('toast.saved', 'Configuration saved'), 'ok');
                // The daemon reads the trash settings once at start, while the
                // maintenance verbs re-read hsync.env: without a restart the UI
                // and the running service would address different stores.
                if (saved && saved.restart_required) {
                    toast(t('toast.restart_required',
                        'Saved. Restart the sync service so the trash changes take effect.'), 'error');
                }
                // Re-sync the connect command with what config_set.php actually
                // persisted: the backend normalizes values (clamped numbers,
                // booleans, defaults for empty fields), so rebuild the
                // command from the reloaded config after every successful save.
                try { applyConfig(await loadConfig()); }
                catch (_) { /* keep the current form values */ }
                renderConnectCommand();
            } catch (e) {
                toast(t('toast.save_error', 'Failed to save') + ': ' + e.message, 'error');
            }
        });

        function bind(id, handler) {
            const el = $('#' + id);
            if (el) el.addEventListener('click', handler);
        }
        bind('hsync-btn-start',   async () => { try { await service('start');   toast(t('toast.started', 'Service started'), 'ok'); } catch (e) { toast(e.message, 'error'); } refreshStatus(); });
        bind('hsync-btn-stop',    async () => { try { await service('stop');    toast(t('toast.stopped', 'Service stopped'), 'ok'); } catch (e) { toast(e.message, 'error'); } refreshStatus(); });
        bind('hsync-btn-restart', async () => { try { await service('restart'); toast(t('toast.restarted', 'Service restarted'), 'ok'); } catch (e) { toast(e.message, 'error'); } refreshStatus(); });
        bind('hsync-btn-log', openLog);
        bind('hsync-log-close', closeLog);
        bind('hsync-log-clear', () => { const v = $('#hsync-log-view'); if (v) v.textContent = ''; });
        bind('hsync-btn-ignore', openIgnoreEditor);
        bind('hsync-ignore-close', closeIgnoreEditor);
        bind('hsync-ignore-save', saveIgnoreRules);
        bind('hsync-btn-test-server', () => testEndpoint('server'));
        bind('hsync-btn-test-rendezvous', () => testEndpoint('rendezvous-server'));
        bind('hsync-btn-reset-state', resetSyncState);
        bind('hsync-btn-trash', async () => {
            const modal = $('#hsync-trash-modal');
            if (modal) modal.hidden = false;
            await renderTrashList();
        });
        bind('hsync-trash-close', () => {
            const modal = $('#hsync-trash-modal');
            if (modal) modal.hidden = true;
        });
        bind('hsync-trash-empty', emptyTrash);
        bind('hsync-trash-restore-all', restoreAllTrash);
        bind('hsync-btn-trust', async () => {
            const modal = $('#hsync-trust-modal');
            if (modal) modal.hidden = false;
            await renderTrustList();
        });
        bind('hsync-trust-close', () => {
            const modal = $('#hsync-trust-modal');
            if (modal) modal.hidden = true;
        });
        bind('hsync-trust-add', () => trustAction('add'));
        bind('hsync-trust-remove', () => trustAction('remove'));
        const trustKindEl = $('#hsync-trust-kind');
        if (trustKindEl) trustKindEl.addEventListener('change', renderTrustList);
        const caBtn = $('#hsync-btn-upload-ca');
        const caInput = $('#hsync-ca-file');
        if (caBtn && caInput) {
            caBtn.addEventListener('click', () => caInput.click());
            caInput.addEventListener('change', () => {
                if (caInput.files && caInput.files[0]) uploadCaCert(caInput.files[0]);
            });
        }

        refreshStatus();
        setInterval(refreshStatus, 10000);
    }

    let boots = 0;
    function boot() {
        if (!$('#hsync-app') && !$('#hsync-config-form') && !$('#hsync-connect-command')) {
            if (boots++ < 20) setTimeout(boot, 50);
            return;
        }
        init();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
