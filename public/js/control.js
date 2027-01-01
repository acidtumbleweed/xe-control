// xe-control's page: Overview (phpxe-desktop and its updates), Apps (installed apps: room they take, uninstall, what they need),
// App windows (settings.json), PHP (runtimes, php -i, downloads), Check-up (doctor). Everything shown is built with textContent; release notes are GitHub's text.

const SORT_KEYS = ['needs', 'name', 'size'];
const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];

function h(tag, attrs = {}, ...children) {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs)) {
    if (v === false || v == null) continue;
    if (k === 'class') el.className = v;
    else if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
    else el.setAttribute(k, v === true ? '' : v);
  }
  for (const c of children.flat()) if (c != null && c !== false) el.append(c instanceof Node ? c : String(c));
  return el;
}

async function api(path, body) {
  const opts = body === undefined ? {} : { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Xe-Control': '1' }, body: JSON.stringify(body) };
  const res = await fetch(path, opts);
  const data = await res.json().catch(() => ({ error: `The app answered ${res.status}.` }));
  if (!res.ok || data.error) throw new Error(data.error || `The app answered ${res.status}.`);
  return data;
}

let toastTimer;
function toast(text, bad = false) {
  const t = $('[data-toast]');
  t.textContent = text;
  t.classList.toggle('bad', bad);
  t.hidden = false;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => (t.hidden = true), bad ? 9000 : 4000);
}

/** Runs a change with its button busy, then reads everything again. */
async function act(btn, fn, done) {
  if (btn) btn.disabled = true;
  try {
    const r = await fn();
    if (done) toast(typeof done === 'function' ? done(r) : done);
    await load();
  } catch (e) {
    toast(e.message, true);
  } finally {
    if (btn) btn.disabled = false;
  }
}

let savedSort = null;
try { savedSort = localStorage.getItem('xc-apps-sort'); } catch {}
const state = { data: null, tab: 'overview', checkup: null, sizes: null, open: new Set(), sort: SORT_KEYS.includes(savedSort) ? savedSort : 'needs' };

function size(bytes) {
  return bytes > 1e6 ? `${(bytes / 1e6).toFixed(1)} MB` : `${Math.round((bytes || 0) / 1e3)} KB`;
}

/** What an administrator's command starts with: sudo, or nothing on Windows (run the window as administrator). */
const sudo = () => state.data.windows ? '' : 'sudo ';

// region overview

function overview() {
  const box = $('[data-overview]');
  const d = state.data;
  const t = d.tool;
  if (!t.installed) {
    box.replaceChildren(h('div', { class: 'card' },
      h('h2', {}, 'phpxe-desktop isn\'t installed'),
      h('p', { class: 'muted' }, d.windows
        ? 'xe-control looks for the phpxe-desktop command in %LOCALAPPDATA%\\phpxe-desktop\\bin, Program Files and on the PATH. Its installer puts it there (PowerShell):'
        : 'xe-control looks for the phpxe-desktop command in ~/.local/bin, /usr/local/bin and on the PATH. Its installer puts it there:'),
      h('pre', { class: 'cmd' }, d.windows
        ? 'irm https://raw.githubusercontent.com/acidtumbleweed/phpxe-desktop/main/install.ps1 | iex'
        : 'curl -fsSL https://raw.githubusercontent.com/acidtumbleweed/phpxe-desktop/main/install.sh | bash')));
    return;
  }
  const latest = d.latest;
  const cards = [];
  const updateBtn = h('button', { class: 'primary', type: 'button' }, `Update to ${latest.version || 'the newest'}`);
  updateBtn.onclick = () => act(updateBtn, () => { updateBtn.textContent = 'Downloading…'; return api('/api/update', {}); }, (r) => r.out.split('\n').pop() || 'Updated.');
  const status = t.old
    ? h('p', { class: 'warn' }, `This phpxe-desktop (${t.version}) is older than xe-control: update it to change settings here.`)
    : d.update ? h('p', { class: 'accent-text' }, `${latest.version} is out (${latest.date}).`)
      : latest.error ? h('p', { class: 'muted' }, latest.error)
        : h('p', { class: 'good-text' }, 'Up to date.');
  const notes = latest.notes && d.update ? h('details', { class: 'notes' }, h('summary', {}, `What's new in ${latest.version}`), h('pre', {}, latest.notes)) : null;
  cards.push(h('div', { class: 'card wide' },
    h('div', { class: 'card-head' }, h('div', {},
      h('h2', {}, 'phpxe-desktop ', h('span', { class: 'version' }, t.version)),
      h('p', { class: 'muted small' }, t.command, t.target ? ` · ${t.target}` : '')),
      d.update || t.old ? updateBtn : null),
    status, notes,
    h('p', { class: 'muted small' }, 'Updating replaces the phpxe-desktop command (checked against its .sha256). Apps carry the launcher they were built with: they change when they\'re updated in xe-market.')));

  const s = t.settings;
  if (s) {
    const changed = s.sets.length;
    const go = h('button', { type: 'button' }, 'App windows →');
    go.onclick = () => tab('windows');
    cards.push(h('div', { class: 'card' },
      h('h2', {}, 'App windows'),
      h('p', {}, s.system.nvidia ? 'NVIDIA\'s graphics driver is loaded.' : 'No NVIDIA driver loaded.'),
      h('p', { class: 'muted' }, changed ? `Apps set ${changed} variable${changed === 1 ? '' : 's'} for their windows.` : 'Apps set nothing extra for their windows.'),
      go));
    const rts = t.runtimes;
    const ok = rts.system.filter((r) => r.ok);
    const php = h('button', { type: 'button' }, 'PHP →');
    php.onclick = () => tab('php');
    cards.push(h('div', { class: 'card' },
      h('h2', {}, 'PHP'),
      h('p', {}, ok.length ? ok.map((r) => `${r.name} ${r.version}`).join(', ') : 'No PHP found on this computer.'),
      h('p', { class: 'muted' }, `${rts.stored.length} kept to bundle into apps.`),
      php));
  }
  const market = h('button', { type: 'button', disabled: !d.market }, 'Open xe-market');
  market.onclick = () => act(market, () => api('/api/open-market', {}));
  if (d.apps) {
    const short = d.apps.filter((a) => !a.ok);
    const go = h('button', { type: 'button' }, 'Apps →');
    go.onclick = () => tab('apps');
    cards.push(h('div', { class: 'card' },
      h('h2', {}, 'Apps'),
      h('p', {}, `${d.apps.length} installed.`),
      short.length ? h('p', { class: 'warn' }, `${short.map((a) => a.name).join(', ')} need${short.length === 1 ? 's' : ''} something.`)
        : h('p', { class: 'good-text' }, 'Each has what it needs.'),
      go));
  }
  cards.push(h('div', { class: 'card' },
    h('h2', {}, 'xe-control ', h('span', { class: 'version' }, d.control)),
    h('p', { class: 'muted' }, 'xe-control and xe-market come with phpxe-desktop: they\'re updated in xe-market, and stay installed.'),
    market));
  box.replaceChildren(...cards);
}

