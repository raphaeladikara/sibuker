// Sidebar halaman kelola admin yang bisa diciutkan. Pilihannya disimpan di localStorage dan dipakai
// bersama panel Analitik (kunci yang sama), jadi ciut atau lebarnya tetap saat pindah halaman.
document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('app');
    const tombol = document.getElementById('tombol-ciut');
    if (!app || !tombol) return;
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
});
