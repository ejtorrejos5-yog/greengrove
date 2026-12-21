// Greengrove Pickleball - live availability grid + free-form time picker
(function () {
    const cfg = window.GG;
    const grid = document.getElementById('slotGrid');
    const summary = document.getElementById('selSummary');
    const submitBtn = document.getElementById('submitBtn');
    const fCourt = document.getElementById('fCourt');
    const fStart = document.getElementById('fStart');
    const fEnd = document.getElementById('fEnd');

    const toMin = (t) => { if (!t) return null; const [h, m] = t.split(':').map(Number); return h * 60 + m; };
    const toTime = (m) => { m = m % 1440; return String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0'); };
    const nice = (m) => { const h = Math.floor(m / 60) % 24; return ((h % 12) || 12) + ':' + String(m % 60).padStart(2, '0') + ' ' + (h < 12 ? 'AM' : 'PM'); };
    const niceSlot = (s, e) => {
        const hs = Math.floor(s / 60) % 24, he = Math.floor(e / 60) % 24;
        const ps = hs < 12 ? 'AM' : 'PM', pe = he < 12 ? 'AM' : 'PM';
        const a = (hs % 12) || 12, b = (he % 12) || 12;
        return ps === pe ? a + ' – ' + b + ' ' + ps : a + ' ' + ps + ' – ' + b + ' ' + pe;
    };
    const peso = (n) => '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const dur = (min) => { const h = Math.floor(min / 60), m = min % 60; return (h ? h + ' hr' : '') + (h && m ? ' ' : '') + (m ? m + ' min' : ''); };

    // Hourly rows for the grid (display only; bookings can start/end at any minute)
    const rows = [];
    for (let m = cfg.openMin; m < cfg.closeMin; m += 60) rows.push(m);

    let booked = {};       // courtId -> [[startMin, endMin], ...] sorted
    let inUse = {};        // courtId -> "HH:MM" end time if currently occupied today
    let isToday = false;
    let earliest = cfg.openMin; // earliest bookable minute (later if viewing today)
    let closedDay = false; // date already over

    fStart.min = toTime(cfg.openMin);
    if (cfg.closeMin < 1440) fEnd.max = toTime(cfg.closeMin);

    // ---------- Helpers ----------
    const list = (cid) => booked[cid] || [];
    const conflicts = (cid, s, e) => list(cid).filter(([bs, be]) => bs < e && be > s);
    const isBlocked = (cid, minute) => minute < earliest || closedDay || list(cid).some(([s, e]) => minute >= s && minute < e);
    const nextBookingStart = (cid, t) => list(cid).filter(([s]) => s > t).reduce((a, [s]) => Math.min(a, s), cfg.closeMin);
    const prevBookingEnd = (cid, t) => list(cid).filter(([, e]) => e <= t).reduce((a, [, e]) => Math.max(a, e), cfg.openMin);

    function readSel() {
        const court = Number(fCourt.value) || null;
        const start = toMin(fStart.value);
        let end = toMin(fEnd.value);
        if (end === 0 && start > 0) end = 1440; // 12:00 AM end = midnight
        return { court, start, end };
    }

    function writeSel(court, start, end) {
        fCourt.value = court;
        fStart.value = toTime(start);
        fEnd.value = toTime(end);
        refresh();
    }

    function validate(sel) {
        if (!sel.court || sel.start === null || sel.end === null) return { ok: false, empty: true };
        if (closedDay) return { ok: false, msg: 'This date has already passed.' };
        if (sel.end <= sel.start) return { ok: false, msg: 'End time must be later than start time.' };
        if (sel.start < cfg.openMin || sel.end > cfg.closeMin) {
            return { ok: false, msg: 'Courts are open ' + nice(cfg.openMin) + ' – ' + nice(cfg.closeMin) + ' only.' };
        }
        if (sel.start < earliest) return { ok: false, msg: 'That start time has already passed. Earliest available start is ' + nice(earliest) + '.' };
        if (sel.end - sel.start < cfg.minMin) return { ok: false, msg: 'Minimum booking is ' + dur(cfg.minMin) + '.' };
        if (cfg.maxMin > 0 && sel.end - sel.start > cfg.maxMin) return { ok: false, msg: 'Maximum booking is ' + dur(cfg.maxMin) + '.' };
        const c = conflicts(sel.court, sel.start, sel.end);
        if (c.length) {
            return { ok: false, msg: 'Already booked during: ' + c.map(([s, e]) => nice(s) + ' – ' + nice(e)).join(', ') + '. Please adjust your time.' };
        }
        return { ok: true };
    }

    // ---------- Grid clicks: quick-fill the court/time ----------
    function clickCell(cid, m) {
        const rowEnd = Math.min(m + 60, cfg.closeMin);
        let first = null;
        for (let t = m; t < rowEnd; t++) { if (!isBlocked(cid, t)) { first = t; break; } }
        if (first === null) return;

        const sel = readSel();
        if (sel.court === cid && validate(sel).ok) {
            if (m >= sel.end) {                      // clicked below: extend end
                let end = Math.min(rowEnd, nextBookingStart(cid, sel.start));
                if (cfg.maxMin > 0) end = Math.min(end, sel.start + cfg.maxMin);
                if (end > sel.end) return writeSel(cid, sel.start, end);
            } else if (rowEnd <= sel.start) {        // clicked above: extend start
                let start = Math.max(m, prevBookingEnd(cid, sel.start), earliest);
                if (cfg.maxMin > 0) start = Math.max(start, sel.end - cfg.maxMin);
                if (start < sel.start) return writeSel(cid, start, sel.end);
            }
        }
        // New selection inside this hour
        let end = Math.min(rowEnd, nextBookingStart(cid, first));
        if (end - first < cfg.minMin) end = Math.min(first + cfg.minMin, nextBookingStart(cid, first), cfg.closeMin);
        writeSel(cid, first, end);
    }

    // ---------- Rendering ----------
    function cellInfo(cid, m) {
        const rowEnd = Math.min(m + 60, cfg.closeMin);
        let free = 0, firstFree = null;
        for (let t = m; t < rowEnd; t++) {
            if (!isBlocked(cid, t)) { free++; if (firstFree === null) firstFree = t; }
        }
        const parts = conflicts(cid, m, rowEnd).map(([s, e]) => [Math.max(s, m), Math.min(e, rowEnd)]);
        return { free, total: rowEnd - m, firstFree, parts, rowEnd };
    }

    function renderGrid(sel, valid) {
        let html = '<thead><tr><th class="time-col">Time</th>';
        cfg.courts.forEach((c) => {
            let statusHtml = '';
            if (isToday) {
                statusHtml = inUse[c.id]
                    ? '<span class="court-live busy">In use until ' + nice(toMin(inUse[c.id])) + '</span>'
                    : '<span class="court-live free">Available now</span>';
            }
            html += '<th style="border-top:4px solid ' + esc(c.color) + '">' + esc(c.name) +
                '<small>' + esc(c.surface) + ' · ' + peso(c.price) + '/hr</small>' + statusHtml + '</th>';
        });
        html += '</tr></thead><tbody>';

        rows.forEach((m) => {
            html += '<tr><td class="time-col">' + niceSlot(m, Math.min(m + 60, cfg.closeMin)) + '</td>';
            cfg.courts.forEach((c) => {
                const info = cellInfo(c.id, m);
                let cls = 'slot', label;
                if (info.free === info.total) {
                    label = 'Open';
                } else if (info.free === 0) {
                    cls += info.parts.length ? ' booked' : ' past';
                    label = info.parts.length ? 'Booked' : '—';
                } else {
                    cls += ' partial';
                    label = info.parts.length
                        ? info.parts.map(([s, e]) => '<small>Booked ' + nice(s) + '–' + nice(e) + '</small>').join('')
                        : '<small>Open from ' + nice(info.firstFree) + '</small>';
                }
                // Highlight the customer's chosen time
                if (sel.court === c.id && sel.start !== null && sel.end > sel.start && sel.start < info.rowEnd && sel.end > m) {
                    cls += valid ? ' selected' : ' conflict';
                    const s = Math.max(sel.start, m), e = Math.min(sel.end, info.rowEnd);
                    label = (valid ? '✔ ' : '✖ ') + (s === m && e === info.rowEnd ? 'Selected' : '<small>' + nice(s) + '–' + nice(e) + '</small>');
                }
                html += '<td class="' + cls + '" data-court="' + c.id + '" data-m="' + m + '">' + label + '</td>';
            });
            html += '</tr>';
        });
        grid.innerHTML = html + '</tbody>';
        grid.querySelectorAll('td.slot').forEach((td) => {
            td.addEventListener('click', () => clickCell(Number(td.dataset.court), Number(td.dataset.m)));
        });
    }

    function renderSummary(sel, v) {
        submitBtn.disabled = !v.ok;
        const mCta = document.getElementById('mobileCta');
        if (v.empty) {
            const gcashAmt = document.getElementById('gcashAmt');
            if (gcashAmt) gcashAmt.textContent = 'Select time first';
            if (mCta) mCta.hidden = true;
            summary.className = 'summary empty';
            summary.innerHTML = 'Tap the grid or choose a court, start time and end time. Any time is allowed as long as the court is free.';
            return;
        }
        if (!v.ok) {
            if (mCta) mCta.hidden = true;
            summary.className = 'summary bad';
            summary.innerHTML = '✖ ' + esc(v.msg);
            return;
        }
        const court = cfg.courts.find((c) => c.id === sel.court);
        const mins = sel.end - sel.start;
        const total = Math.round(court.price * mins / 60 * 100) / 100;
        const gcashAmt = document.getElementById('gcashAmt');
        if (gcashAmt) gcashAmt.textContent = 'Pay ' + peso(total);
        if (mCta) {
            document.getElementById('mobileCtaTitle').textContent = court.name + ' · ' + peso(total);
            document.getElementById('mobileCtaSub').textContent = nice(sel.start) + ' – ' + nice(sel.end) + ' (' + dur(mins) + ')';
            mCta.hidden = false;
        }
        summary.className = 'summary';
        summary.innerHTML =
            '<div class="ok">✔ Available!</div>' +
            '<div><span>Court</span><strong>' + esc(court.name) + ' (' + esc(court.surface) + ')</strong></div>' +
            '<div><span>Time</span><strong>' + nice(sel.start) + ' – ' + nice(sel.end) + '</strong></div>' +
            '<div><span>' + peso(court.price) + '/hr × ' + dur(mins) + '</span><span>' + peso(total) + '</span></div>' +
            '<div class="total"><span>Total</span><span>' + peso(total) + '</span></div>';
    }

    function refresh() {
        const sel = readSel();
        const v = validate(sel);
        renderGrid(sel, v.ok);
        renderSummary(sel, v);
    }

    // ---------- Data ----------
    async function load() {
        try {
            const res = await fetch('api/availability.php?date=' + cfg.date, { cache: 'no-store' });
            const data = await res.json();
            booked = {};
            Object.entries(data.booked || {}).forEach(([cid, arr]) => {
                booked[cid] = arr.map(([s, e]) => [toMin(s), e === '00:00' ? 1440 : toMin(e)]).sort((a, b) => a[0] - b[0]);
            });
            inUse = data.in_use || {};
            const [nowDate, nowTime] = data.now.split(' ');
            isToday = nowDate === cfg.date;
            closedDay = nowDate > cfg.date;
            // Exact minute check: on-time (e.g. 10:00 AM at 10:00 AM) is allowed; 10:00 AM at 10:01 AM is blocked
            earliest = isToday ? Math.max(cfg.openMin, toMin(nowTime)) : cfg.openMin;
            fStart.min = toTime(Math.min(earliest, cfg.closeMin));
            document.getElementById('lastUpdated').textContent = 'Live · updated ' + new Date().toLocaleTimeString();
        } catch (e) {
            document.getElementById('lastUpdated').textContent = 'Could not refresh availability';
        }
        refresh();
    }

    // ---------- Wiring ----------
    [fCourt, fStart, fEnd].forEach((el) => { el.addEventListener('input', refresh); el.addEventListener('change', refresh); });

    document.querySelectorAll('#quickDur button').forEach((b) => {
        b.addEventListener('click', () => {
            const sel = readSel();
            if (sel.start === null) { fStart.focus(); return; }
            fEnd.value = toTime(Math.min(sel.start + Number(b.dataset.min), 1440));
            refresh();
        });
    });

    document.getElementById('bookingForm').addEventListener('submit', (ev) => {
        if (!validate(readSel()).ok) { ev.preventDefault(); refresh(); }
    });

    // Payment method toggle (GCash vs Cash)
    const gcashBox = document.getElementById('gcashBox');
    const fPayRef = document.getElementById('fPayRef');
    function syncPayMethod() {
        const method = document.querySelector('input[name="payment_method"]:checked')?.value || 'cash';
        const isGcash = method === 'gcash';
        if (gcashBox) gcashBox.style.display = isGcash ? 'block' : 'none';
        if (fPayRef) fPayRef.required = isGcash;
    }
    document.querySelectorAll('input[name="payment_method"]').forEach((r) => r.addEventListener('change', syncPayMethod));
    syncPayMethod();

    const copyBtn = document.getElementById('copyGcashBtn');
    if (copyBtn) {
        copyBtn.addEventListener('click', () => {
            const num = (document.getElementById('gcashNumText')?.textContent || '').replace(/\s+/g, '');
            navigator.clipboard?.writeText(num);
            copyBtn.textContent = 'Copied!';
            setTimeout(() => { copyBtn.textContent = 'Copy'; }, 1800);
        });
    }

    // Restore what the customer chose after a failed submit
    if (cfg.preselect) {
        fCourt.value = cfg.preselect.court || '';
        fStart.value = cfg.preselect.start || '';
        fEnd.value = cfg.preselect.end || '';
    }

    load();
    setInterval(load, 15000); // auto-refresh every 15s so expired bookings free up immediately
})();