// endregion

// region apps

async function copy(text, what) {
  try {
    await navigator.clipboard.writeText(text);
    toast(`Copied: paste it in a terminal${what ? ` ${what}` : ''}.`);
  } catch {
    toast(`Type it in a terminal: ${text}`);
  }
}

/** One requirement: what's here, and the button that gets it. */
function needRow(n, d) {
  const what = n.command ? 'phpxe-desktop' : n.name;
  const head = h('span', {}, h('code', {}, `${what} ${n.range}`), ' ',
    h('span', { class: n.ok ? 'good-text' : 'bad-text' }, n.ok ? `✓ ${n.have}` : n.have ? `${n.have} is installed` : 'not installed'));
  let action = null;
  if (n.fix === 'update') {
    action = h('button', { type: 'button', class: 'primary' }, `Update phpxe-desktop to ${d.latest.version}`);
    action.onclick = () => act(action, () => { action.textContent = 'Downloading…'; return api('/api/update', {}); }, (r) => r.out.split('\n').pop() || 'Updated.');
  } else if (n.fix === 'market') {
    action = h('button', { type: 'button', disabled: !d.market }, 'Get it in xe-market');
    action.onclick = () => act(action, () => api('/api/open-market', {}), `xe-market is opening: find ${n.name} there.`);
  } else if (!n.ok && n.command) {
    action = h('span', { class: 'muted small' }, 'No phpxe-desktop release is new enough yet.');
  }
  return h('li', {}, head, action);
}

