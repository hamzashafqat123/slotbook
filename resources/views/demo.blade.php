<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SlotBook - booking API demo</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter+Tight:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        :root { --cream:#f1eee8; --ink:#0b0b0b; --teal:#0e4f4a; --coral:#ff6f5e; --muted:#5d5a55; --line:#d9d4cb; --card:#fbfaf7; }
        * { box-sizing: border-box; }
        body { margin:0; background:var(--cream); color:var(--ink); font:15px/1.5 "Inter Tight", system-ui, sans-serif; }
        h1, h2, h3 { font-family:"Instrument Serif", Georgia, serif; font-weight:400; margin:0; }
        a { color:var(--teal); }
        .wrap { max-width:1180px; margin:0 auto; padding:32px 24px 64px; }
        header { display:flex; justify-content:space-between; align-items:flex-end; gap:24px; border-bottom:1px solid var(--line); padding-bottom:20px; margin-bottom:28px; flex-wrap:wrap; }
        header h1 { font-size:46px; line-height:1; }
        header h1 span { color:var(--coral); }
        header p { margin:8px 0 0; color:var(--muted); max-width:560px; }
        nav a { margin-left:18px; font-weight:500; text-decoration:none; border-bottom:1px solid currentColor; }
        .grid { display:grid; grid-template-columns: minmax(0, 1.65fr) minmax(300px, 1fr); gap:28px; }
        .grid > * { min-width:0; }
        @media (max-width: 900px) { .grid { grid-template-columns:1fr; } nav a:first-child { margin-left:0; } }
        .card { background:var(--card); border:1px solid var(--line); border-radius:14px; padding:24px; }
        .card + .card { margin-top:20px; }
        .eyebrow { font-size:12px; letter-spacing:.12em; text-transform:uppercase; color:var(--teal); font-weight:600; margin-bottom:6px; }
        .card h2 { font-size:30px; margin-bottom:4px; }
        .sub { color:var(--muted); margin:0 0 18px; font-size:14px; }
        .step { margin-top:22px; }
        .step-title { font-weight:600; margin-bottom:10px; display:flex; gap:10px; align-items:center; }
        .num { width:22px; height:22px; border-radius:50%; background:var(--teal); color:#fff; font-size:12px; display:inline-grid; place-items:center; }
        .services { display:grid; grid-template-columns:repeat(auto-fill, minmax(170px, 1fr)); gap:10px; }
        .service { text-align:left; border:1px solid var(--line); background:#fff; border-radius:10px; padding:12px 14px; cursor:pointer; font:inherit; color:inherit; }
        .service strong { display:block; font-weight:600; }
        .service small { color:var(--muted); }
        .service.on, .day.on, .slot.on { border-color:var(--teal); box-shadow: inset 0 0 0 1px var(--teal); }
        .service.on { background:#e8f0ee; }
        select, input { font:inherit; padding:9px 11px; border:1px solid var(--line); border-radius:8px; background:#fff; color:var(--ink); width:100%; }
        label { font-size:13px; color:var(--muted); display:block; margin-bottom:4px; }
        .row { display:flex; gap:12px; flex-wrap:wrap; }
        .row > div { flex:1 1 180px; }
        .days { display:flex; gap:8px; overflow-x:auto; padding-bottom:4px; }
        .day { flex:0 0 66px; border:1px solid var(--line); background:#fff; border-radius:10px; padding:8px 4px; text-align:center; cursor:pointer; font:inherit; color:inherit; }
        .day b { display:block; font-family:"Instrument Serif", serif; font-size:24px; font-weight:400; line-height:1.1; }
        .day small { display:block; font-size:11px; color:var(--muted); }
        .day:disabled { opacity:.42; cursor:not-allowed; background:transparent; }
        .slots { display:grid; grid-template-columns:repeat(auto-fill, minmax(78px, 1fr)); gap:8px; }
        .slot { border:1px solid var(--line); background:#fff; border-radius:8px; padding:8px 0; cursor:pointer; font:inherit; color:inherit; font-variant-numeric:tabular-nums; }
        .slot:hover, .service:hover, .day:not(:disabled):hover { border-color:var(--teal); }
        .slot.on { background:var(--teal); color:#fff; }
        .empty { color:var(--muted); font-style:italic; padding:6px 0; }
        .btn { background:var(--ink); color:var(--cream); border:0; border-radius:999px; padding:11px 22px; font:inherit; font-weight:600; cursor:pointer; }
        .btn:disabled { opacity:.5; cursor:progress; }
        .btn.ghost { background:transparent; color:var(--ink); border:1px solid var(--ink); }
        .btn.coral { background:var(--coral); color:var(--ink); }
        .msg { margin-top:14px; padding:12px 14px; border-radius:10px; font-size:14px; display:none; }
        .msg.err { display:block; background:#ffe6e2; border:1px solid #ffb9af; }
        .msg.ok { display:block; background:#e3efec; border:1px solid #b5d2cc; }
        .confirm h3 { font-size:28px; margin-bottom:6px; }
        .kv { display:grid; grid-template-columns:110px 1fr; gap:4px 12px; font-size:14px; margin:12px 0; }
        .kv dt { color:var(--muted); }
        .kv dd { margin:0; }
        code { font-family:ui-monospace, Consolas, monospace; font-size:12px; background:#efeae1; padding:2px 6px; border-radius:6px; word-break:break-all; }
        table { width:100%; border-collapse:collapse; font-size:14px; }
        td { padding:9px 4px; border-top:1px solid var(--line); vertical-align:top; }
        td.time { font-variant-numeric:tabular-nums; font-weight:600; width:54px; }
        td small { color:var(--muted); display:block; }
        .pill { font-size:11px; padding:2px 8px; border-radius:999px; border:1px solid currentColor; white-space:nowrap; }
        .pill.confirmed { color:var(--teal); }
        .pill.pending { color:#b4552b; }
        .pill.cancelled { color:var(--muted); text-decoration:line-through; }
        .facts { margin:0; padding-left:18px; color:var(--muted); font-size:14px; }
        .facts li + li { margin-top:6px; }
        .hidden { display:none !important; }
        .banner { border-left:4px solid var(--coral); }
        footer { margin-top:40px; color:var(--muted); font-size:13px; }
    </style>
</head>
<body>
<div class="wrap">
    <header>
        <div>
            <h1>SlotBook<span>.</span></h1>
            <p>A booking API for appointment-based businesses that can never double-book a slot. This page is a thin client over the public and admin API.</p>
        </div>
        <nav>
            <a href="/docs/api">API docs</a>
            <a href="/docs/api.json">OpenAPI JSON</a>
        </nav>
    </header>

    <div class="card banner hidden" id="manage">
        <div class="eyebrow">Manage booking</div>
        <h2 id="manage-title">Your booking</h2>
        <dl class="kv" id="manage-details"></dl>
        <button class="btn coral" id="manage-cancel">Cancel this booking</button>
        <div class="msg" id="manage-msg"></div>
    </div>

    <div class="grid">
        <main>
            <section class="card" id="booking-card">
                <div class="eyebrow">Public booking flow</div>
                <h2 id="biz-name">Loading...</h2>
                <p class="sub" id="biz-meta"></p>

                <div class="step">
                    <div class="step-title"><span class="num">1</span> Pick a service</div>
                    <div class="services" id="services"></div>
                </div>

                <div class="step">
                    <div class="step-title"><span class="num">2</span> Pick a day</div>
                    <div class="row" style="margin-bottom:12px">
                        <div id="staff-wrap">
                            <label for="staff">With</label>
                            <select id="staff"><option value="">Anyone available</option></select>
                        </div>
                    </div>
                    <div class="days" id="days"></div>
                </div>

                <div class="step">
                    <div class="step-title"><span class="num">3</span> Pick a time <small id="tz-note" style="color:var(--muted);font-weight:400"></small></div>
                    <div class="slots" id="slots"><div class="empty">Choose a service first.</div></div>
                </div>

                <form class="step" id="form" autocomplete="off">
                    <div class="step-title"><span class="num">4</span> Your details</div>
                    <div class="row">
                        <div><label for="name">Name</label><input id="name" required maxlength="120" value="Sam Taylor"></div>
                        <div><label for="email">Email</label><input id="email" type="email" required value="sam@example.com"></div>
                        <div><label for="phone">Phone (optional)</label><input id="phone" value="+44 7700 900456"></div>
                    </div>
                    <div style="margin-top:16px; display:flex; gap:12px; align-items:center; flex-wrap:wrap">
                        <button class="btn" id="book" type="submit" disabled>Book slot</button>
                        <span class="sub" style="margin:0" id="summary">No slot selected.</span>
                    </div>
                    <div class="msg" id="book-msg"></div>
                </form>
            </section>

            <section class="card confirm hidden" id="confirmation">
                <div class="eyebrow">Booked</div>
                <h3 id="conf-title">You're booked in.</h3>
                <dl class="kv" id="conf-details"></dl>
                <p class="sub">A confirmation email was queued (mail driver: log). Its "Manage or cancel" link opens this page with the token below.</p>
                <div class="row" style="gap:10px">
                    <a class="btn ghost" id="conf-manage" href="#" style="text-decoration:none">Open cancellation link</a>
                    <button class="btn" id="conf-again" type="button">Book another</button>
                </div>
            </section>
        </main>

        <aside>
            <section class="card">
                <div class="eyebrow">Admin (Sanctum token)</div>
                <h2>Bookings</h2>
                <p class="sub" id="admin-sub">Sign in as the salon admin to see the day's bookings.</p>

                <form id="login">
                    <div style="margin-bottom:10px"><label for="admin-email">Email</label><input id="admin-email" type="email" required value="{{ $demoMode ? config('slotbook.demo_admin_email') : '' }}"></div>
                    <div style="margin-bottom:14px"><label for="admin-password">Password</label><input id="admin-password" type="password" required value="{{ $demoMode ? config('slotbook.demo_admin_password') : '' }}"></div>
                    <button class="btn" type="submit">Get token</button>
                    @if ($demoMode)<p class="sub" style="margin-top:10px">Demo mode: the seeded admin is pre-filled.</p>@endif
                    <div class="msg" id="login-msg"></div>
                </form>

                <div id="admin" class="hidden">
                    <div class="row" style="align-items:flex-end; margin-bottom:6px">
                        <div><label for="admin-date">Day</label><input id="admin-date" type="date"></div>
                        <div style="flex:0 0 auto"><button class="btn ghost" id="logout" type="button">Sign out</button></div>
                    </div>
                    <table><tbody id="admin-rows"></tbody></table>
                </div>
            </section>

            <section class="card">
                <div class="eyebrow">Under the hood</div>
                <ul class="facts">
                    <li>Slots are computed in the salon's timezone, then returned in UTC.</li>
                    <li>Booking runs in a transaction with a row lock, an overlap re-check and a partial unique index. A lost race returns <b>409</b>.</li>
                    <li>Every submit sends an <code>Idempotency-Key</code>, so a retried request never books twice.</li>
                    <li>Errors are <code>application/problem+json</code>.</li>
                </ul>
            </section>
        </aside>
    </div>

    <footer>SlotBook by Hamza Shafqat &middot; <a href="https://hamza-shafqat.pages.dev">hamza-shafqat.pages.dev</a></footer>
</div>

<script>
(() => {
    const SLUG = @json($businessSlug);
    const API = '/api/v1';
    const $ = (id) => document.getElementById(id);
    const state = { business: null, service: null, staffId: '', date: null, slot: null, slotsByDate: {}, idemKey: null };

    function el(tag, attrs = {}, ...children) {
        const node = document.createElement(tag);
        for (const [k, v] of Object.entries(attrs)) {
            if (k === 'class') node.className = v;
            else if (k.startsWith('on')) node.addEventListener(k.slice(2), v);
            else if (v === true) node.setAttribute(k, '');
            else if (v !== false && v != null) node.setAttribute(k, v);
        }
        for (const c of children.flat()) node.append(c instanceof Node ? c : document.createTextNode(String(c)));
        return node;
    }

    async function api(path, options = {}) {
        const res = await fetch(API + path, { ...options, headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(options.headers || {}) } });
        const body = res.status === 204 ? null : await res.json().catch(() => null);
        if (!res.ok) {
            const detail = body?.errors ? Object.values(body.errors).flat().join(' ') : (body?.detail || res.statusText);
            const err = new Error(`${res.status} ${body?.title || 'Error'}: ${detail}`);
            err.status = res.status;
            throw err;
        }
        return body;
    }

    function show(id, text, kind) { const m = $(id); m.className = 'msg ' + kind; m.textContent = text; }
    function hide(id) { $(id).className = 'msg'; }
    const money = (cents, cur) => new Intl.NumberFormat('en-GB', { style: 'currency', currency: cur }).format(cents / 100);
    const tz = () => state.business.timezone;
    const localToday = () => new Intl.DateTimeFormat('en-CA', { timeZone: tz() }).format(new Date());
    const addDays = (ymd, n) => { const d = new Date(ymd + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
    const isoWeekday = (ymd) => ((new Date(ymd + 'T00:00:00Z').getUTCDay() + 6) % 7) + 1;
    const fmtLocal = (iso, opts) => new Intl.DateTimeFormat('en-GB', { timeZone: tz(), ...opts }).format(new Date(iso));

    // ---------- public booking flow ----------
    async function loadBusiness() {
        const { data } = await api(`/businesses/${SLUG}`);
        state.business = data;
        $('biz-name').textContent = data.name;
        const open = data.opening_hours.map(h => ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][h.weekday]).join(', ');
        $('biz-meta').textContent = `${data.timezone} · ${data.slot_length_minutes}-minute slots · ${data.buffer_minutes}-minute buffer · open ${open}`;
        $('tz-note').textContent = `(${data.timezone} time)`;

        $('services').replaceChildren(...data.services.map(s => el('button', {
            type: 'button', class: 'service', 'data-id': s.id, onclick: () => pickService(s),
        }, el('strong', {}, s.name), el('small', {}, `${s.duration_minutes} min · ${money(s.price_cents, data.currency)}`))));

        if (data.services.length) pickService(data.services[0]);
    }

    function pickService(service) {
        state.service = service;
        document.querySelectorAll('.service').forEach(b => b.classList.toggle('on', Number(b.dataset.id) === service.id));
        const staff = state.business.staff.filter(m => service.staff_member_ids.includes(m.id));
        $('staff-wrap').classList.toggle('hidden', staff.length === 0);
        $('staff').replaceChildren(el('option', { value: '' }, 'Anyone available'), ...staff.map(m => el('option', { value: m.id }, m.name)));
        state.staffId = '';
        loadAvailability();
    }

    async function loadAvailability() {
        state.slot = null;
        updateSummary();
        const from = localToday();
        const to = addDays(from, 13);
        $('slots').replaceChildren(el('div', { class: 'empty' }, 'Loading availability...'));
        const staffQ = state.staffId ? `&staff_member_id=${state.staffId}` : '';
        const res = await api(`/businesses/${SLUG}/availability?service_id=${state.service.id}&from=${from}&to=${to}${staffQ}`);
        state.slotsByDate = {};
        for (const slot of res.data) (state.slotsByDate[slot.local_date] ||= []).push(slot);

        const openDays = new Set(state.business.opening_hours.map(h => h.weekday));
        const days = [];
        for (let i = 0; i < 14; i++) {
            const ymd = addDays(from, i);
            const count = (state.slotsByDate[ymd] || []).length;
            const closed = !openDays.has(isoWeekday(ymd));
            const d = new Date(ymd + 'T12:00:00Z');
            days.push(el('button', { type: 'button', class: 'day', 'data-date': ymd, disabled: count === 0, onclick: () => pickDate(ymd) },
                el('small', {}, d.toLocaleDateString('en-GB', { weekday: 'short', timeZone: 'UTC' })),
                el('b', {}, d.getUTCDate()),
                el('small', {}, closed ? 'Closed' : (count ? `${count} free` : 'No slots'))));
        }
        $('days').replaceChildren(...days);
        const first = Object.keys(state.slotsByDate).sort()[0];
        if (state.date && state.slotsByDate[state.date]) pickDate(state.date); else if (first) pickDate(first); else $('slots').replaceChildren(el('div', { class: 'empty' }, 'No free slots in the next two weeks.'));
    }

    function pickDate(ymd) {
        state.date = ymd;
        state.slot = null;
        updateSummary();
        document.querySelectorAll('.day').forEach(b => b.classList.toggle('on', b.dataset.date === ymd));
        const slots = state.slotsByDate[ymd] || [];
        $('slots').replaceChildren(...(slots.length ? slots.map(s => el('button', {
            type: 'button', class: 'slot', 'data-start': s.start, onclick: () => pickSlot(s),
        }, s.local_time)) : [el('div', { class: 'empty' }, 'No free slots on this day.')]));
    }

    function pickSlot(slot) {
        state.slot = slot;
        state.idemKey = crypto.randomUUID(); // one key per intended booking; reused on retry
        document.querySelectorAll('.slot').forEach(b => b.classList.toggle('on', b.dataset.start === slot.start));
        updateSummary();
    }

    function updateSummary() {
        $('book').disabled = !state.slot;
        $('summary').textContent = state.slot
            ? `${state.service.name}, ${fmtLocal(state.slot.start, { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' })}`
            : 'No slot selected.';
        hide('book-msg');
    }

    $('staff').addEventListener('change', (e) => { state.staffId = e.target.value; loadAvailability(); });

    $('form').addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!state.slot) return;
        $('book').disabled = true;
        try {
            const payload = {
                service_id: state.service.id,
                start_at: state.slot.start,
                customer_name: $('name').value,
                customer_email: $('email').value,
                customer_phone: $('phone').value || null,
            };
            if (state.staffId) payload.staff_member_id = Number(state.staffId);
            const { data } = await api('/bookings', { method: 'POST', body: JSON.stringify(payload), headers: { 'Idempotency-Key': state.idemKey } });
            showConfirmation(data);
            refreshAdmin();
        } catch (err) {
            show('book-msg', err.message, 'err');
            if (err.status === 409) loadAvailability();
            $('book').disabled = false;
        }
    });

    function details(target, booking) {
        const rows = [
            ['Service', booking.service?.name],
            ['When', fmtLocal(booking.start_at, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' })],
            ['With', booking.staff_member?.name || 'Shared station'],
            ['Status', booking.status],
            ['UTC', booking.start_at],
        ];
        if (booking.cancellation_token) rows.push(['Cancel token', el('code', {}, booking.cancellation_token)]);
        $(target).replaceChildren(...rows.flatMap(([k, v]) => [el('dt', {}, k), el('dd', {}, v ?? '')]));
    }

    function showConfirmation(booking) {
        $('booking-card').classList.add('hidden');
        $('confirmation').classList.remove('hidden');
        $('conf-title').textContent = booking.status === 'pending' ? 'Request received.' : "You're booked in.";
        details('conf-details', booking);
        $('conf-manage').href = '/?cancel=' + encodeURIComponent(booking.cancellation_token);
    }

    $('conf-again').addEventListener('click', () => {
        $('confirmation').classList.add('hidden');
        $('booking-card').classList.remove('hidden');
        loadAvailability();
    });

    // ---------- cancellation link (?cancel=TOKEN) ----------
    async function loadManage(token) {
        $('manage').classList.remove('hidden');
        try {
            const { data } = await api(`/bookings/manage/${encodeURIComponent(token)}`);
            details('manage-details', data);
            $('manage-title').textContent = `${data.customer.name}'s booking`;
            $('manage-cancel').disabled = data.status === 'cancelled';
            $('manage-cancel').onclick = async () => {
                try {
                    const res = await api(`/bookings/manage/${encodeURIComponent(token)}/cancel`, { method: 'POST' });
                    details('manage-details', res.data);
                    $('manage-cancel').disabled = true;
                    show('manage-msg', 'Cancelled. The slot is free again.', 'ok');
                    loadAvailability();
                    refreshAdmin();
                } catch (err) { show('manage-msg', err.message, 'err'); }
            };
        } catch (err) {
            $('manage-cancel').classList.add('hidden');
            show('manage-msg', err.message, 'err');
        }
    }

    // ---------- admin ----------
    const tokenKey = 'slotbook.token';
    const authHeaders = () => ({ Authorization: 'Bearer ' + sessionStorage.getItem(tokenKey) });

    $('login').addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
            const res = await api('/auth/tokens', { method: 'POST', body: JSON.stringify({ email: $('admin-email').value, password: $('admin-password').value, device_name: 'demo-page' }) });
            sessionStorage.setItem(tokenKey, res.token);
            enterAdmin();
        } catch (err) { show('login-msg', err.message, 'err'); }
    });

    $('logout').addEventListener('click', async () => {
        try { await api('/auth/tokens/current', { method: 'DELETE', headers: authHeaders() }); } catch (_) {}
        sessionStorage.removeItem(tokenKey);
        $('admin').classList.add('hidden');
        $('login').classList.remove('hidden');
        $('admin-sub').textContent = 'Signed out. The token was revoked.';
    });

    $('admin-date').addEventListener('change', refreshAdmin);

    function enterAdmin() {
        $('login').classList.add('hidden');
        $('admin').classList.remove('hidden');
        if (!$('admin-date').value) $('admin-date').value = localToday();
        refreshAdmin();
    }

    async function refreshAdmin() {
        if (!sessionStorage.getItem(tokenKey) || !state.business) return;
        try {
            const res = await api(`/admin/bookings?date=${$('admin-date').value}`, { headers: authHeaders() });
            $('admin-sub').textContent = `${res.data.length} booking(s) on ${res.meta.date} (${res.meta.timezone}).`;
            $('admin-rows').replaceChildren(...(res.data.length ? res.data.map(b => el('tr', {},
                el('td', { class: 'time' }, fmtLocal(b.start_at, { hour: '2-digit', minute: '2-digit' })),
                el('td', {}, b.customer.name, el('small', {}, `${b.service.name}${b.staff_member ? ' · ' + b.staff_member.name : ''}`)),
                el('td', { style: 'text-align:right' }, el('span', { class: 'pill ' + b.status }, b.status)),
            )) : [el('tr', {}, el('td', { class: 'empty' }, 'Nothing booked.'))]));
        } catch (err) {
            if (err.status === 401) { sessionStorage.removeItem(tokenKey); $('admin').classList.add('hidden'); $('login').classList.remove('hidden'); }
            $('admin-sub').textContent = err.message;
        }
    }

    // ---------- boot ----------
    loadBusiness().then(() => {
        const token = new URLSearchParams(location.search).get('cancel');
        if (token) loadManage(token);
        if (sessionStorage.getItem(tokenKey)) enterAdmin();
    }).catch(err => {
        $('biz-name').textContent = 'Demo business not found';
        $('biz-meta').textContent = `${err.message}. Run "php artisan migrate:fresh --seed" first.`;
    });
})();
</script>
</body>
</html>
