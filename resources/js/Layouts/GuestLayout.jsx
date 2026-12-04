import Brand from '@/Components/Brand';
import Icon from '@/Components/Icon';
import { Link } from '@inertiajs/react';

export default function GuestLayout({ children, homeViewTransition = false }) {
    return (
        <div className="glass-canvas grid min-h-screen lg:grid-cols-2">
            <aside className="hero-pattern hidden flex-col justify-between p-12 lg:flex xl:p-16">
                <Link href={route('home')} viewTransition={homeViewTransition} className="relative z-10 self-start"><Brand light /></Link>
                <div className="relative z-10 py-16">
                    <span className="hero-accent inline-flex rounded-2xl border border-gold/35 bg-white/10 p-4"><Icon name="sparkles" className="h-8 w-8" /></span>
                    <h2 className="mt-8 text-4xl font-bold leading-tight tracking-tight xl:text-5xl">Langkah kecil.<br /><span className="hero-accent">Masa depan besar.</span></h2>
                    <p className="mt-5 max-w-sm text-sm leading-7 text-bone">Kelola tugas, ikuti progres, dan bangun kebiasaan belajar yang lebih baik bersama SINTAS.</p>
                    <div className="mt-10 flex flex-col gap-4">{['Semua tugas dalam satu tempat', 'Progres belajar lebih terarah', 'Mudah diakses, di mana saja'].map((text) => <p key={text} className="flex items-center gap-3 text-sm"><span className="hero-accent rounded-full bg-white/10 p-1"><Icon name="check" className="h-3 w-3" /></span>{text}</p>)}</div>
                </div>
                <p className="relative z-10 text-xs text-bone">SINTAS · Teman belajar setiap hari</p>
            </aside>
            <div className="flex flex-col items-center justify-center px-5 py-10 sm:px-10">
                <Link href={route('home')} viewTransition={homeViewTransition} className="mb-8 lg:hidden"><Brand /></Link>
                <div className="surface glass-panel w-full max-w-md p-6 sm:p-8">{children}</div>
                <Link href={route('home')} viewTransition={homeViewTransition} className="mt-7 inline-flex items-center gap-2 text-xs font-medium text-slate-500 hover:text-teal-700"><Icon name="arrowLeft" className="h-3.5 w-3.5" />Kembali ke beranda</Link>
            </div>
        </div>
    );
}
