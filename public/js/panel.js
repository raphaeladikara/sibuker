// Perilaku panel analitik: sidebar yang bisa diciutkan, navigasi tanpa muat ulang, filter yang
// langsung diterapkan, dan tooltip. Semua tautan dan form tetap berupa URL biasa, jadi kalau
// JavaScript mati atau fetch gagal, halaman tetap jalan dengan muat ulang penuh.
document.documentElement.classList.add('js');

document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('app');
    const tombol = document.getElementById('tombol-ciut');
    if (document.documentElement.classList.contains('ciut-awal')) {
        document.documentElement.classList.remove('ciut-awal');
        app.classList.add('ciut');
    }
    const sinkron = () => {
        const ciut = app.classList.contains('ciut');
        tombol.setAttribute('aria-expanded', String(!ciut));
        tombol.setAttribute('aria-label', ciut ? 'Lebarkan sidebar' : 'Ciutkan sidebar');
    };
    sinkron();
    tombol.addEventListener('click', () => {
        app.classList.toggle('ciut');
        localStorage.setItem('sibuker-sidebar', app.classList.contains('ciut') ? 'ciut' : 'lebar');
        sinkron();
    });

    // ---- Navigasi tanpa muat ulang ---------------------------------------------------------
    // Hanya halaman analitik (layout yang sama). Halaman kelola memakai layout lain, jadi dimuat penuh.
    const bolehAjax = (url) => url.origin === location.origin && /^\/admin\/analitik(\/|$)/.test(url.pathname);
    const html = document.documentElement;
    let pengendali = null;

    const gulirKe = (hash) => {
        const el = hash && document.getElementById(hash.slice(1));
        if (!el) return;
        const r = el.getBoundingClientRect();
        // Hanya bergulir kalau bagian tujuan tidak kelihatan, supaya drill terasa di tempat.
        if (r.top < 0 || r.top > innerHeight * 0.6) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    const buka = async (url, { dorong = true, sumber = null } = {}) => {
        pengendali?.abort();
        pengendali = new AbortController();
        const halamanSama = url.pathname === location.pathname;
        html.classList.add('memuat');
        const kartu = sumber?.closest('.card');
        kartu?.classList.add('memuat');

        let teks;
        try {
            const r = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: pengendali.signal, credentials: 'same-origin' });
            if (!r.ok || !bolehAjax(new URL(r.url))) throw new Error('bukan halaman analitik');
            teks = await r.text();
        } catch (e) {
            if (e.name === 'AbortError') return;
            location.href = url.href;
            return;
        }

        const doc = new DOMParser().parseFromString(teks, 'text/html');
        const mainBaru = doc.querySelector('.main');
        if (!mainBaru) { location.href = url.href; return; }

        const y = scrollY;
        const ganti = () => {
            document.querySelector('.main').replaceWith(mainBaru);
            document.title = doc.title;
            document.querySelectorAll('.side .item[href]').forEach((a) => {
                const baru = doc.querySelector(`.side .item[href="${CSS.escape(a.getAttribute('href'))}"]`);
                if (baru?.hasAttribute('aria-current')) a.setAttribute('aria-current', 'page');
                else a.removeAttribute('aria-current');
            });
            scrollTo(0, halamanSama ? y : 0);
        };
        if (dorong) history.pushState({}, '', url.href);

        const reduksi = matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (document.startViewTransition && !reduksi) {
            // Klik beruntun membatalkan transisi sebelumnya; penolakan itu wajar, jadi diabaikan.
            const vt = document.startViewTransition(ganti);
            vt.ready.catch(() => {});
            vt.finished.catch(() => {});
            await vt.updateCallbackDone.catch(() => {});
        } else ganti();

        html.classList.remove('memuat');
        tip.hidden = true;
        document.getElementById('konten')?.focus({ preventScroll: true });
        if (halamanSama) gulirKe(url.hash);
    };

    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const a = e.target.closest('a[href]');
        if (!a || a.target || a.hasAttribute('download')) return;
        if (a.getAttribute('aria-disabled') === 'true') { e.preventDefault(); return; }
        const url = new URL(a.href, location.href);
        if (!bolehAjax(url)) return;
        // Tautan yang hanya berganti #anchor dibiarkan ke browser.
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return;
        e.preventDefault();
        buka(url, { sumber: a });
    });

    // Form GET (filter, tabel silang, ukuran tren). Pilihan kosong tidak dikirim supaya URL tetap bersih.
    document.addEventListener('submit', (e) => {
        const f = e.target;
        if ((f.getAttribute('method') || 'get').toLowerCase() !== 'get') return;
        const url = new URL(f.action, location.href);
        if (!bolehAjax(url)) return;
        e.preventDefault();
        const p = new URLSearchParams();
        for (const [k, v] of new FormData(f)) if (v !== '') p.append(k, v);
        url.search = p.toString();
        buka(url, { sumber: f });
    });
    // Filter langsung diterapkan begitu pilihan berubah. Tombol Terapkan tetap ada kalau JavaScript mati.
    document.addEventListener('change', (e) => {
        if (e.target.matches('form.filter select')) e.target.form.requestSubmit();
    });

    addEventListener('popstate', () => buka(new URL(location.href), { dorong: false }));

    // ---- Tooltip ---------------------------------------------------------------------------
    // Satu tooltip dipakai bersama. Baris pertama data-tip jadi judul, sisanya keterangan.
    // Pakai delegasi supaya tetap jalan setelah konten diganti.
    const tip = document.querySelector('.tip');
    const tampil = (el, x, y) => {
        const [judul, ...isi] = el.dataset.tip.split('|');
        tip.replaceChildren();
        const b = document.createElement('b'); b.textContent = judul; tip.append(b);
        if (isi.length) { const s = document.createElement('span'); s.textContent = isi.join(' · '); tip.append(s); }
        tip.hidden = false;
        tip.style.left = Math.min(innerWidth - tip.offsetWidth - 12, x + 14) + 'px';
        tip.style.top = Math.min(innerHeight - tip.offsetHeight - 12, y + 16) + 'px';
    };
    document.addEventListener('mousemove', (e) => {
        const el = e.target.closest?.('[data-tip]');
        if (el) tampil(el, e.clientX, e.clientY);
        else if (!tip.hidden) tip.hidden = true;
    });
    document.addEventListener('focusin', (e) => {
        const el = e.target.closest?.('[data-tip]');
        if (el) { const r = el.getBoundingClientRect(); tampil(el, r.left, r.bottom - 10); }
    });
    document.addEventListener('focusout', () => { tip.hidden = true; });
});
