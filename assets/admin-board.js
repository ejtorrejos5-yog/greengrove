// Greengrove Pickleball - admin minute-accurate daily court timeline
(function () {
    const cfg = window.ADMIN;
    const board = document.getElementById('board');
    const rowsEl = document.getElementById('rows');
    const miniCal = document.getElementById('miniCal');
    const datePick = document.getElementById('datePick');
    const showCancelled = document.getElementById('showCancelled');
    const modalBg = document.getElementById('modalBg');

    const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July',
        'August', 'September', 'October', 'November', 'December'];
    const HOUR_PX = 56; // pixels per hour (matches .tl-hour-lbl height in style.css)

    const fmt = (d) => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    const parse = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
    const toMin = (t) => { const [h, m] = t.split(':').map(Number); return h * 60 + m; };
    const nice = (m) => { const h = Math.floor(m / 60) % 24; return ((h % 12) || 12) + ':' + String(m % 60).padStart(2, '0') + ' ' + (h < 12 ? 'AM' : 'PM'); };
    const niceSlot = (s, e) => {
        const hs = Math.floor(s / 60) % 24, he = Math.floor(e / 60) % 24;
        const ps = hs < 12 ? 'AM' : 'PM', pe = he < 12 ? 'AM' : 'PM';
        const a = (hs % 12) || 12, b = (he % 12) || 12;
        return ps === pe ? a + ' – ' + b + ' ' + ps : a + ' ' + ps + ' – ' + b + ' ' + pe;
    };
    const niceT = (t) => nice(toMin(t));
    const niceDate = (s) => parse(s).toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
    const peso = (n) => '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const badge = (s) => '<span class="badge badge-' + esc(s) + '">' + esc(s.charAt(0).toUpperCase() + s.slice(1)) + '</span>';
    const payBadge = (s) => {
        const lbl = { unpaid: 'Unpaid', for_verification: 'Verify GCash', paid: 'Paid' }[s] || s;
        return '<span class="badge badge-pay-' + esc(s || 'unpaid') + '">' + esc(lbl) + '</span>';
    };

    const hours = [];
    for (let m = cfg.openMin; m < cfg.closeMin; m += 60) hours.push(m);
    const totalPx = ((cfg.closeMin - cfg.openMin) / 60) * HOUR_PX;

    let date = cfg.today;
    let calMonth = parse(cfg.today); calMonth.setDate(1);
    let reservations = [];
    let monthCounts = {};
    let nowStr = '';

    // ---------- Data ----------
    async function loadDay() {
        try {
            const res = await fetch('api_day.php?date=' + date, { cache: 'no-store' });
            if (res.status === 401) { location.href = 'login.php'; return; }
            const data = await res.json();
            reservations = data.reservations || [];
            nowStr = data.now || '';
            document.getElementById('lastUpdated').textContent = 'Updated ' + new Date().toLocaleTimeString();
        } catch (e) {
            document.getElementById('lastUpdated').textContent = 'Refresh failed';
        }
        renderBoard();
        renderList();
    }

    async function loadMonth() {
        const first = new Date(calMonth.getFullYear(), calMonth.getMonth(), 1);
        const start = new Date(first); start.setDate(1 - first.getDay());
        const end = new Date(start); end.setDate(start.getDate() + 41);
        try {
            const res = await fetch('api_month.php?from=' + fmt(start) + '&to=' + fmt(end), { cache: 'no-store' });
            monthCounts = (await res.json()).days || {};
        } catch (e) { monthCounts = {}; }
        renderMiniCal();
    }

    function goTo(d) {
        date = d;
        const dd = parse(d);
        if (dd.getMonth() !== calMonth.getMonth() || dd.getFullYear() !== calMonth.getFullYear()) {
            calMonth = new Date(dd.getFullYear(), dd.getMonth(), 1);
            loadMonth();
        } else {
            renderMiniCal();
        }
        loadDay();
    }

    // ---------- Minute-accurate timeline ----------
    function renderBoard() {
        document.getElementById('dayTitle').textContent = niceDate(date);
        datePick.value = date;

        const cols = '106px repeat(' + cfg.courts.length + ', minmax(145px, 1fr))';
        const active = reservations.filter((r) => r.status !== 'cancelled');
        const [nowDate, nowTime] = nowStr.split(' ');
        const nowMin = nowDate === date ? toMin(nowTime) : -1;

        let html = '<div class="tl-head" style="grid-template-columns:' + cols + '"><div>Time</div>';
        cfg.courts.forEach((c) => {
            html += '<div style="border-top:4px solid ' + esc(c.color) + '">' + esc(c.name) + '<small>' + esc(c.surface) + '</small></div>';
        });
        html += '</div><div class="tl-body" style="grid-template-columns:' + cols + '">';

        // Time rail
        html += '<div class="tl-times">';
        hours.forEach((m) => { html += '<div class="tl-hour-lbl">' + niceSlot(m, Math.min(m + 60, cfg.closeMin)) + '</div>'; });
        html += '</div>';

        // Court columns
        cfg.courts.forEach((c) => {
            html += '<div class="tl-col" style="height:' + totalPx + 'px">';
            active.filter((r) => Number(r.court_id) === c.id).forEach((r) => {
                const s = Math.max(toMin(r.start_time), cfg.openMin);
                const endRaw = r.end_time === '00:00' ? 1440 : toMin(r.end_time);
                const e = Math.min(endRaw, cfg.closeMin);
                if (e <= s) return;
                const top = ((s - cfg.openMin) / 60) * HOUR_PX;
                const height = Math.max(24, ((e - s) / 60) * HOUR_PX - 3);
                const compact = height < 44;
                const pay = r.payment_status || 'unpaid';
                let tag = '';
                let stateCls = '';
                if (r.status === 'completed') { tag = 'DONE'; stateCls = 'st-done'; }
                else if (pay === 'paid') { tag = '\u2713 PAID'; stateCls = 'st-paid'; }
                else if (r.status === 'confirmed') { tag = 'CONFIRMED'; stateCls = 'st-confirmed'; }
                else if (pay === 'for_verification') { tag = 'VERIFY GCASH'; stateCls = 'st-verify'; }
                else { tag = 'PENDING'; stateCls = 'st-pending'; }
                html += '<div class="tl-ev ' + esc(r.status) + ' ' + stateCls + '" data-tag="' + esc(tag) + '" data-id="' + r.id + '" style="top:' + top + 'px;height:' + height + 'px;background-color:' + esc(r.color) + '" title="' + esc(r.player_name + ' · ' + niceT(r.start_time) + ' – ' + niceT(r.end_time)) + '">' +
                    '<strong>' + esc(r.player_name) + (compact ? ' · ' + niceT(r.start_time) : '') + '</strong>' +
                    (compact ? '' : niceT(r.start_time) + ' – ' + niceT(r.end_time) + '<br>' + esc(r.status)) +
                    '</div>';
            });
            html += '</div>';
        });

        // Current time red line across all court columns
        if (nowMin >= cfg.openMin && nowMin <= cfg.closeMin) {
            const top = ((nowMin - cfg.openMin) / 60) * HOUR_PX;
            html += '<div class="tl-now" style="top:' + top + 'px;left:106px"></div>';
        }

        html += '</div>';
        board.innerHTML = html;

        board.querySelectorAll('.tl-ev').forEach((el) => {
            el.addEventListener('click', () => openModal(reservations.find((r) => String(r.id) === el.dataset.id)));
        });
    }

    // ---------- List ----------
    function renderList() {
        const list = reservations.filter((r) => showCancelled.checked || r.status !== 'cancelled');
        document.getElementById('listTitle').textContent = 'Reservations · ' + niceDate(date) + ' (' + list.length + ')';
        if (!list.length) {
            rowsEl.innerHTML = '<tr class="empty-row"><td colspan="8" style="text-align:center;color:var(--text-muted);padding:24px">No reservations for this day.</td></tr>';
            return;
        }
        rowsEl.innerHTML = '';
        list.forEach((r) => {
            const method = r.payment_method === 'gcash' ? 'GCash' : 'Cash';
            const tr = document.createElement('tr');
            tr.innerHTML =
                '<td data-label="Time" style="white-space:nowrap;font-weight:600">' + niceT(r.start_time) + ' – ' + niceT(r.end_time) + '</td>' +
                '<td data-label="Court"><i style="display:inline-block;width:10px;height:10px;border-radius:3px;background:' + esc(r.color) + ';margin-right:4px"></i>' + esc(r.court_name) + '</td>' +
                '<td data-label="Player"><span><strong>' + esc(r.player_name) + '</strong><br><small style="color:var(--text-muted)">' + esc(r.phone) + '</small></span></td>' +
                '<td data-label="Total" class="num" style="font-weight:600">' + peso(r.total) + '</td>' +
                '<td data-label="Payment"><span><small style="font-weight:600">' + method + '</small> ' + payBadge(r.payment_status) + '</span></td>' +
                '<td data-label="Status">' + badge(r.status) + '</td>' +
                '<td data-label="Ref"><small style="color:var(--text-muted)">' + esc(r.reference) + '</small></td>' +
                '<td class="td-act"><button class="btn btn-outline btn-sm">Manage</button></td>';
            tr.querySelector('button').onclick = () => openModal(r);
            rowsEl.appendChild(tr);
        });
    }

    // ---------- Mini month calendar ----------
    function renderMiniCal() {
        const first = new Date(calMonth.getFullYear(), calMonth.getMonth(), 1);
        const start = new Date(first); start.setDate(1 - first.getDay());

        let html = '<div class="head"><button class="btn btn-outline btn-sm" data-nav="-1">‹</button>' +
            '<strong>' + MONTHS[calMonth.getMonth()] + ' ' + calMonth.getFullYear() + '</strong>' +
            '<button class="btn btn-outline btn-sm" data-nav="1">›</button></div><div class="grid">';
        ['S', 'M', 'T', 'W', 'T', 'F', 'S'].forEach((d) => { html += '<div class="dow">' + d + '</div>'; });

        for (let i = 0; i < 42; i++) {
            const d = new Date(start); d.setDate(start.getDate() + i);
            const ds = fmt(d);
            const info = monthCounts[ds];
            let cls = 'd';
            if (d.getMonth() !== calMonth.getMonth()) cls += ' other';
            if (ds === cfg.today) cls += ' today';
            if (ds === date) cls += ' sel';
            html += '<div class="' + cls + '" data-date="' + ds + '" title="' + (info ? info.total + ' booking(s), ' + info.pending + ' pending' : 'No bookings') + '">' +
                d.getDate() +
                '<span class="cnt">' + (info ? info.total : '') + '</span>' +
                (info && info.pending ? '<span class="dot"></span>' : '') + '</div>';
        }
        html += '</div><p style="font-size:.76rem;color:var(--text-muted);margin:12px 0 0">Number = bookings that day · <span style="color:var(--amber-600)">●</span> = has pending</p>';
        miniCal.innerHTML = html;

        miniCal.querySelectorAll('[data-nav]').forEach((b) => {
            b.onclick = () => { calMonth.setMonth(calMonth.getMonth() + Number(b.dataset.nav)); loadMonth(); };
        });
        miniCal.querySelectorAll('[data-date]').forEach((el) => { el.onclick = () => goTo(el.dataset.date); });
    }

    // ---------- Modal / actions ----------
    function openModal(r) {
        if (!r) return;
        document.getElementById('mTitle').innerHTML = '<span>' + esc(r.reference) + '</span>' + badge(r.status);
        document.getElementById('mError').innerHTML = '';
        document.getElementById('mBody').innerHTML = [
            ['Player', esc(r.player_name)],
            ['Email', '<a href="mailto:' + esc(r.email) + '">' + esc(r.email) + '</a>'],
            ['Phone', '<a href="tel:' + esc(r.phone) + '">' + esc(r.phone) + '</a>'],
            ['Court', esc(r.court_name)],
            ['Date', esc(niceDate(r.play_date))],
            ['Time', niceT(r.start_time) + ' – ' + niceT(r.end_time)],
            ['Total', peso(r.total)],
            ['Payment', (r.payment_method === 'gcash' ? 'GCash' : 'Cash at Court') + ' ' + payBadge(r.payment_status)],
            ...(r.payment_ref ? [['GCash Ref', '<strong>' + esc(r.payment_ref) + '</strong>']] : []),
            ...(r.payment_proof ? [['Receipt', '<a href="../uploads/receipts/' + esc(r.payment_proof) + '" target="_blank"><img class="receipt-thumb" src="../uploads/receipts/' + esc(r.payment_proof) + '" alt="GCash Receipt"></a>']] : []),
            ['Notes', r.notes ? esc(r.notes) : '<span style="color:var(--slate-400)">None</span>'],
            ['Booked on', esc(r.created_at)],
        ].map(([k, v]) => '<dt>' + k + '</dt><dd>' + v + '</dd>').join('');

        const actions = {
            pending: [['Confirm Booking', 'confirmed', 'btn btn-blue'], ['Cancel', 'cancelled', 'btn btn-red']],
            confirmed: [['Mark Completed', 'completed', 'btn btn-slate'], ['Cancel', 'cancelled', 'btn btn-red']],
            completed: [['Reopen as Confirmed', 'confirmed', 'btn btn-outline']],
            cancelled: [['Reopen as Pending', 'pending', 'btn btn-outline']],
        }[r.status] || [];

        const box = document.getElementById('mActions');
        box.innerHTML = '';
        if (r.payment_status !== 'paid' && r.status !== 'cancelled') {
            const pBtn = document.createElement('button');
            pBtn.className = 'btn btn-paid';
            pBtn.textContent = r.payment_method === 'gcash' ? 'Verify & Mark Paid' : 'Mark Paid';
            pBtn.onclick = () => updateReservation(r, { payment_status: 'paid', ...(r.status === 'pending' ? { status: 'confirmed' } : {}) }, pBtn);
            box.appendChild(pBtn);
        }
        actions.forEach(([label, status, cls]) => {
            const btn = document.createElement('button');
            btn.className = cls;
            btn.textContent = label;
            btn.onclick = () => updateReservation(r, { status }, btn);
            box.appendChild(btn);
        });
        const close = document.createElement('button');
        close.className = 'btn btn-outline';
        close.textContent = 'Close';
        close.onclick = closeModal;
        box.appendChild(close);

        modalBg.classList.add('open');
    }

    function closeModal() { modalBg.classList.remove('open'); }

    async function updateReservation(r, fields, btn) {
        if (fields.status === 'cancelled' && !confirm('Cancel ' + r.reference + '? The court time will become available again.')) return;
        btn.disabled = true;
        try {
            const res = await fetch('update_status.php', {
                method: 'POST',
                body: new URLSearchParams({ id: r.id, csrf: cfg.csrf, ...fields }),
            });
            const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'Update failed');
            closeModal();
            loadDay();
            loadMonth();
        } catch (e) {
            document.getElementById('mError').innerHTML = '<div class="alert alert-error">' + esc(e.message) + '</div>';
            btn.disabled = false;
        }
    }

    // ---------- Wiring ----------
    const shift = (n) => { const d = parse(date); d.setDate(d.getDate() + n); goTo(fmt(d)); };
    document.getElementById('prevBtn').onclick = () => shift(-1);
    document.getElementById('nextBtn').onclick = () => shift(1);
    document.getElementById('todayBtn').onclick = () => goTo(cfg.today);
    datePick.onchange = () => { if (datePick.value) goTo(datePick.value); };
    showCancelled.onchange = renderList;
    modalBg.addEventListener('click', (e) => { if (e.target === modalBg) closeModal(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeModal(); });

    setInterval(() => {
        if (!modalBg.classList.contains('open')) { loadDay(); loadMonth(); }
    }, 20000);

    loadMonth();
    loadDay();
})();