/** A system app's PHP: the one it gets, or why none fits and the packages that would fix it. */
function phpRow(p) {
  if (p.mode === 'bundled') return h('li', {}, h('span', { class: 'muted' }, 'Brings its own PHP.'));
  if (p.mode === 'fetched') return h('li', {}, p.using
    ? h('span', { class: 'muted' }, `Uses a shared PHP ${p.using.version} (one on this computer that fits, shared between apps).`)
    : h('span', { class: 'muted' }, `Downloads PHP ${p.pinned?.php || ''} (${size(p.pinned?.size)}) the first time it starts, and shares it with other apps.`));
  if (p.mode !== 'system') return h('li', {}, h('span', { class: 'muted' }, 'Its PHP can\'t be read from its file.'));
  const want = `PHP ${p.version || 'any version'}${p.extensions?.length ? ` with ${p.extensions.join(', ')}` : ''}`;
  if (p.using) return h('li', {}, h('span', {}, h('code', {}, want), ' ', h('span', { class: 'good-text' }, `✓ ${p.using.version}`), h('span', { class: 'muted small' }, ` (${p.using.source})`)));
  const fix = [];
  const pk = p.packages || {};
  const what = p.versionFound ? (p.missing?.length ? `It's missing ${p.missing.join(', ')}.` : '') : 'No PHP here has the right version.';
  if (pk.command) {
    const copyBtn = h('button', { type: 'button' }, 'Copy');
    copyBtn.onclick = () => copy(pk.command, 'then press Look for PHPs');
    fix.push(h('div', { class: 'fix' }, h('pre', { class: 'cmd' }, pk.command), copyBtn));
    if (pk.ini?.length) fix.push(h('p', { class: 'muted small' }, `Then switch on ${pk.ini.map((e) => `extension=${e}`).join(', ')} in /etc/php/php.ini.`));
  } else {
    fix.push(h('p', { class: 'muted small' }, state.data.windows
      ? 'Install PHP for Windows from windows.php.net (the Thread Safe zip; switch the extensions on in its php.ini) and put its folder on the PATH.'
      : 'Install it with your system\'s package manager.'));
  }
  const look = h('button', { type: 'button' }, 'Look for PHPs');
  look.onclick = () => act(look, () => api('/api/runtime/detect', {}), (r) => r.out.split('\n').pop() || 'Done.');
  return h('li', { class: 'php-fix' },
    h('span', {}, h('code', {}, want), ' ', h('span', { class: 'bad-text' }, 'none fits')),
    h('p', { class: 'small' }, what, ' Once it\'s installed, phpxe-desktop needs to know: ', look),
    ...fix);
}

// Every version of the phpxe-desktop command here: the shared one and those kept beside it, with the apps each serves.
function commands() {
  const d = state.data;
  const box = $('[data-commands]');
  const list = d.commands || [];
  if (!list.length) {
    box.replaceChildren(h('p', { class: 'muted' }, d.tool.installed ? 'Update phpxe-desktop to see the versions kept here.' : 'phpxe-desktop isn\'t installed.'));
    return;
  }
  box.replaceChildren(...list.map((c) => h('div', { class: 'app-needs' },
    h('div', { class: 'card-head' },
      h('h3', {}, 'phpxe-desktop ', h('span', { class: 'version' }, c.version), ' ', h('span', { class: 'tag' }, c.kept ? 'Kept beside it' : 'The command')),
      c.kept && !c.apps.length ? h('button', { type: 'button', onclick: (e) => act(e.target, () => api('/api/command/forget', { version: c.version }), `Removed ${c.version}.`) }, 'Remove') : null),
    h('p', { class: 'muted small' }, c.apps.length ? `Used by ${c.apps.join(', ')}` : (c.kept ? 'No installed app uses it now.' : 'Every app that needs no other version.')),
    c.file ? h('p', { class: 'muted small mono' }, c.file) : null)));
}

// How much room each app takes (GET /api/storage, measured after the page is up: walking folders takes a moment).
async function loadSizes() {
  try {
    state.sizes = await api('/api/storage');
  } catch {
    state.sizes = { apps: {}, shared: {}, failed: true };
  }
  if (state.data) apps();
}

const PARTS = [['file', 'its file'], ['unpacked', 'the copy it runs from'], ['cache', 'cache'], ['data', 'what it saved']];

/** The room an app takes, part by part (in its details). */
function sizeLine(a) {
  const s = state.sizes?.apps?.[a.id];
  if (!s) return h('p', { class: 'muted small' }, state.sizes?.failed ? 'Its size couldn\'t be measured.' : 'Measuring…');
  const parts = PARTS.filter(([k]) => s[k] > 0).map(([k, label]) => `${label} ${size(s[k])}`);
  return h('p', { class: 'small' }, h('b', {}, size(s.total)), parts.length ? h('span', { class: 'muted' }, ` · ${parts.join(' · ')}`) : null,
    s.php ? h('span', { class: 'muted' }, ` · shares a ${size(s.php)} PHP`) : null);
}

