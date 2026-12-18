/**
 * Bulk Order Entry: a spreadsheet-like grid that takes rows pasted from Excel.
 *
 * - Ctrl+V of Excel cells (tab-separated, quoted cells with line breaks) fills the grid from the
 *   focused cell. Pasting again adds the new rows after the ones already there: a paste never
 *   overwrites cells that already hold something else. Empty cells stay empty; nothing shifts.
 * - Any number of rows (up to the server's limit, 20,000 by default): only the rows on screen are
 *   drawn, the rest live in memory, so big pastes stay fast.
 * - Addresses are sent for City suggestions; a confident match fills an empty City.
 * - Only rows changed since their last check are checked again, in parts. Duplicate Order
 *   Numbers are found here across all rows.
 * - Saving sends the ready rows in parts; the server saves them all together (all or nothing).
 *   Rows with errors can stay behind to be fixed. A copy of the rows is kept in this browser
 *   until they are saved, so a closed tab or a crash loses nothing.
 */

const START_ROWS = 15;
const SPARE_ROWS = 5; // empty rows kept after the last order
const OVERSCAN = 12; // rows drawn above and below the visible ones
const DRAFT_KEY = 'ceylon-ag:order-entry-draft:v1';

export function mountOrderEntry(root) {
    const config = JSON.parse(document.getElementById('order-entry-config').textContent);
    const FIELDS = config.fields; // [{key, label, required}]
    const KEYS = FIELDS.map((f) => f.key);
    const LABEL = Object.fromEntries(FIELDS.map((f) => [f.key, f.label]));
    const CITIES = config.cities;
    const MAX_ROWS = Number(root.dataset.maxRows);
    const PART = Number(root.dataset.partRows) || 1000;
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    const scroller = root.querySelector('#oe-scroll');
    const table = root.querySelector('#oe-grid');
    const tbody = table.querySelector('tbody');
    const alertBox = root.querySelector('#oe-alert');
    const menu = root.querySelector('#oe-city-menu');
    const problems = root.querySelector('#oe-problems');
    const overlay = root.querySelector('#oe-overlay');
    const modalEl = root.querySelector('#oe-confirm');
    const nextHint = root.querySelector('[data-next-paste]');

    /**
     * Every grid row: v (values), cityAuto (city filled from the address), candidates,
     * result (server check of the values that had signature `checked`).
     */
    const rows = [];
    let stats = { filled: 0, valid: 0, invalid: 0, unchecked: 0, cod: 0, dup: new Map(), lastFilled: -1 };
    let saving = false;
    let saved = false;

    // ---------- Row data ----------

    function blankRow() {
        return { v: Object.fromEntries(KEYS.map((k) => [k, ''])), cityAuto: false, candidates: [], result: null, checked: null };
    }

    const sig = (row) => KEYS.map((k) => row.v[k]).join('\u0001');
    const isBlank = (row) => KEYS.every((k) => row.v[k].trim() === '');
    const fresh = (row) => row.result !== null && row.checked === sig(row);

    /** Errors to show: the server's (while still current) plus duplicates found across all rows. */
    function errorsOf(i) {
        const row = rows[i];
        const errors = {};
        if (fresh(row)) {
            Object.entries(row.result.errors || {}).forEach(([k, m]) => {
                if (!(k === 'order_number' && / is also on row \d+\.$/.test(m))) errors[k] = m;
            });
        }
        const first = stats.dup.get(i);
        if (first !== undefined && !errors.order_number) {
            errors.order_number = `Order Number ${row.v.order_number.trim()} is also on row ${first + 1}.`;
        }

        return errors;
    }

    const warningsOf = (i) => (fresh(rows[i]) ? rows[i].result.warnings || {} : {});

    function ensureRows(count) {
        const target = Math.min(count, MAX_ROWS + SPARE_ROWS);
        while (rows.length < target) rows.push(blankRow());
    }

    /** Keep a few empty rows after the last order, and at least START_ROWS rows. */
    function ensureSpare() {
        ensureRows(Math.max(START_ROWS, stats.lastFilled + 1 + SPARE_ROWS));
    }

    /** Recount after changes: summary numbers, duplicates, the next paste row. */
    function recount() {
        const seen = new Map();
        const dup = new Map();
        let filled = 0;
        let lastFilled = -1;
        rows.forEach((row, i) => {
            if (isBlank(row)) return;
            filled++;
            lastFilled = i;
            const n = row.v.order_number.trim().toLowerCase();
            if (!n) return;
            if (seen.has(n)) dup.set(i, seen.get(n));
            else seen.set(n, i);
        });
        stats = { ...stats, dup, filled, lastFilled };

        let valid = 0;
        let invalid = 0;
        let cod = 0;
        rows.forEach((row, i) => {
            if (isBlank(row)) return;
            const bad = Object.keys(errorsOf(i)).length > 0;
            if (bad) invalid++;
            else if (fresh(row)) {
                valid++;
                cod += Math.round(Number(row.result.values.cod_amount || 0) * 100);
            }
        });
        Object.assign(stats, { valid, invalid, unchecked: filled - valid - invalid, cod });
        summary();
    }

    let recountFrame = null;
    function recountSoon() {
        if (recountFrame) return;
        recountFrame = requestAnimationFrame(() => {
            recountFrame = null;
            recount();
            ensureSpare();
            render();
            refreshAll();
        });
    }

    /** A row's values changed: its check is out of date. */
    function changed(i) {
        if (isBlank(rows[i])) {
            rows[i].result = null;
            rows[i].checked = null;
        }
        refresh(i);
        recountSoon();
        scheduleCheck();
        saveDraftSoon();
    }

    // ---------- Drawing only the visible rows ----------

    const topPad = document.createElement('tr');
    const bottomPad = document.createElement('tr');
    [topPad, bottomPad].forEach((tr) => {
        tr.className = 'oe-spacer';
        tr.innerHTML = `<td colspan="${KEYS.length + 2}"></td>`;
        tr.setAttribute('aria-hidden', 'true');
    });
    tbody.append(topPad, bottomPad);

    const live = new Map(); // row index -> tr
    const pool = [];
    let first = 0;
    let last = -1;
    let rowH = 35;
    let measured = false;

    function makeTr() {
        const tr = document.createElement('tr');
        tr.innerHTML = '<th scope="row" class="oe-num"><span class="oe-status" aria-hidden="true"></span><span class="oe-n"></span></th>'
            + KEYS.map((k) => `<td class="oe-col-${k}"><input class="oe-cell" data-field="${k}" autocomplete="off" spellcheck="false"${k === 'city' ? ' role="combobox" aria-autocomplete="list" aria-controls="oe-city-menu" aria-expanded="false"' : ''}></td>`).join('')
            + '<td class="oe-act"><button type="button" class="btn btn-link btn-sm text-secondary p-0" data-action="clear-row" title="Clear this row"><i class="bi bi-x-circle"></i><span class="visually-hidden">Clear row</span></button></td>';

        return tr;
    }

    function headHeight() {
        return table.tHead.offsetHeight;
    }

    function render() {
        const head = headHeight();
        const top = scroller.scrollTop;
        const height = scroller.clientHeight || 600;
        const s = Math.max(0, Math.floor((top - head) / rowH) - OVERSCAN);
        const e = Math.min(rows.length - 1, Math.ceil((top + height) / rowH) + OVERSCAN);

        // Drop rows that left the window.
        for (const [i, tr] of live) {
            if (i < s || i > e) {
                if (menuFor && tr.contains(menuFor)) closeMenu();
                tr.remove();
                live.delete(i);
                pool.push(tr);
            }
        }

        // Add the new ones around the rows still drawn (those are never moved, so typing keeps focus).
        const kept = live.size > 0;
        const keepFirst = kept ? Math.max(first, s) : e + 1;
        const keepLast = kept ? Math.min(last, e) : e;
        const anchor = kept ? live.get(keepFirst) : bottomPad;
        const before = document.createDocumentFragment();
        for (let i = s; i < keepFirst; i++) before.appendChild(draw(i));
        anchor.before(before);
        const after = document.createDocumentFragment();
        for (let i = Math.max(keepLast + 1, s); i <= e; i++) {
            if (!live.has(i)) after.appendChild(draw(i));
        }
        bottomPad.before(after);

        first = s;
        last = e;
        topPad.firstChild.style.height = `${s * rowH}px`;
        bottomPad.firstChild.style.height = `${Math.max(0, rows.length - 1 - e) * rowH}px`;
        topPad.style.display = s ? '' : 'none';
        bottomPad.style.display = e < rows.length - 1 ? '' : 'none';

        // Rows have one fixed height (CSS); measure it once, after the first rows are drawn.
        const sample = live.values().next().value;
        if (!measured && sample?.offsetHeight) {
            measured = true;
            if (Math.abs(sample.offsetHeight - rowH) > 0.5) {
                rowH = sample.offsetHeight;
                render();
            }
        }
    }

    function draw(i) {
        const tr = pool.pop() || makeTr();
        live.set(i, tr);
        fill(tr, i);

        return tr;
    }

    /** Put row i's values and state on its tr. */
    function fill(tr, i) {
        const row = rows[i];
        tr.dataset.row = i;
        tr.querySelector('.oe-n').textContent = i + 1;
        const errors = errorsOf(i);
        const warnings = warningsOf(i);
        const blank = isBlank(row);

        tr.querySelectorAll('.oe-cell').forEach((input) => {
            const k = input.dataset.field;
            if (input.value !== row.v[k]) input.value = row.v[k];
            input.setAttribute('aria-label', `${LABEL[k]}, row ${i + 1}`);
            const error = errors[k];
            const warning = warnings[k];
            const suggested = k === 'city' && row.cityAuto && row.v.city !== '';
            const ambiguous = k === 'city' && !row.v.city && row.candidates.length > 1;
            input.classList.toggle('is-invalid', Boolean(error));
            input.classList.toggle('is-warning', !error && Boolean(warning));
            input.classList.toggle('is-suggested', !error && !warning && suggested);
            input.classList.toggle('is-ambiguous', ambiguous);
            input.setAttribute('aria-invalid', error ? 'true' : 'false');
            input.title = error || warning
                || (suggested ? 'Suggested from the address. Click to change.' : '')
                || (ambiguous ? `The address mentions ${row.candidates.join(', ')}: choose the city.` : '');
            if (k === 'city') input.placeholder = ambiguous ? 'Choose a city' : '';
        });

        const bad = Object.keys(errors).length > 0;
        tr.classList.toggle('is-blank', blank);
        tr.classList.toggle('is-invalid', bad);
        tr.querySelector('.oe-status').className = 'oe-status ' + (blank ? '' : (bad ? 'bad' : (fresh(row) ? 'ok' : 'pending')));
    }

    const refresh = (i) => { const tr = live.get(i); if (tr) fill(tr, i); };
    const refreshAll = () => live.forEach((tr, i) => fill(tr, i));

    /** Scroll so row i is drawn and visible. */
    function ensureVisible(i) {
        render(); // first size the spacers for the current row count, or the scroll is cut short
        const head = headHeight();
        const top = head + i * rowH;
        if (top - head < scroller.scrollTop) scroller.scrollTop = top - head;
        else if (top + rowH > scroller.scrollTop + scroller.clientHeight) scroller.scrollTop = top + rowH - scroller.clientHeight + 2;
        render();
    }

    function cell(i, key) {
        return live.get(i)?.querySelector(`[data-field="${key}"]`) || null;
    }

    function goTo(i, key) {
        ensureVisible(i);
        cell(i, key)?.focus({ preventScroll: true });
    }

    scroller.addEventListener('scroll', () => {
        render();
        if (menuFor) renderMenu();
    }, { passive: true });
    window.addEventListener('resize', () => render());

    // ---------- Paste from Excel ----------

    /** Excel copies cells as tab-separated lines; cells with tabs, quotes or line breaks are quoted. */
    function parseClipboard(text) {
        const out = [];
        let row = [];
        let cellText = '';
        let quoted = false;
        text = text.replace(/\r\n?/g, '\n');

        for (let i = 0; i < text.length; i++) {
            const ch = text[i];
            if (quoted) {
                if (ch === '"' && text[i + 1] === '"') { cellText += '"'; i++; }
                else if (ch === '"') { quoted = false; }
                else { cellText += ch; }
            } else if (ch === '"' && cellText === '') {
                quoted = true;
            } else if (ch === '\t') {
                row.push(cellText); cellText = '';
            } else if (ch === '\n') {
                row.push(cellText); out.push(row); row = []; cellText = '';
            } else {
                cellText += ch;
            }
        }
        if (cellText !== '' || row.length) {
            row.push(cellText);
            out.push(row);
        }

        // Rows that are completely empty at the end of a copy are dropped.
        while (out.length && out[out.length - 1].every((c) => c.trim() === '')) out.pop();

        return out;
    }

    function looksLikeHeader(cells) {
        const norm = (s) => s.toLowerCase().replace(/[^a-z]/g, '');
        const labels = FIELDS.map((f) => norm(f.label));
        const hits = cells.filter((c) => c.trim() && labels.some((l) => l === norm(c) || (l.startsWith(norm(c)) && norm(c).length > 3))).length;

        return hits >= 3;
    }

    const clean = (value) => value.replace(/\s*\n+\s*/g, ', ').replace(/,\s*,/g, ',').trim();

    function clearAll() {
        rows.length = 0;
        clearDraft();
        restoreDraft({ rows: [] });
        renderProblems(false);
        problems.classList.add('d-none');
        alertBox.classList.add('d-none');
        goTo(0, KEYS[0]);
    }

    // The app's confirmation dialog (falls back to the browser's if the page has none).
    const ask = (message, options) => (window.ui ? window.ui.confirm(message, options) : Promise.resolve(window.confirm(message)));

    async function onPaste(event, startRow, startCol) {
        const text = (event.clipboardData || window.clipboardData).getData('text/plain');
        const multi = text && (text.includes('\t') || text.replace(/\r?\n$/, '').includes('\n'));
        if (startRow !== null && !multi) return; // one value into a cell: the browser pastes it
        if (!text) return;
        event.preventDefault();

        let data = parseClipboard(text);
        let skippedHeader = false;
        if (data.length && looksLikeHeader(data[0])) {
            data = data.slice(1);
            skippedHeader = true;
        }
        if (!data.length) return;

        // Pasting anywhere else on the page adds the rows after the last order.
        if (startRow === null) {
            startRow = stats.lastFilled + 1;
            startCol = 0;
        }

        // Never overwrite: if any target cell already holds something different, ask to add the rows at the end instead.
        const conflicts = [];
        data.forEach((cells, i) => {
            const row = rows[startRow + i];
            if (!row) return;
            cells.forEach((value, j) => {
                const key = KEYS[startCol + j];
                if (key && row.v[key].trim() !== '' && row.v[key] !== clean(value)) conflicts.push(startRow + i);
            });
        });
        if (conflicts.length) {
            const from = Math.min(...conflicts) + 1;
            const to = Math.max(...conflicts) + 1;
            const end = stats.lastFilled + 2;
            const add = await ask(`Rows ${from}${to > from ? `–${to}` : ''} already have orders in the cells this paste would fill. Add the ${data.length.toLocaleString()} pasted rows after the last order (from row ${end.toLocaleString()}) instead? To replace rows, clear them first.`,
                { title: 'These rows are not empty', ok: 'Add after the last order' });
            if (!add) return;
            startRow = stats.lastFilled + 1;
            startCol = 0;
        }

        const filledAfter = stats.filled + data.length;
        if (filledAfter > MAX_ROWS) {
            showAlert('danger', `This paste has ${data.length.toLocaleString()} rows. With the ${stats.filled.toLocaleString()} orders already in the table that is more than ${MAX_ROWS.toLocaleString()}, the most one save can take. Nothing was pasted. Save these orders first, then paste the rest.`);
            return;
        }

        ensureRows(startRow + data.length);
        let extraColumns = 0;
        const touched = [];
        data.forEach((cells, i) => {
            const r = startRow + i;
            const row = rows[r];
            cells.forEach((value, j) => {
                const key = KEYS[startCol + j];
                if (!key) {
                    if (value.trim() !== '') extraColumns = Math.max(extraColumns, startCol + j - KEYS.length + 1);
                    return;
                }
                row.v[key] = clean(value);
                if (key === 'city') row.cityAuto = false;
            });
            if (isBlank(row)) { row.result = null; row.checked = null; }
            touched.push(r);
        });

        recount();
        ensureSpare();
        const next = startRow + data.length;
        goTo(next, KEYS[startCol] || KEYS[0]);
        refreshAll();

        const notes = [`Pasted ${data.length.toLocaleString()} row${data.length === 1 ? '' : 's'} (rows ${(startRow + 1).toLocaleString()}–${next.toLocaleString()}).`];
        if (skippedHeader) notes.push('The header row was skipped.');
        notes.push(`Paste again to add more: the cursor is on row ${(next + 1).toLocaleString()}.`);
        if (extraColumns) notes.push(`<strong>${extraColumns} column${extraColumns === 1 ? '' : 's'} on the right did not fit</strong> after Remarks and were not pasted: check the column order.`);
        showAlert(extraColumns ? 'warning' : 'success', notes.join(' '));

        saveDraftSoon();
        suggestCities(touched).then(() => checkSoon(200));
    }

    tbody.addEventListener('paste', (e) => {
        const input = e.target.closest('.oe-cell');
        if (input) onPaste(e, Number(input.closest('tr').dataset.row), KEYS.indexOf(input.dataset.field));
    });

    // Ctrl+V with no cell focused (e.g. after clicking the page): add the rows at the end.
    document.addEventListener('paste', (e) => {
        if (e.defaultPrevented || e.target.closest?.('input, textarea, select, [contenteditable="true"], .modal')) return;
        onPaste(e, null, 0);
    });

    // ---------- City suggestions ----------

    let cityTimer = null;
    const pendingAddresses = new Set();

    function suggestCitiesSoon(i) {
        pendingAddresses.add(i);
        clearTimeout(cityTimer);
        cityTimer = setTimeout(() => {
            const list = [...pendingAddresses];
            pendingAddresses.clear();
            suggestCities(list);
        }, 450);
    }

    async function suggestCities(indexes) {
        const addresses = {};
        indexes.forEach((i) => {
            const row = rows[i];
            if (!row) return;
            if (row.v.address.trim() !== '' && (row.v.city.trim() === '' || row.cityAuto)) {
                addresses[i] = row.v.address;
            } else if (row.cityAuto && row.v.address.trim() === '') {
                row.v.city = '';
                row.cityAuto = false;
                refresh(i);
            }
        });

        const keys = Object.keys(addresses);
        for (let start = 0; start < keys.length; start += 500) {
            const chunk = Object.fromEntries(keys.slice(start, start + 500).map((k) => [k, addresses[k]]));
            let data;
            try {
                data = await post(root.dataset.citiesUrl, { addresses: chunk });
            } catch {
                return; // suggestions are a help only: the Admin can still pick the city
            }

            Object.entries(data.matches).forEach(([key, match]) => {
                const i = Number(key);
                const row = rows[i];
                if (!row || row.v.address !== addresses[key]) return; // edited again meanwhile
                if (row.v.city.trim() !== '' && !row.cityAuto) return; // the Admin typed a city

                row.candidates = match.candidates || [];
                row.v.city = match.city || '';
                row.cityAuto = Boolean(match.city);
                refresh(i);
            });
            recountSoon();
            saveDraftSoon();
        }
    }

    // ---------- City dropdown ----------

    let menuFor = null; // input element
    let menuIndex = -1;

    function openMenu(input) {
        menuFor = input;
        renderMenu();
    }

    function renderMenu() {
        if (!menuFor || !menuFor.isConnected) {
            closeMenu();
            return;
        }
        const row = rows[Number(menuFor.closest('tr').dataset.row)];
        const typed = menuFor.value.trim().toLowerCase();
        const fromAddress = row.candidates.filter((c) => !typed || c.toLowerCase().includes(typed) || row.cityAuto);

        const starts = [];
        const contains = [];
        if (typed && !(row.cityAuto && typed === row.v.city.toLowerCase())) {
            for (const c of CITIES) {
                const lc = c.toLowerCase();
                if (lc.startsWith(typed)) starts.push(c);
                else if (lc.includes(typed)) contains.push(c);
                if (starts.length >= 40) break;
            }
        }
        const others = [...starts, ...contains].filter((c) => !fromAddress.includes(c)).slice(0, 40);

        let html = '';
        if (fromAddress.length) {
            html += '<h6 class="dropdown-header">From the address</h6>' + fromAddress.map((c) => option(c, true)).join('');
        }
        if (others.length) {
            html += '<h6 class="dropdown-header">Cities</h6>' + others.map((c) => option(c, false)).join('');
        }
        if (!html) {
            html = `<div class="dropdown-item-text small text-secondary">${typed ? 'No listed city matches. The typed city will be used.' : 'Type to search cities.'}</div>`;
        }

        menu.innerHTML = html;
        menuIndex = -1;
        const rect = menuFor.getBoundingClientRect();
        menu.style.left = `${Math.max(8, Math.min(rect.left, window.innerWidth - 280))}px`;
        menu.style.top = `${rect.bottom + 2}px`;
        menu.classList.add('show');
        menuFor.setAttribute('aria-expanded', 'true');
    }

    function option(city, suggested) {
        const safe = escapeHtml(city);
        return `<button type="button" class="dropdown-item d-flex justify-content-between gap-3" role="option" data-city="${safe}">${safe}${suggested ? '<i class="bi bi-geo-alt text-success"></i>' : ''}</button>`;
    }

    function closeMenu() {
        menu.classList.remove('show');
        menuFor?.setAttribute('aria-expanded', 'false');
        menuFor = null;
    }

    function pickCity(city) {
        if (!menuFor) return;
        const input = menuFor;
        const i = Number(input.closest('tr').dataset.row);
        rows[i].v.city = city;
        rows[i].cityAuto = false;
        closeMenu();
        changed(i);
        input.focus();
    }

    menu.addEventListener('mousedown', (e) => e.preventDefault()); // keep focus in the cell
    menu.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-city]');
        if (btn) pickCity(btn.dataset.city);
    });

    function moveMenu(step) {
        const items = [...menu.querySelectorAll('[data-city]')];
        if (!items.length) return;
        menuIndex = (menuIndex + step + items.length) % items.length;
        items.forEach((el, i) => el.classList.toggle('active', i === menuIndex));
        items[menuIndex].scrollIntoView({ block: 'nearest' });
    }

    // ---------- Checking (changed rows only, in parts) ----------

    let checkTimer = null;
    let checking = null;

    function scheduleCheck() {
        checkSoon(1500);
    }

    function checkSoon(ms) {
        clearTimeout(checkTimer);
        checkTimer = setTimeout(() => runCheck(false), ms);
    }

    /** @returns {Promise<boolean>} true when every order has a current check */
    async function runCheck(showProblems, progress) {
        clearTimeout(checkTimer);
        if (checking) await checking; // one check at a time
        checking = (async () => {
            const dirty = [];
            rows.forEach((row, i) => {
                if (!isBlank(row) && !fresh(row)) dirty.push(i);
            });

            for (let start = 0; start < dirty.length; start += PART) {
                const part = dirty.slice(start, start + PART);
                const sent = {};
                const sigs = {};
                part.forEach((i) => { sent[i] = rows[i].v; sigs[i] = sig(rows[i]); });
                progress?.(Math.min(start + PART, dirty.length), dirty.length);

                const data = await post(root.dataset.checkUrl, { rows: sent });
                Object.entries(data.rows).forEach(([key, result]) => {
                    const row = rows[Number(key)];
                    if (!row || sig(row) !== sigs[key]) return; // edited while checking: checked again later
                    row.result = result;
                    row.checked = result ? sigs[key] : null;
                });
                recount();
                refreshAll();
            }

            return rows.every((row) => isBlank(row) || fresh(row));
        })();

        try {
            const done = await checking;
            renderProblems(showProblems);

            return done;
        } catch (e) {
            if (showProblems) showAlert('danger', escapeHtml(e.message));

            return false;
        } finally {
            checking = null;
        }
    }

    function summary() {
        const set = (name, text) => {
            const el = root.querySelector(`[data-summary="${name}"]`);
            el.textContent = text || '';
            el.classList.toggle('d-none', !text);
        };

        set('orders', `${stats.filled.toLocaleString()} order${stats.filled === 1 ? '' : 's'}`);
        set('valid', stats.valid ? `${stats.valid.toLocaleString()} ready` : '');
        set('invalid', stats.invalid ? `${stats.invalid.toLocaleString()} with errors` : '');
        set('unchecked', stats.unchecked && stats.filled ? `${stats.unchecked.toLocaleString()} not checked yet` : '');
        set('cod', stats.valid ? `COD Rs ${(stats.cod / 100).toLocaleString('en-LK', { minimumFractionDigits: 2 })}` : '');
        if (nextHint) nextHint.textContent = (stats.lastFilled + 2).toLocaleString();
    }

    function renderProblems(show) {
        const list = problems.querySelector('.oe-problem-list');
        const items = [];
        let total = 0;
        rows.forEach((row, i) => {
            if (isBlank(row)) return;
            Object.entries(errorsOf(i)).forEach(([key, message]) => {
                total++;
                if (items.length < 200) {
                    items.push(`<li><button type="button" class="list-group-item list-group-item-action small" data-goto="${i}:${key}"><strong>Row ${(i + 1).toLocaleString()}</strong> · ${escapeHtml(LABEL[key] || key)}: ${escapeHtml(message)}</button></li>`);
                }
            });
        });
        list.innerHTML = items.join('') + (total > 200 ? `<li class="list-group-item small text-secondary">…and ${(total - 200).toLocaleString()} more.</li>` : '');
        problems.classList.toggle('d-none', !total || (!show && problems.classList.contains('d-none')));
    }

    // ---------- Saving ----------

    let toSave = [];
    let toKeep = [];

    async function startSave() {
        if (saving) return;
        if (!stats.filled) {
            showAlert('warning', 'Paste or type at least one order first.');
            return;
        }

        setBusy(true, `Checking ${stats.filled.toLocaleString()} orders…`);
        const done = await runCheck(true, (n, total) => setBusyText(`Checking orders… ${n.toLocaleString()} of ${total.toLocaleString()}`));
        setBusy(false);
        if (!done) {
            if (!alertBox.classList.contains('alert-danger')) showAlert('danger', 'Some orders could not be checked. Try again.');
            return;
        }

        toSave = [];
        toKeep = [];
        rows.forEach((row, i) => {
            if (isBlank(row)) return;
            (Object.keys(errorsOf(i)).length ? toKeep : toSave).push(i);
        });

        if (!toSave.length) {
            renderProblems(true);
            showAlert('danger', `All ${toKeep.length.toLocaleString()} orders have errors (marked red). Fix them, then save again. Nothing was saved.`);
            goTo(toKeep[0], Object.keys(errorsOf(toKeep[0]))[0]);
            return;
        }

        openPreview();
    }

    function openPreview() {
        const cod = toSave.reduce((s, i) => s + Math.round(Number(rows[i].result.values.cod_amount || 0) * 100), 0);
        const cities = new Set(toSave.map((i) => rows[i].result.values.city));
        const warnings = toSave.filter((i) => Object.keys(warningsOf(i)).length).length;
        const n = toSave.length.toLocaleString();

        root.querySelector('#oe-confirm-title').textContent = toKeep.length ? `Save the ${n} ready orders?` : `Save all ${n} orders?`;
        root.querySelector('#oe-confirm-stats').innerHTML = [
            ['Orders to save', n],
            ['Labels to print', n],
            ['Total COD', 'Rs ' + (cod / 100).toLocaleString('en-LK', { minimumFractionDigits: 2 })],
            ['Cities', cities.size.toLocaleString()],
        ].map(([l, v]) => `<div class="col-6 col-md-3"><div class="border rounded p-2 h-100"><div class="small text-secondary">${l}</div><div class="fw-semibold fs-5">${v}</div></div></div>`).join('')
            + (toKeep.length ? `<div class="col-12"><div class="alert alert-danger small py-2 mb-0"><i class="bi bi-exclamation-octagon me-1"></i><strong>${toKeep.length.toLocaleString()} order${toKeep.length === 1 ? ' has' : 's have'} errors and will not be saved.</strong> They stay here on Bulk Order Entry so you can fix and save them afterwards.</div></div>` : '')
            + (warnings ? `<div class="col-12"><div class="alert alert-warning small py-2 mb-0">${warnings.toLocaleString()} order${warnings === 1 ? ' has' : 's have'} a note (yellow cells, e.g. a city not in the list). They can still be saved.</div></div>` : '');

        const shown = toSave.slice(0, 300);
        root.querySelector('#oe-confirm-rows').innerHTML = shown.map((i) => {
            const v = rows[i].result.values;
            return `<tr><td class="text-secondary">${i + 1}</td><td>${escapeHtml(v.order_number)}</td><td>${escapeHtml(v.customer_name)}</td><td>${escapeHtml(v.city)}</td><td>${escapeHtml(v.phone)}</td><td class="text-end">${Number(v.cod_amount).toLocaleString('en-LK', { minimumFractionDigits: 2 })}</td></tr>`;
        }).join('') + (toSave.length > shown.length ? `<tr><td colspan="6" class="text-secondary text-center">…and ${(toSave.length - shown.length).toLocaleString()} more orders.</td></tr>` : '');

        root.querySelector('[data-action="confirm-save"] span').textContent = toKeep.length ? `Save ${n} ready orders and print labels` : 'Save and print labels';
        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    async function confirmSave() {
        if (saving) return;
        const button = root.querySelector('[data-action="confirm-save"]');
        button.disabled = true;
        window.bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        setBusy(true, `Saving ${toSave.length.toLocaleString()} orders…`);
        const key = root.dataset.key;

        try {
            let data;
            if (toSave.length <= PART) {
                data = await post(root.dataset.storeUrl, { key, rows: Object.fromEntries(toSave.map((i) => [i, rows[i].v])), kept: toKeep.length });
            } else {
                const parts = Math.ceil(toSave.length / PART);
                for (let p = 0; p < parts; p++) {
                    setBusyText(`Sending orders… ${Math.min((p + 1) * PART, toSave.length).toLocaleString()} of ${toSave.length.toLocaleString()}`);
                    const part = toSave.slice(p * PART, (p + 1) * PART);
                    await post(root.dataset.partUrl, { key, part: p, rows: Object.fromEntries(part.map((i) => [i, rows[i].v])) });
                }
                setBusyText(`Saving ${toSave.length.toLocaleString()} orders…`);
                data = await post(root.dataset.storeUrl, { key, parts, kept: toKeep.length });
            }

            saved = true;
            if (toKeep.length) {
                writeDraft(toKeep.map((i) => rows[i]), true);
            } else {
                clearDraft();
            }
            setBusyText(`${data.orders.toLocaleString()} orders saved as ${data.batch_code}. Opening label printing…`);
            window.location.assign(data.redirect);
        } catch (e) {
            setBusy(false);
            button.disabled = false;
            if (e.errors) applyServerErrors(e.errors);
            showAlert('danger', `${escapeHtml(e.message)} Nothing was saved.`);
        }
    }

    function applyServerErrors(errors) {
        let firstBad = null;
        Object.entries(errors).forEach(([field, messages]) => {
            const m = field.match(/^rows\.(\d+)\.(\w+)$/);
            if (!m || !rows[m[1]]) return;
            const i = Number(m[1]);
            const row = rows[i];
            row.result = row.result || { values: { ...row.v }, errors: {}, warnings: {} };
            row.result.errors = { ...(row.result.errors || {}), [m[2]]: messages[0] };
            row.checked = sig(row);
            if (firstBad === null) firstBad = [i, m[2]];
        });
        recount();
        refreshAll();
        renderProblems(true);
        if (firstBad) goTo(...firstBad);
    }

    function setBusy(on, text) {
        saving = on;
        overlay.classList.toggle('d-none', !on);
        if (text) setBusyText(text);
        root.querySelectorAll('[data-action="save"], [data-action="check"]').forEach((b) => { b.disabled = on; });
    }

    function setBusyText(text) {
        document.getElementById('oe-overlay-text').textContent = text;
    }

    // ---------- Copy kept in this browser ----------

    let draftTimer = null;
    let draftWarned = false;

    function saveDraftSoon() {
        clearTimeout(draftTimer);
        draftTimer = setTimeout(() => {
            const filled = rows.filter((r) => !isBlank(r));
            if (filled.length) writeDraft(filled, false);
            else clearDraft();
        }, 1000);
    }

    function writeDraft(list, left) {
        try {
            localStorage.setItem(DRAFT_KEY, JSON.stringify({
                at: new Date().toISOString(),
                left,
                rows: list.map((r) => [KEYS.map((k) => r.v[k]), r.cityAuto ? 1 : 0]),
            }));
        } catch {
            if (!draftWarned) {
                draftWarned = true;
                showAlert('warning', 'These rows are too many to keep a backup copy in this browser. Save them before closing the page.');
            }
        }
    }

    function clearDraft() {
        try { localStorage.removeItem(DRAFT_KEY); } catch { /* storage unavailable */ }
    }

    function readDraft() {
        try {
            const d = JSON.parse(localStorage.getItem(DRAFT_KEY) || 'null');
            return d && Array.isArray(d.rows) && d.rows.length ? d : null;
        } catch {
            return null;
        }
    }

    function restoreDraft(d) {
        rows.length = 0;
        d.rows.forEach(([values, auto]) => {
            const row = blankRow();
            KEYS.forEach((k, j) => { row.v[k] = String(values[j] ?? ''); });
            row.cityAuto = Boolean(auto);
            rows.push(row);
        });
        recount();
        ensureSpare();
        scroller.scrollTop = 0;
        live.forEach((tr) => { tr.remove(); pool.push(tr); });
        live.clear();
        render();
        checkSoon(100);
    }

    function offerDraft() {
        const d = readDraft();
        if (!d) return;
        const n = d.rows.length.toLocaleString();
        const when = new Date(d.at).toLocaleString();

        if (d.left) {
            restoreDraft(d);
            showAlert('warning', `<strong>${n} order${d.rows.length === 1 ? '' : 's'} with errors</strong> from your last save ${d.rows.length === 1 ? 'was' : 'were'} not saved and ${d.rows.length === 1 ? 'is' : 'are'} back in the table. Fix the red cells, then save. <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-action="discard-draft">Clear them</button>`);
            return;
        }

        showAlert('info', `${n} unsaved row${d.rows.length === 1 ? '' : 's'} from ${escapeHtml(when)} ${d.rows.length === 1 ? 'is' : 'are'} kept in this browser.
            <button type="button" class="btn btn-sm btn-ceylon ms-2" data-action="restore-draft">Restore them</button>
            <button type="button" class="btn btn-sm btn-outline-secondary ms-1" data-action="discard-draft">Discard</button>`);
    }

    // ---------- Helpers ----------

    async function post(url, body) {
        let res;
        try {
            res = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(body),
            });
        } catch {
            throw new Error('No connection to the server. Your rows are still here: try again.');
        }
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            const error = new Error(res.status === 419 ? 'Your session expired. Reload the page: your rows are kept in this browser.'
                : res.status === 429 ? 'Too many requests. Wait a few seconds and try again.'
                    : res.status === 413 ? 'Too much data in one request. Try again.'
                        : (data.message || `The server answered ${res.status}.`));
            error.errors = data.errors;
            throw error;
        }

        return data;
    }

    function showAlert(type, html) {
        alertBox.className = `alert alert-${type} alert-dismissible`;
        alertBox.innerHTML = `${html}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>`;
        alertBox.classList.remove('d-none');
    }

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    // ---------- Events ----------

    tbody.addEventListener('input', (e) => {
        const input = e.target.closest('.oe-cell');
        if (!input) return;
        const i = Number(input.closest('tr').dataset.row);
        const key = input.dataset.field;
        rows[i].v[key] = input.value;

        if (key === 'city') {
            rows[i].cityAuto = false;
            openMenu(input);
        }
        if (key === 'address') suggestCitiesSoon(i);
        changed(i);
    });

    tbody.addEventListener('focusin', (e) => {
        const input = e.target.closest('.oe-cell');
        input?.closest('tr').classList.add('is-active');
        if (input?.dataset.field === 'city') openMenu(input);
    });
    tbody.addEventListener('focusout', (e) => {
        e.target.closest('tr')?.classList.remove('is-active');
        if (e.target.dataset?.field === 'city') setTimeout(() => { if (document.activeElement !== menuFor) closeMenu(); }, 120);
    });

    tbody.addEventListener('keydown', (e) => {
        const input = e.target.closest('.oe-cell');
        if (!input) return;
        const i = Number(input.closest('tr').dataset.row);
        const key = input.dataset.field;

        if (menuFor === input && menu.classList.contains('show')) {
            if (e.key === 'ArrowDown') { e.preventDefault(); moveMenu(1); return; }
            if (e.key === 'ArrowUp') { e.preventDefault(); moveMenu(-1); return; }
            if (e.key === 'Enter' && menuIndex >= 0) { e.preventDefault(); pickCity(menu.querySelectorAll('[data-city]')[menuIndex].dataset.city); return; }
            if (e.key === 'Escape') { closeMenu(); return; }
        }

        if (e.key === 'Enter' || e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            const next = i + (e.key === 'ArrowUp' ? -1 : 1);
            if (next < 0) return;
            if (next >= rows.length) ensureRows(next + 1);
            goTo(next, key);
        }
    });

    tbody.addEventListener('click', (e) => {
        if (!e.target.closest('[data-action="clear-row"]')) return;
        const i = Number(e.target.closest('tr').dataset.row);
        Object.assign(rows[i], blankRow());
        changed(i);
    });

    root.addEventListener('click', (e) => {
        const action = e.target.closest('[data-action]')?.dataset.action;
        const go = e.target.closest('[data-goto]');
        if (go) {
            const [i, key] = go.dataset.goto.split(':');
            goTo(Number(i), key);
        }
        if (action === 'add-rows') {
            const before = rows.length;
            ensureRows(rows.length + 10);
            if (rows.length === before) showAlert('warning', `The table already has the maximum of ${MAX_ROWS.toLocaleString()} rows.`);
            render();
            goTo(before, KEYS[0]);
        } else if (action === 'clear-all') {
            if (stats.filled) {
                ask(`Clear all ${stats.filled.toLocaleString()} orders in the table? They have not been saved.`, { title: 'Clear the table?', ok: 'Clear all', danger: true })
                    .then((yes) => { if (yes) clearAll(); });
                return;
            }
            clearAll();
        } else if (action === 'check') {
            runCheck(true, (n, total) => showAlert('info', `Checking… ${n.toLocaleString()} of ${total.toLocaleString()}`)).then((done) => {
                if (!done) return;
                showAlert(stats.invalid ? 'danger' : 'success', stats.invalid
                    ? `${stats.valid.toLocaleString()} of ${stats.filled.toLocaleString()} orders are ready; ${stats.invalid.toLocaleString()} have errors (marked red).`
                    : `All ${stats.filled.toLocaleString()} orders are ready to save.`);
            });
        } else if (action === 'save') {
            startSave();
        } else if (action === 'confirm-save') {
            confirmSave();
        } else if (action === 'restore-draft') {
            const d = readDraft();
            if (d) restoreDraft(d);
            showAlert('success', `${stats.filled.toLocaleString()} rows restored.`);
        } else if (action === 'discard-draft') {
            ask('Remove the kept rows? They have not been saved.', { title: 'Remove kept rows?', ok: 'Remove', danger: true }).then((yes) => {
                if (!yes) return;
                clearDraft();
                rows.length = 0;
                restoreDraft({ rows: [] });
                alertBox.classList.add('d-none');
            });
        }
    });

    window.addEventListener('scroll', () => menuFor && renderMenu(), { passive: true });

    window.addEventListener('beforeunload', (e) => {
        if (!saved && stats.filled) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    ensureRows(START_ROWS);
    recount();
    render();
    offerDraft();
    cell(0, KEYS[0])?.focus({ preventScroll: true });

    // For automated checks of the page (no effect on use).
    root.orderEntry = { rows, stats: () => stats, render, live };
}
