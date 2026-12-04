import Brand from '@/Components/Brand';
import Icon from '@/Components/Icon';
import { Head, Link } from '@inertiajs/react';

export default function Welcome() {
    return (
        <div className="welcome-page glass-canvas relative isolate flex min-h-[100svh] min-w-0 flex-col overflow-hidden bg-bone text-teal-950">
            <Head title="Selamat datang di SINTAS" />
            <header className="glass-nav glass-header relative isolate border-b border-white/60">
                <nav aria-label="Navigasi utama" className="mx-auto flex min-h-[70px] max-w-6xl items-center justify-between gap-2 px-4 sm:px-6">
                    <Link href={route('home')} className="min-w-0"><Brand /></Link>
                    <Link href={route('login')} viewTransition className="inline-flex min-h-11 shrink-0 items-center rounded-xl px-3 text-base font-extrabold text-teal-900 transition-colors hover:bg-beige/40">Masuk</Link>
                </nav>
            </header>
            <main className="relative mx-auto flex w-full max-w-6xl flex-1 items-center px-4 pb-8 pt-10 sm:px-6 sm:pb-10 sm:pt-14">
                <section className="welcome-hero hero-pattern grid w-full min-w-0 items-center gap-6 rounded-3xl px-5 py-8 sm:rounded-[2rem] sm:px-10 sm:py-11 md:grid-cols-[minmax(0,1fr)_minmax(0,0.48fr)] md:gap-8 lg:grid-cols-[minmax(0,1fr)_280px] lg:px-[4.375rem] lg:py-[3.25rem]">
                    <div className="relative z-10 min-w-0">
                        <p className="text-[0.7rem] font-extrabold uppercase tracking-[0.18em]">Selamat datang di SINTAS</p>
                        <h1 className="mt-4 text-[clamp(1.875rem,5.25vw,2.875rem)] font-extrabold leading-[1.07] tracking-tight">Belajar lebih terarah.<br /><span className="hero-accent">Mulai dari sini.</span></h1>
                        <p className="mt-5 max-w-[35rem] text-sm leading-relaxed sm:text-base">Masuk ke akunmu untuk melihat tugas, ujian, mata pelajaran, dan progres belajar. Semua informasi belajarmu tersedia setelah login.</p>
                        <Link href={route('login')} viewTransition className="mt-6 inline-flex min-h-[52px] w-full items-center justify-center gap-3 rounded-xl bg-bone/90 px-4 py-3 text-sm font-extrabold text-teal-950 shadow-sm transition-colors hover:bg-gold focus-visible:outline-bone sm:w-auto sm:px-6 sm:text-base">
                            <span>Masuk untuk melanjutkan</span><Icon name="arrow" className="h-5 w-5 shrink-0" />
                        </Link>
                        <p className="mt-3 text-xs leading-relaxed sm:text-sm">Gunakan akun siswa, guru, atau admin yang sudah terdaftar.</p>
                    </div>
                    <div className="mx-auto w-36 sm:w-44 md:w-full">
                        <Brand light featured />
                    </div>
                </section>
            </main>
            <footer className="relative px-5 pb-6 pt-2 text-center text-xs font-medium text-teal-900 sm:pb-9 sm:text-sm">SINTAS · Teman belajar setiap hari</footer>
        </div>
    );
}