const SORTS = { needs: 'Needs something first', name: 'Name', size: 'Size' };
function sortApps(list) {
  const by = state.sort;
  const total = (a) => state.sizes?.apps?.[a.id]?.total ?? -1;
  const name = (a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' });
  return [...list].sort(by === 'size' ? (a, b) => total(b) - total(a) || name(a, b) : by === 'name' ? name : (a, b) => (a.ok - b.ok) || name(a, b));
}

/** The bar above the list: how many apps, the room they take together, and the order. */
function appsBar(list) {
  const sizes = state.sizes?.apps;
  const all = sizes ? list.reduce((n, a) => n + (sizes[a.id]?.total || 0), 0) : null;
  const shared = Object.values(state.sizes?.shared || {}).reduce((n, p) => n + p.bytes, 0);
  const sort = h('select', { 'aria-label': 'Order' }, ...Object.entries(SORTS).map(([k, label]) => h('option', { value: k, selected: k === state.sort }, label)));
  sort.onchange = () => {
    state.sort = sort.value;
    try { localStorage.setItem('xc-apps-sort', sort.value); } catch {}
    apps();
  };
  return h('div', { class: 'bar apps-bar' },
    h('p', {}, `${list.length} app${list.length === 1 ? '' : 's'}`,
      all !== null ? h('span', { class: 'muted' }, ` · ${size(all)}${shared ? ` + ${size(shared)} shared PHP` : ''}`) : h('span', { class: 'muted' }, ' · measuring…')),
    h('label', { class: 'small muted' }, 'Order ', sort));
}

/** The app's icon (as installed), else its first letter on a colour of its own. */
function appIcon(a) {
  const letter = () => {
    const el = h('span', { class: 'app-icon letter', 'aria-hidden': 'true' }, (a.name.match(/[A-Za-z0-9]/)?.[0] || '?').toUpperCase());
    let hue = 0;
    for (const c of a.id) hue = (hue * 31 + c.charCodeAt(0)) % 360;
    el.style.setProperty('--hue', hue);
    return el;
  };
  if (!a.icon) return letter();
  const img = h('img', { class: 'app-icon', src: `/api/icon?id=${encodeURIComponent(a.id)}`, alt: '', width: 32, height: 32, loading: 'lazy' });
  img.onerror = () => img.replaceWith(letter());
  return img;
}

/** The status marks: ✓ or ✗ per check, what it means on hover or focus. */
function marks(a) {
  return h('span', { class: 'marks' }, ...a.checks.map((c) => h('span', {
    class: `mark ${c.ok ? 'ok' : 'bad'}`, tabindex: '0', role: 'img', 'aria-label': `${c.label}: ${c.detail}`, 'data-tip': `${c.label}\n${c.detail}`,
  }, c.ok ? '✓' : '✗')));
}

// region clean up

function dialog(title, body, foot) {
  $('[data-dialog-title]').textContent = title;
  $('[data-dialog-body]').replaceChildren(...body);
  $('[data-dialog-foot]').replaceChildren(...foot);
  $('[data-dialog]').hidden = false;
}
function closeDialog() { $('[data-dialog]').hidden = true; }

/** What the app keeps in its cache folder, part by part, with a box each: the parts better kept start unticked. */
async function cleanUp(a) {
  dialog(`Clean up ${a.name}`, [h('p', { class: 'muted' }, 'Measuring…')], []);
  let c;
  try {
    c = await api(`/api/cache?id=${encodeURIComponent(a.id)}`);
  } catch (e) {
    dialog(`Clean up ${a.name}`, [h('p', { class: 'warn' }, e.message)], [h('button', { type: 'button', onclick: closeDialog }, 'Close')]);
    return;
  }
  const boxes = [];
  const rows = c.parts.map((p) => {
    const box = h('input', { type: 'checkbox', value: p.key, checked: !p.keep && p.key !== 'copy' && p.bytes > 0, disabled: c.running || p.bytes === 0 });
    boxes.push([box, p]);
    return h('label', { class: `part${p.keep ? ' keep' : ''}` }, box,
      h('span', { class: 'grow' }, h('b', {}, p.label), p.keep ? h('span', { class: 'tag warn-tag' }, 'Better kept') : null,
        h('span', { class: 'muted small part-about' }, p.about)),
      h('span', { class: 'part-size' }, p.bytes ? size(p.bytes) : '—'));
  });
  const go = h('button', { type: 'button', class: 'primary' });
  const sum = () => {
    const picked = boxes.filter(([b]) => b.checked);
    go.textContent = picked.length ? `Clear ${size(picked.reduce((n, [, p]) => n + p.bytes, 0))}` : 'Clear';
    go.disabled = c.running || !picked.length;
  };
  for (const [b] of boxes) b.onchange = sum;
  sum();
  go.onclick = async () => {
    go.disabled = true;
    go.textContent = 'Clearing…';
    try {
      const r = await api('/api/cache/clear', { id: a.id, keys: boxes.filter(([b]) => b.checked).map(([b]) => b.value) });
      closeDialog();
      toast(`${a.name}: ${size(r.freed || 0)} cleared.`);
      state.sizes = null;
      await load();
      loadSizes();
    } catch (e) {
      toast(e.message, true);
      sum();
    }
  };
  dialog(`Clean up ${a.name}`, [
    c.running ? h('p', { class: 'warn' }, `${a.name} is running: close it first, it's using these files.`, ' ', stopButton(a, () => cleanUp(fresh(a)), true)) : null,
    h('p', { class: 'muted small' }, `Its cache folder holds ${size(c.bytes)}. What it saved (settings, documents) isn't here and stays.`),
    h('div', { class: 'parts' }, ...rows)].filter(Boolean),
    [h('button', { type: 'button', onclick: closeDialog }, 'Cancel'), go]);
}

/** Repair: a fresh copy of the app from its file at the next start; or, with its file gone, xe-market. */
function repair(a) {
  const missing = a.fileFound === false;
  const go = h('button', { type: 'button', class: 'primary' }, missing ? 'Open xe-market' : 'Repair');
  go.disabled = (!missing && a.running) || (missing && !state.data.market);
  go.onclick = () => act(go, () => (missing ? api('/api/open-market', {}) : api('/api/repair', { id: a.id })).then((r) => { closeDialog(); return r; }),
    missing ? `xe-market is opening: install ${a.name} there again.` : `${a.name} unpacks a fresh copy the next time it starts.`);
  dialog(`Repair ${a.name}`, [
    missing ? h('p', {}, `${a.name}'s file is missing, so it can't start. Install it again in xe-market: what it saved stays.`)
      : h('p', {}, `Removes the copy ${a.name} runs from, so its next start unpacks a fresh one from its file. Fixes an app whose files were changed or damaged; what it saved stays.`),
    !missing && a.running ? h('p', { class: 'warn' }, `${a.name} is running: close it first.`, ' ', stopButton(a, () => repair(fresh(a)))) : null,
    missing ? null : h('p', { class: 'muted small' }, 'Still not right? Install it again in xe-market: that downloads its file afresh and checks its signature.')].filter(Boolean),
  [h('button', { type: 'button', onclick: closeDialog }, 'Cancel'), go]);
}

// endregion

/** The app as the last load saw it (a dialog opened before a change). */
function fresh(a) {
  return (state.data.apps || []).find((x) => x.id === a.id) || a;
}

/**
 * Stop: the app is asked to quit (its windows, or in the tray, where xe-agent and xe-widget keep running after their
 * window closes), ended if it doesn't; when it's still there the button offers Force stop. Never xe-control itself.
 */
function stopButton(a, after = null, running = a.running) {
  if (!running || a.id === state.data.self) return null;
  const btn = h('button', { type: 'button', class: 'stop' }, 'Stop');
  btn.onclick = () => stopApp(a, btn, after);
  return btn;
}

async function stopApp(a, btn, after, force = false) {
  btn.disabled = true;
  btn.textContent = force ? 'Forcing…' : 'Stopping…';
  try {
    const r = await api('/api/stop', { id: a.id, force });
    if (r.running) {
      toast(`${a.name} is still running.`, true);
      btn.disabled = false;
      btn.textContent = 'Force stop';
      btn.onclick = () => stopApp(a, btn, after, true);
      return;
    }
    toast(r.found.length ? `${a.name} stopped.` : `${a.name} wasn't running.`);
    await load();
    if (after) after();
  } catch (e) {
    toast(e.message, true);
    btn.disabled = false;
    btn.textContent = force ? 'Force stop' : 'Stop';
  }
}

/** The Uninstall button, the box that asks first, or why it stays. */
function uninstallPart(a, card) {
  if (a.builtin) return h('span', { class: 'tag', title: 'xe-market keeps it up to date; it stays installed' }, 'Comes with phpxe-desktop');
  const btn = h('button', { type: 'button', class: 'danger' }, 'Uninstall…');
  btn.onclick = () => {
    if (card.querySelector('.confirm')) return;
    const s = state.sizes?.apps?.[a.id];
    const kept = s ? s.data + s.cache : 0;
    const keep = h('input', { type: 'radio', name: `purge-${a.id}`, value: 'keep', checked: true });
    const purge = h('input', { type: 'radio', name: `purge-${a.id}`, value: 'purge' });
    const go = h('button', { type: 'button', class: 'primary danger-fill' }, 'Uninstall');
    const cancel = h('button', { type: 'button' }, 'Cancel');
    const flags = a.kind === 'console' ? ['--phpxe-uninstall', '--phpxe-purge'] : ['--uninstall', '--purge'];
    const box = h('div', { class: 'confirm', role: 'group', 'aria-label': `Uninstall ${a.name}` },
      h('p', {}, h('b', {}, `Uninstall ${a.name}?`), ' It leaves the applications menu, and its file and the copy it runs from are removed.'),
      a.neededBy.length ? h('p', { class: 'warn small' }, `${a.neededBy.join(', ')} ${a.neededBy.length > 1 ? 'need' : 'needs'} it: ${a.neededBy.length > 1 ? 'they' : 'it'} would stop working.`) : null,
      a.running ? h('p', { class: 'warn small' }, `${a.name} is running: stop it first.`, ' ', stopButton(a)) : null,
      h('label', { class: 'choice' }, keep, h('span', {}, 'Keep what it saved', h('span', { class: 'muted small' }, s ? ` (${size(kept)}): installing it again picks up where you left off` : ': installing it again picks up where you left off'))),
      h('label', { class: 'choice' }, purge, h('span', {}, 'Delete what it saved too', h('span', { class: 'muted small' }, ': its settings and files, for good'))),
      a.system ? h('div', { class: 'fix' }, h('p', { class: 'small' }, state.data.windows ? 'It\'s installed for everyone, so it needs a PowerShell window run as administrator:' : 'It\'s installed for everyone, so it needs an administrator:'), h('pre', { class: 'cmd' }, `${sudo()}${a.file} ${flags[0]}`)) : null,
      h('div', { class: 'confirm-buttons' }, a.system ? null : go, a.system ? h('button', { type: 'button', onclick: () => copy(`${sudo()}${a.file} ${flags[0]}${purge.checked ? ` ${flags[1]}` : ''}`) }, 'Copy') : null, cancel));
    cancel.onclick = () => box.remove();
    go.onclick = async () => {
      go.disabled = cancel.disabled = true;
      go.textContent = 'Uninstalling…';
      try {
        const r = await api('/api/uninstall', { id: a.id, purge: purge.checked, anyway: a.neededBy.length > 0 });
        toast(`${a.name} is uninstalled${r.freed ? `: ${size(r.freed)} freed` : ''}${r.left && !purge.checked ? ` (${size(r.left)} it saved stays)` : ''}.`);
        state.sizes = null;
        await load();
        loadSizes();
      } catch (e) {
        toast(e.message, true);
        go.disabled = cancel.disabled = false;
        go.textContent = 'Uninstall';
      }
    };
    card.append(box);
    go.focus?.();
  };
  return btn;
}

function apps() {
  commands();
  const d = state.data;
  const box = $('[data-apps]');
  const count = $('[data-apps-count]');
  const short = (d.apps || []).filter((a) => !a.ok).length;
  count.textContent = short ? ` ${short}` : '';
  count.className = short ? 'accent' : '';
  const bar = $('[data-apps-bar]');
  if (!d.apps) {
    bar.replaceChildren();
    box.replaceChildren(h('p', { class: 'warn' }, d.tool.installed ? 'Update phpxe-desktop (Overview) to see what apps need here: 0.5.7 and later say.' : 'phpxe-desktop isn\'t installed.'));
    return;
  }
  if (!d.apps.length) {
    bar.replaceChildren();
    box.replaceChildren(h('p', { class: 'muted' }, 'No apps installed yet: xe-market installs them.'));
    return;
  }
  bar.replaceChildren(appsBar(d.apps));
  // Keep what's open across a redraw (sizes arriving while someone reads it).
  const confirming = new Set($$('.confirm', box).map((c) => c.closest('[data-app]')?.dataset.app));
  box.replaceChildren(...sortApps(d.apps).map((a) => {
    const open = state.open.has(a.id);
    const card = h('div', { class: `app-row${a.ok ? '' : ' short'}${open ? ' open' : ''}`, 'data-app': a.id });
    const s = state.sizes?.apps?.[a.id];
    const head = h('button', { type: 'button', class: 'app-head', 'aria-expanded': String(open) },
      appIcon(a),
      h('span', { class: 'app-name' }, h('b', {}, a.name), h('span', { class: 'version' }, a.version),
        a.running ? h('span', { class: 'running', title: 'Running now' }, '● running') : null,
        a.system ? h('span', { class: 'tag' }, 'Everyone') : null, a.kind === 'console' ? h('span', { class: 'tag' }, 'Command') : null),
      h('span', { class: 'app-size muted' }, s ? size(s.total) : state.sizes?.failed ? '' : '…'),
      h('span', { class: 'chev', 'aria-hidden': 'true' }, open ? '▾' : '▸'));
    head.onclick = () => {
      state.open.has(a.id) ? state.open.delete(a.id) : state.open.add(a.id);
      apps();
    };
    card.append(h('div', { class: 'app-line' }, head, marks(a)));
    if (open) {
      const detail = h('div', { class: 'app-detail' });
      const clean = h('button', { type: 'button' }, 'Clean up…');
      clean.onclick = () => cleanUp(a);
      const fix = h('button', { type: 'button' }, 'Repair…');
      fix.onclick = () => repair(a);
      detail.append(...[
        sizeLine(a),
        a.neededBy.length ? h('p', { class: 'muted small' }, `Needed by ${a.neededBy.join(', ')}`) : null,
        h('ul', { class: 'needs' }, ...a.needs.map((n) => needRow(n, d)), phpRow(a.php)),
        h('div', { class: 'detail-actions' }, stopButton(a), clean, fix, uninstallPart(a, detail)),
        h('p', { class: 'muted small mono' }, a.file)].filter(Boolean));
      card.append(detail);
      if (confirming.has(a.id)) detail.querySelector('.detail-actions button.danger')?.click();
    }
    return card;
  }));
}

// endregion

// region app windows

const OPTIONS = [
  { key: 'dmabuf', title: 'DMA-BUF renderer', about: 'How WebKit hands the picture to the screen. With NVIDIA\'s own driver it can leave a window black or frozen during video while the app keeps running.', auto: (sys) => sys.nvidia ? 'Auto: off here (NVIDIA\'s driver is loaded).' : 'Auto: on here.' },
  { key: 'compositing', title: 'Accelerated compositing', about: 'Drawing pages with the graphics card. Off helps with blank or flickering windows on some drivers and in virtual machines.', auto: () => 'Auto: on.' },
  { key: 'hardwareVideo', title: 'Hardware video decoding', about: 'Video decoded by the graphics card (VA-API, NVDEC). Off = decoded by the processor: slower, but a decoder that hangs can\'t freeze a window.', auto: () => 'Auto: on when the computer has a decoder for it.' },
];

function choice(key, value) {
  const group = h('div', { class: 'seg', role: 'radiogroup' });
  for (const v of ['auto', 'on', 'off']) {
    const b = h('button', { type: 'button', role: 'radio', 'aria-checked': String(v === value), class: v === value ? 'on' : '' }, v[0].toUpperCase() + v.slice(1));
    b.onclick = () => v !== value && act(b, () => api('/api/settings/set', { key, value: v }), 'Saved. Apps opened from now on use it.');
    group.append(b);
  }
  return group;
}

function windows() {
  const t = state.data.tool;
  const s = t.settings;
  const box = $('[data-settings]');
  if (!s) {
    box.replaceChildren(h('p', { class: 'warn' }, t.installed ? 'Update phpxe-desktop (Overview) to change these here.' : 'phpxe-desktop isn\'t installed.'));
    $('[data-envs]').replaceChildren();
    $('[data-sets]').replaceChildren();
    return;
  }
  const rows = OPTIONS.map((o) => h('div', { class: 'setting' },
    h('div', {}, h('h3', {}, o.title), h('p', { class: 'muted' }, o.about), h('p', { class: 'small' }, o.auto(s.system))),
    choice(o.key, s.settings[o.key])));
  const backend = h('select', { 'aria-label': 'Display backend' },
    ...[['auto', 'The desktop\'s'], ['x11', 'X11'], ['wayland', 'Wayland']].map(([v, l]) => h('option', { value: v, selected: (s.settings.backend || 'auto') === v }, l)));
  backend.onchange = () => act(backend, () => api('/api/settings/set', { key: 'backend', value: backend.value }), 'Saved.');
  rows.push(h('div', { class: 'setting' },
    h('div', {}, h('h3', {}, 'Display backend'), h('p', { class: 'muted' }, 'Which display system GTK uses. The desktop\'s own is right almost always; X11 can help an app that misbehaves under Wayland.')),
    backend));
  box.replaceChildren(...rows);

  $('[data-prefixes]').textContent = s.envPrefixes.join(' ');
  const envs = Object.entries(s.settings.env || {});
  $('[data-envs]').replaceChildren(...(envs.length ? envs.map(([k, v]) => {
    const rm = h('button', { type: 'button', class: 'danger', 'aria-label': `Remove ${k}` }, 'Remove');
    rm.onclick = () => act(rm, () => api('/api/settings/env', { name: k, value: null }), `${k} removed.`);
    return h('li', {}, h('code', {}, `${k}=${v}`), rm);
  }) : [h('li', { class: 'muted' }, 'None.')]));

  $('[data-sets]').replaceChildren(...(s.sets.length ? s.sets.map((v) => h('li', {},
    h('code', {}, `${v.name}=${v.value}`), ' ', h('span', { class: 'muted' }, v.why),
    v.environment != null ? h('span', { class: 'warn small' }, ` (your session already sets ${v.name}=${v.environment}: that wins)`) : null))
    : [h('li', { class: 'muted' }, 'Nothing: apps open with WebKit\'s and GStreamer\'s own defaults.')]));
  $('[data-settings-file]').textContent = s.exists ? s.path : `${s.path} (not written yet: the defaults)`;
}

// endregion

// region php

async function showText(title, fetcher) {
  $('[data-sheet-title]').textContent = title;
  $('[data-sheet-text]').textContent = 'Reading…';
  $('[data-sheet-find]').value = '';
  $('[data-sheet]').hidden = false;
  try {
    const text = await fetcher();
    $('[data-sheet-text]').textContent = text;
    $('[data-sheet-text]').dataset.full = text;
    $('[data-sheet-find]').focus();
  } catch (e) {
    $('[data-sheet-text]').textContent = e.message;
  }
}

function php() {
  const t = state.data.tool;
  const rts = t.runtimes;
  if (!rts) {
    $('[data-system]').replaceChildren(h('p', { class: 'warn' }, t.installed ? 'Update phpxe-desktop (Overview) to see its PHPs here.' : 'phpxe-desktop isn\'t installed.'));
    $('[data-stored]').replaceChildren();
    return;
  }
  const info = (name) => {
    const b = h('button', { type: 'button' }, 'PHP info');
    b.onclick = () => showText(`PHP info: ${name}`, async () => (await api(`/api/phpinfo?name=${encodeURIComponent(name)}`)).text);
    return b;
  };
  $('[data-system]').replaceChildren(...(rts.system.length ? rts.system.map((r) => {
    const def = r.default ? h('span', { class: 'tag good' }, 'Default') : null;
    const make = !r.default && r.ok ? h('button', { type: 'button' }, 'Make default') : null;
    if (make) make.onclick = () => act(make, () => api('/api/runtime/default', { name: r.name }), `${r.name} is the default.`);
    return h('div', { class: 'row' },
      h('div', { class: 'grow' }, h('h3', {}, r.name, ' ', r.ok ? h('span', { class: 'version' }, `PHP ${r.version}`) : null, ' ', def),
        r.ok ? h('p', { class: 'muted small' }, r.binary, ` · ${r.extensions.length} extensions`) : h('p', { class: 'bad-text small' }, r.error)),
      make, r.ok ? info(r.name) : null);
  }) : [h('p', { class: 'muted' }, 'None found. "Look for PHPs" checks the usual places; apps that bring their own PHP don\'t need one.')]));
  $('[data-stored]').replaceChildren(...(rts.stored.length ? rts.stored.map((r) => h('div', { class: 'row' },
    h('div', { class: 'grow' }, h('h3', {}, r.name, ' ', h('span', { class: 'version' }, `PHP ${r.version}`), ' ', h('span', { class: 'tag' }, r.kind || 'runtime')),
      h('p', { class: 'muted small' }, `${size(r.bytes)} · ${r.extensions.length} extensions · ${r.target}`)),
    info(r.name))) : [h('p', { class: 'muted' }, 'None. Download one below, or make one with phpxe-desktop runtime pack.')]));
  const sel = $('[data-fetch-versions]');
  const have = new Set(rts.stored.map((r) => r.name));
  sel.replaceChildren(...(state.data.fetchable || []).map((v) => h('option', { value: v }, `PHP ${v}${have.has(`php-${v}-static`) ? ' (again)' : ''}`)));
}

// endregion

// region check-up

async function checkup() {
  const list = $('[data-checkup]');
  list.replaceChildren(h('li', { class: 'muted' }, 'Checking…'));
  try {
    const r = await api('/api/doctor');
    state.checkup = r.lines;
    list.replaceChildren(...r.lines.map((l) => h('li', { class: l.state }, h('span', { class: 'mark', 'aria-hidden': 'true' }, l.state === 'ok' ? '✓' : l.state === 'bad' ? '!' : '·'), l.text)));
  } catch (e) {
    list.replaceChildren(h('li', { class: 'bad' }, e.message));
  }
}

// endregion

function draw() {
  overview();
  apps();
  windows();
  php();
}

async function load(fresh = false) {
  try {
    state.data = await api('/api/state' + (fresh ? '?fresh=1' : ''));
    draw();
  } catch (e) {
    toast(e.message, true);
  }
}

function tab(name) {
  state.tab = name;
  for (const b of $$('[data-tab]')) b.classList.toggle('active', b.dataset.tab === name);
  for (const p of $$('[data-panel]')) p.hidden = p.dataset.panel !== name;
  if (name === 'checkup' && !state.checkup) checkup();
}

for (const b of $$('[data-tab]')) b.onclick = () => tab(b.dataset.tab);
$('[data-refresh]').onclick = () => act($('[data-refresh]'), () => load(true).then(loadSizes));
$('[data-run-checkup]').onclick = checkup;
$('[data-reset]').onclick = (e) => act(e.target, () => api('/api/settings/reset', {}), 'Back to the defaults.');
$('[data-detect]').onclick = (e) => act(e.target, () => api('/api/runtime/detect', {}), (r) => r.out.split('\n').pop() || 'Done.');
$('[data-add-env]').onsubmit = (e) => {
  e.preventDefault();
  const f = e.target;
  act(f.querySelector('button'), () => api('/api/settings/env', { name: f.name.value.trim(), value: f.value.value }), `${f.name.value.trim()} added.`).then(() => f.reset());
};
$('[data-fetch]').onsubmit = (e) => {
  e.preventDefault();
  const btn = e.target.querySelector('button');
  const v = e.target.version.value;
  act(btn, () => { btn.textContent = 'Downloading…'; return api('/api/runtime/fetch', { version: v }); }, (r) => r.out.split('\n').pop() || `PHP ${v} is kept to bundle.`)
    .finally(() => (btn.textContent = 'Download'));
};
$('[data-dialog]').addEventListener('click', (e) => { if (e.target === $('[data-dialog]')) closeDialog(); });
$('[data-dialog-close]').onclick = closeDialog;
$('[data-sheet-close]').onclick = () => ($('[data-sheet]').hidden = true);
$('[data-sheet]').addEventListener('click', (e) => { if (e.target === $('[data-sheet]')) $('[data-sheet]').hidden = true; });
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { $('[data-sheet]').hidden = true; closeDialog(); } });
$('[data-sheet-find]').oninput = (e) => {
  const pre = $('[data-sheet-text]');
  const q = e.target.value.trim().toLowerCase();
  const full = pre.dataset.full || '';
  pre.textContent = q ? full.split('\n').filter((l) => l.toLowerCase().includes(q)).join('\n') || 'Nothing matches.' : full;
};

load().then(loadSizes);
