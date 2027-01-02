{{--
    The photo screen for the hall (PhotoScreenController): the photos of the event's gallery float up, each in its
    own shape as a solid block; a new one is big for some seconds first. The colours, the event's head, the party
    poppers and an app's own look are the event module's (event::screen.base, tools and look), as on its other screen.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $theme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $event->title }}</title>
    <link rel="icon" href="{{ \Iquesters\UserInterface\Support\Assets::faviconUrl() }}">
    <style>
        @include('event::screen.base')
        /* The event small at the left, how to post at the right, all the rest for the photos. */
        .screen { grid-template: "about howto" auto "stage stage" minmax(0, 1fr) "foot foot" auto / minmax(0, 1fr) auto; gap: calc(var(--u) * 1.2) calc(var(--u) * 3); padding-top: calc(var(--u) * 1.5); }
        .about { gap: calc(var(--u) * 1.1); }
        .cover { width: calc(var(--u) * 7.6); border-radius: calc(var(--u) * .7); box-shadow: 0 0 0 calc(var(--u) * .12) rgba(255, 255, 255, .28), 0 calc(var(--u) * .4) calc(var(--u) * 1.2) rgba(0, 0, 0, .28); }
        h1 { font-size: calc(var(--u) * 1.75); }
        .when { margin-top: calc(var(--u) * .3); font-size: calc(var(--u) * .98); font-weight: 500; color: var(--muted); }
        .howto { grid-area: howto; justify-self: end; display: flex; align-items: center; gap: calc(var(--u) * .9); max-width: calc(var(--u) * 42); font-size: calc(var(--u) * 1.15); line-height: 1.4; font-weight: 500; text-wrap: balance; overflow-wrap: anywhere; }
        .howto[hidden] { display: none; }
        .howto svg { flex: none; width: calc(var(--u) * 2.4); height: calc(var(--u) * 2.4); }
        .howto b { font-weight: 700; }
        .stage { margin: 0; }
        .flow { position: absolute; inset: 0 calc(var(--u) * -3.6); margin: 0; transition: opacity .6s ease; }
        .flow.behind { opacity: .28; }
        .flow.away { opacity: 0; }
        .space { inset: 0 3vw; }
        .empty { position: absolute; inset: 0; display: grid; place-items: center; text-align: center; }
        .empty[hidden] { display: none; }
        /* One photo in its own shape, and its name, likes and comments at the foot, as on the event's page. */
        .card { position: absolute; top: 0; will-change: transform; transform-style: preserve-3d; transition: opacity .6s ease; }
        .card.gone { opacity: 0; }
        .block { position: relative; padding: calc(var(--u) * .45); border-radius: calc(var(--u) * 1.2); background: linear-gradient(165deg, var(--card-light), transparent 46%) var(--front); box-shadow: var(--solid); }
        .pic { position: relative; display: block; overflow: hidden; border-radius: calc(var(--u) * .85); }
        .pic img { display: block; width: 100%; height: 100%; object-fit: cover; }
        .kind { position: absolute; top: calc(var(--u) * .7); right: calc(var(--u) * .7); width: calc(var(--u) * 1.4); height: calc(var(--u) * 1.4); color: #fff; filter: drop-shadow(0 1px 3px rgba(0, 0, 0, .6)); }
        .strip { position: absolute; inset: auto 0 0; display: flex; align-items: flex-end; gap: calc(var(--u) * .6); padding: calc(var(--u) * 2.6) calc(var(--u) * .9) calc(var(--u) * .65); background: linear-gradient(transparent, rgba(0, 0, 0, .42) 45%, rgba(0, 0, 0, .8)); color: #fff; }
        .by { flex: 1; min-width: 0; }
        .name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: calc(var(--u) * 1); font-weight: 600; }
        .nums { display: flex; gap: calc(var(--u) * .8); margin-top: calc(var(--u) * .2); font-size: calc(var(--u) * .9); font-weight: 600; }
        .nums span { display: flex; align-items: center; gap: calc(var(--u) * .28); }
        .nums svg { flex: none; width: 1.1em; height: 1.1em; }
        .strip .logo { flex: none; width: calc(var(--u) * 1.3); height: calc(var(--u) * 1.3); }
        /* A new photo, big in the middle. */
        .spot { position: absolute; inset: 0; z-index: 2; display: grid; place-items: center; perspective: 90vw; pointer-events: none; }
        .spot .card { position: relative; }
        .spot .name { font-size: calc(var(--u) * 1.5); }
        .spot .nums { font-size: calc(var(--u) * 1.25); }
        .spot .logo { width: calc(var(--u) * 2); height: calc(var(--u) * 2); }
        footer { min-height: calc(var(--u) * 1.5); }
        /* A screen that stands upright. */
        @media (orientation: portrait) {
            .screen { gap: calc(var(--u) * 1.4) calc(var(--u) * 1.8); padding: calc(var(--u) * 2) calc(var(--u) * 3) calc(var(--u) * 1.3); }
            .about { gap: calc(var(--u) * .9); }
            .cover { width: calc(var(--u) * 7.2); }
            h1 { font-size: calc(var(--u) * 1.5); }
            .when { font-size: calc(var(--u) * .9); }
            .howto { gap: calc(var(--u) * .7); max-width: calc(var(--u) * 20.4); font-size: calc(var(--u) * .92); }
            .flow { inset: 0 calc(var(--u) * -3); }
            .space { inset: 0 calc(var(--u) * 2.4); }
        }
    </style>
</head>
<body>
<div class="screen">
    @include('event::screen.look')
    <div class="party" id="party" aria-hidden="true"></div>
    <header class="about">
        @if ($event->coverUrl())
            <img class="cover" src="{{ $event->coverUrl() }}" alt="">
        @endif
        <div>
            <h1>{{ $event->title }}</h1>
            <div class="when">{{ implode(' · ', array_filter([$event->localStart()->format(\Iquesters\Foundation\Support\LocalTime::style('long')), $event->organisation?->name])) }}</div>
        </div>
    </header>
    <div class="howto" id="howto" hidden>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><path d="M17.5 6.5h.01"/></svg>
        <span id="howto-text"></span>
    </div>
    <main class="stage">
        <div class="flow" id="flow"><div class="space" id="space"></div></div>
        <div class="empty" id="empty" hidden>Welcome!</div>
    </main>
    <div class="spot" id="spot"></div>
    <footer><span id="status"></span></footer>
</div>
<script>
(() => {
    // Asks for what's new every 15 seconds and changes only that. A failed ask keeps the photos showing.
    const DATA_URL = @json($dataUrl), LIMIT = @json(\Iquesters\SocialEngagement\Support\PublicGallery::ON_SCREEN);
    @include('event::screen.tools')

    const ICONS = {
        heart: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>',
        comment: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/></svg>',
        instagram: '<svg class="logo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="2" width="20" height="20" rx="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><path d="M17.5 6.5h.01"/></svg>',
        video: '<svg class="kind" viewBox="0 0 24 24" fill="currentColor"><path d="M6 3.5v17l14-8.5z"/></svg>',
        album: '<svg class="kind" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 22H4a2 2 0 0 1-2-2V6"/><path d="m22 13-1.296-1.296a2.41 2.41 0 0 0-3.408 0L11 18"/><circle cx="12" cy="8" r="2"/><rect width="16" height="16" x="6" y="2" rx="2"/></svg>',
    };
    // Places and heights are in --u, so they stay right when the window changes.
    const GAP = 1.7, SPEEDS = [1.3, 1, 1.45, 1.1, 1.25], BIG = 5200, FADE = 600;
    const flow = $('flow'), space = $('space'), most = () => tall.matches ? 3 : 5;
    const wait = (ms) => new Promise((done) => setTimeout(done, ms));
    // photos: those that float; queue: new ones that wait for their turn to be big; quiet: uids that are never big
    // (there from the start, or there before); asked: uid => the last time its picture was asked for.
    const quiet = new Set(), asked = new Map();
    // there: the next list is what there is already, nothing in it is new. laying: the columns are about to be made again.
    let photos = [], queue = [], asks = 0, answered = 0, there = true, begun = false, laying = false, columns = [], latest = new Map(), started = false, big = null, before = null, tone = 0;

    /** 950, 1.2K, 34K: as on the event's page. */
    const short = (n) => n < 1000 ? String(n) : (n < 10000 ? Math.floor(n / 100) / 10 : Math.floor(n / 1000)) + 'K';

    function numbers(box, p) {
        box.replaceChildren(...[['heart', p.likes], ['comment', p.comments]].filter(([, n]) => n != null).map(([icon, n]) => {
            const one = el('span');
            one.innerHTML = ICONS[icon];
            one.append(short(n));
            return one;
        }));
    }

    /** The block of one photo, "wide" in --u. */
    function block(p, wide) {
        const node = el('div', 'card tone-' + tone++ % 3), body = el('div', 'block'), pic = el('span', 'pic'), img = el('img'), strip = el('div', 'strip'), by = el('div', 'by'), nums = el('div', 'nums');
        node.style.width = `calc(var(--u) * ${wide})`;
        pic.style.aspectRatio = p.ratio;
        img.alt = '';
        img.referrerPolicy = 'no-referrer';
        img.src = p.media_url;
        if (p.username) by.append(el('div', 'name', '@' + p.username));
        numbers(nums, p);
        by.append(nums);
        strip.append(by);
        strip.insertAdjacentHTML('beforeend', ICONS.instagram);
        pic.append(img, strip);
        if (ICONS[p.type]) pic.insertAdjacentHTML('beforeend', ICONS[p.type]);
        body.append(pic);
        node.append(body);
        return { node, nums };
    }

    const room = () => flow.clientHeight / unit();
    const height = (column) => column.reduce((sum, c) => sum + c.h + GAP, -GAP);
    /** The space between the photos of a column: more with few of them, so they go round without a hole. */
    const between = (column) => Math.max(GAP, (room() + 2 + Math.max(...column.map((c) => c.h)) - column.reduce((sum, c) => sum + c.h, 0)) / column.length);

    /** Into the shortest column: one after the other, or (next) as the next one to come in from below. */
    function put(p, next = false) {
        const count = columns.length, i = columns.reduce((low, c, k) => (height(c) < height(columns[low]) ? k : low), 0), column = columns[i], few = photos.length <= count;
        const place = space.clientWidth / unit() / count, wide = Math.min(place * (.86 + Math.random() * .07), few ? room() * .76 * p.ratio : Infinity);
        const { node, nums } = block(p, wide), turn = (count > 1 ? 2 * i / (count - 1) - 1 : 0) * 9 + (Math.random() - .5) * 6;
        node.style.left = `calc(var(--u) * ${i * place + (place - wide) * (few ? .5 : Math.random())})`;
        node.style.setProperty('--lean', (-turn / 9).toFixed(2));
        // Until move() has put it in its place.
        node.style.visibility = 'hidden';
        space.append(node);
        const c = { uid: p.uid, node, nums, h: node.offsetHeight / unit(), y: 0, turn, tilt: (Math.random() - .5) * 3, near: Math.random() * 2, beat: Math.random() * 6 };
        if (!next) {
            const last = column[column.length - 1];
            c.y = last ? last.y + last.h + GAP : (i % 2) * 2.4;
            return column.push(c);
        }
        const at = column.findIndex((x) => x.y >= room()), here = at < 0 ? column.length : at, above = column[here - 1];
        c.y = Math.max(room() + .5, above ? above.y + above.h + GAP : 0);
        column.splice(here, 0, c);
        for (let k = here + 1; k < column.length; k++) column[k].y = Math.max(column[k].y, column[k - 1].y + column[k - 1].h + GAP);
    }

    /** The words on an empty screen. */
    const greet = () => { $('empty').hidden = !started || photos.length > 0 || big !== null; };

    /** All of them in their columns: at the start, with few photos, and when the screen was turned. */
    function lay() {
        space.replaceChildren();
        columns = Array.from({ length: Math.min(most(), photos.length) }, () => []);
        photos.forEach((p) => put(p));
        columns.forEach((column) => column.forEach((c, i) => { if (i) c.y = column[i - 1].y + column[i - 1].h + between(column); }));
        greet();
    }
    /** The same, out of sight. */
    async function layAgain() {
        if (laying) return;
        laying = true;
        flow.classList.add('away');
        await wait(FADE);
        laying = false;
        lay();
        flow.classList.remove('away');
    }

    function move(now) {
        requestAnimationFrame(move);
        // 30 times a second is smooth at this speed, and light enough to run all day.
        if (before !== null && now - before < 30) return;
        const passed = Math.min(.1, (now - (before ?? now)) / 1000), u = unit(), high = room(), all = columns.some((column) => height(column) > high * .8);
        before = now;
        columns.forEach((column, i) => {
            let y = Math.max(0, (high - height(column)) / 2);
            column.forEach((c) => {
                // All of them fit: they stay, and only breathe a little.
                if (all) c.y -= SPEEDS[i % SPEEDS.length] * passed;
                else { c.y += (y - c.y) * Math.min(1, passed * 2.5); y += c.h + GAP; }
            });
            while (all && column.length && column[0].y + column[0].h < -1.5) {
                const first = column.shift(), last = column[column.length - 1];
                first.y = Math.max(high + .5, last ? last.y + last.h + between([...column, first]) : 0);
                column.push(first);
            }
            column.forEach((c) => {
                // Waiting below or gone at the top: not drawn.
                const seen = c.y < high + 2 && c.y + c.h > -2;
                if (seen !== c.seen) { c.seen = seen; c.node.style.visibility = seen ? '' : 'hidden'; }
                if (!seen) return;
                const sway = Math.sin(now / 2100 + c.beat);
                c.node.style.transform = `translate3d(0, ${(c.y + (all ? 0 : sway * .35)) * u}px, ${c.near * u}px) rotateY(${c.turn + sway * 2}deg) rotateX(${5 + sway * 1.4}deg) rotateZ(${c.tilt}deg)`;
            });
        });
    }

    /** It floats with the others from now on. */
    function join(p) {
        photos.push(p);
        if (!started || laying) return;
        if (photos.length <= most() + 1) layAgain();
        else put(p, true);
    }

    /** A new photo: big in the middle with the party poppers, then it joins the others. */
    async function arrive(p) {
        big = p.uid;
        greet();
        const { node } = block(p, Math.min(innerWidth / unit() * .62, innerHeight / unit() * .6 * p.ratio)), rest = 'rotateY(-5deg) rotateX(5deg)';
        node.style.setProperty('--lean', '.5');
        $('spot').replaceChildren(node);
        flow.classList.add('behind');
        party();
        node.animate([{ transform: 'translateY(60vh) scale(.3) rotateZ(-14deg)', opacity: 0 }, { transform: 'scale(1.06) rotateY(-6deg) rotateX(5deg)', opacity: 1, offset: .7 }, { transform: rest, opacity: 1 }], { duration: 900, easing: 'cubic-bezier(.2, .8, .3, 1)', fill: 'forwards' });
        await wait(BIG);
        node.animate([{ transform: rest, opacity: 1 }, { transform: 'translateY(38vh) scale(.28)', opacity: 0 }], { duration: 700, easing: 'ease-in', fill: 'forwards' }).onfinish = () => node.remove();
        flow.classList.remove('behind');
        if (latest.has(p.uid)) join(p);
        await wait(1500);
        big = null;
        greet();
        next();
    }
    function next() {
        if (!started || big || !queue.length) return;
        // Many at once: only the last three are big, one after the other.
        while (queue.length > 3) join(queue.shift());
        arrive(queue.shift());
    }

    function remove(uid) {
        photos = photos.filter((p) => p.uid !== uid);
        queue = queue.filter((p) => p.uid !== uid);
        asked.delete(uid);
        quiet.add(uid);
        if (big === uid) $('spot').replaceChildren();
        columns.forEach((column) => column.filter((c) => c.uid === uid).forEach((c) => {
            column.splice(column.indexOf(c), 1);
            c.node.classList.add('gone');
            setTimeout(() => c.node.remove(), FADE);
        }));
    }

    /** Its picture, and with it its shape. One that doesn't load is asked for again a minute later. */
    function picture(p) {
        asked.set(p.uid, Date.now());
        return new Promise((done) => {
            const img = new Image();
            img.referrerPolicy = 'no-referrer';
            img.onload = () => done({ ...p, ratio: img.naturalWidth / img.naturalHeight });
            img.onerror = () => done(null);
            img.src = p.media_url;
        });
    }

    async function sync(list, off) {
        const first = !begun, had = photos.length;
        begun = true;
        // All of them at the start are there already. With the most it shows, one more at the end isn't new:
        // an older one that got its place back.
        const last = latest.size < LIMIT ? list.length : list.findLastIndex((p) => latest.has(p.uid));
        list.forEach((p, i) => { if (there || (i > last && !latest.has(p.uid))) quiet.add(p.uid); });
        there = off;
        latest = new Map(list.map((p) => [p.uid, p]));
        [...asked.keys()].filter((uid) => !latest.has(uid)).forEach(remove);
        // Too few for the columns, or one of them is empty now.
        if (started && photos.length < had && (photos.length <= most() || columns.some((column) => !column.length))) layAgain();
        const known = new Map([...photos, ...queue].map((p) => [p.uid, p]));
        const cards = new Map(columns.flat().map((c) => [c.uid, c]));
        known.forEach((p, uid) => {
            const now = latest.get(uid);
            if ((now.likes !== p.likes || now.comments !== p.comments) && cards.has(uid)) numbers(cards.get(uid).nums, now);
            Object.assign(p, now);
        });
        const loading = list.filter((p) => !known.has(p.uid) && p.uid !== big && Date.now() - (asked.get(p.uid) ?? 0) > 60000).reverse().map(async (p) => {
            const ready = await picture(p);
            // Gone meanwhile, or its picture came twice.
            if (!ready || !latest.has(p.uid) || p.uid === big || [...photos, ...queue].some((x) => x.uid === p.uid)) return;
            if (quiet.has(p.uid)) return join(ready);
            queue.push(ready);
            next();
        });
        if (!first) return;
        // The ones already there come together, as soon as their pictures are (after 8 seconds those that are).
        await Promise.race([Promise.all(loading), wait(8000)]);
        photos.sort((a, b) => list.findIndex((p) => p.uid === a.uid) - list.findIndex((p) => p.uid === b.uid));
        started = true;
        lay();
        requestAnimationFrame(move);
        next();
    }

    function render(data, off) {
        document.documentElement.dataset.theme = data.theme || 'dark';
        $('howto').hidden = !data.how_to;
        if (data.how_to && $('howto-text').textContent !== data.how_to) {
            $('howto-text').replaceChildren(...data.how_to.split(/([@#][\p{L}\p{N}_.]+)/u).map((part, i) => (i % 2 ? el('b', '', part) : part)));
        }
        sync(data.photos || [], off);
    }

    async function load() {
        const mine = ++asks;
        try {
            const res = await fetch(DATA_URL, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            const off = res.status === 404;
            if (!off && !res.ok) throw new Error(res.status);
            // Switched off: its photos leave too.
            const data = off ? { theme: document.documentElement.dataset.theme } : (await res.json()).response_schema.data;
            // A slow answer that comes after a newer one: what it says is no longer so.
            if (mine < answered) return;
            answered = mine;
            render(data, off);
            $('status').textContent = off ? 'This screen is off.' : '';
        } catch (e) {
            $('status').textContent = 'Reconnecting…';
        }
    }

    tall.addEventListener('change', () => { if (started) lay(); });
    let resized;
    addEventListener('resize', () => { clearTimeout(resized); resized = setTimeout(() => { if (started) lay(); }, 250); });
    load();
    setInterval(load, 15000);
})();
</script>
</body>
</html>
