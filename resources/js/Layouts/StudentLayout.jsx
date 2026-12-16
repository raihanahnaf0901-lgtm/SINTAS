import Brand from '@/Components/Brand';
import Icon from '@/Components/Icon';
import StudyTipsCarousel from '@/Components/StudyTipsCarousel';
import { Popover, PopoverButton, PopoverPanel } from '@headlessui/react';
import { Link, usePage } from '@inertiajs/react';

export default function StudentLayout({ active = 'home', title, children, showStudyTips = true }) {
    const auth = usePage().props.auth;
    const user = auth?.user;
    const { unreadNotifications = 0, pendingInvite } = usePage().props;
    const homeHref = route(user ? 'dashboard' : 'home');
    const navigation = [
        { id: 'home', label: 'Beranda', icon: 'home', href: homeHref },
        ...(user ? [{ id: 'subjects', label: 'Mata pelajaran', icon: 'book', href: route('subjects.index') }] : []),
        ...(user ? [
            { id: 'jadwal', label: 'Jadwal pelajaran', icon: 'calendar', href: route('learning.overview', { section: 'jadwal' }) },
            { id: 'tugas', label: 'Tugas', icon: 'clipboard', href: route('learning.overview', { section: 'tugas' }) },
            { id: 'ujian', label: 'Ujian', icon: 'book', href: route('learning.overview', { section: 'ujian' }) },
            { id: 'nilai', label: user.role === 'guru' ? 'Penilaian & rekap' : 'Nilai saya', icon: 'chart', href: route('learning.overview', { section: 'nilai' }) },
            { id: 'notifications', label: 'Notifikasi', icon: 'bell', href: route('notifications.index') },
            ...(user.role === 'guru' ? [{ id: 'master', label: 'Data sekolah', icon: 'landmark', href: route('master-data.index') }] : []),
            ...(auth?.isSchoolAdmin ? [{ id: 'school-admin', label: 'Admin sekolah', icon: 'lock', href: route('school-admin.index') }] : []),
        ] : []),
        { id: 'profile', label: user ? 'Profil saya' : 'Masuk', icon: 'user', href: route(user ? 'profile.edit' : 'login') },
    ];
    const initials = (user?.name ?? 'Siswa').trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase();

    function navItems({ shortcutsOnly = false, onNavigate } = {}) {
        return navigation.filter((item) => !shortcutsOnly || ['home', 'subjects', 'jadwal', 'notifications', 'profile'].includes(item.id)).map((item) => (
            <Link key={item.id} href={item.href} aria-current={active === item.id ? 'page' : undefined}
                onClick={onNavigate}
                className={`flex items-center gap-3 rounded-xl font-semibold transition-colors ${shortcutsOnly ? 'min-h-[52px] min-w-0 flex-1 flex-col justify-center gap-1 px-1 py-2 text-center text-[10px]' : 'px-4 py-3.5 text-sm'} ${active === item.id ? 'bg-white/60 text-teal-800' : 'text-slate-700 hover:bg-white/35 hover:text-slate-900'}`}>
                <Icon name={item.icon} /><span>{item.label}</span>
                {!shortcutsOnly && active === item.id && <span className="ml-auto h-1.5 w-1.5 rounded-full bg-teal-600" />}
            </Link>
        ));
    }

    return (
        <div className="glass-canvas min-h-screen">
            <a href="#main-content" className="sr-only z-50 rounded-lg bg-white p-4 focus:not-sr-only focus:fixed focus:left-4 focus:top-4">Lewati ke konten</a>
            <aside className="glass-nav fixed inset-y-0 left-0 z-30 hidden w-60 flex-col overflow-y-auto overscroll-contain border-r border-white/75 px-5 py-8 lg:flex xl:w-64">
                <Link href={homeHref} className="px-3"><Brand /></Link>
                <p className="eyebrow mb-4 mt-8 px-4">{user?.role === 'guru' ? 'Ruang mengajar' : 'Ruang belajar'}</p>
                <nav aria-label="Navigasi utama" className="flex flex-col gap-2">{navItems()}</nav>
                {showStudyTips && <StudyTipsCarousel />}
                <p className="mt-6 px-3 text-[10px] text-slate-400">SINTAS · Teman belajar setiap hari</p>
            </aside>
            <div className="lg:pl-60 xl:pl-64">
                <header className="glass-nav glass-header sticky top-0 z-[45] border-b border-white/75 lg:relative">
                    <div className="mx-auto flex min-h-[88px] max-w-7xl items-center justify-between gap-2 px-3 sm:gap-4 sm:px-8 lg:min-h-[72px] xl:px-10">
                        <div className="flex min-w-0 items-center gap-2 lg:hidden">
                            <Popover className="relative shrink-0">
                                {({ open, close }) => <>
                                    <PopoverButton type="button" aria-label={open ? 'Tutup menu' : 'Buka semua menu'}
                                        className="group flex h-11 w-11 items-center justify-center rounded-xl text-slate-700 transition-colors hover:bg-slate-100 aria-expanded:bg-teal-50 aria-expanded:text-teal-800">
                                        <span aria-hidden="true" className="relative h-5 w-5">
                                            <span className="absolute inset-x-0 top-1/2 h-0.5 -translate-y-[7px] rounded-full bg-current transition-transform duration-200 motion-reduce:transition-none group-aria-expanded:-translate-y-1/2 group-aria-expanded:rotate-45" />
                                            <span className="absolute inset-x-0 top-1/2 h-0.5 -translate-y-1/2 rounded-full bg-current transition duration-200 motion-reduce:transition-none group-aria-expanded:scale-x-0 group-aria-expanded:opacity-0" />
                                            <span className="absolute inset-x-0 top-1/2 h-0.5 translate-y-[5px] rounded-full bg-current transition-transform duration-200 motion-reduce:transition-none group-aria-expanded:-translate-y-1/2 group-aria-expanded:-rotate-45" />
                                        </span>
                                    </PopoverButton>
                                    <PopoverPanel as="nav" aria-label="Semua menu seluler" transition
                                        className="surface glass-panel glass-menu absolute left-0 top-full mt-1.5 flex max-h-[calc(100dvh-9rem-env(safe-area-inset-bottom))] w-64 max-w-[calc(100vw-1.5rem)] origin-top-left flex-col gap-1 overflow-y-auto overscroll-contain p-2 transition duration-200 ease-out motion-reduce:transition-none data-[closed]:-translate-y-2 data-[closed]:scale-95 data-[closed]:opacity-0">
                                        {navItems({ onNavigate: () => close() })}
                                    </PopoverPanel>
                                </>}
                            </Popover>
                            <Link href={homeHref} className="min-w-0"><Brand /></Link>
                        </div>
                        <div className="hidden items-center gap-3 text-sm lg:flex"><span className="text-slate-400">Ruang belajar</span><Icon name="chevron" className="h-3 w-3 text-slate-400" /><span className="font-semibold text-slate-700">{title}</span></div>
                        <div className="flex shrink-0 items-center gap-1 sm:gap-3">{user && <Link className="relative rounded-xl p-2 text-slate-500" href={route('notifications.index')} aria-label={`Notifikasi, ${unreadNotifications} belum dibaca`}><Icon name="bell" />{unreadNotifications > 0 && <span className="absolute -right-1 -top-1 rounded-full bg-teal-700 px-1.5 py-0.5 text-[10px] text-white">{unreadNotifications > 99 ? '99+' : unreadNotifications}</span>}</Link>}<Link href={route(user ? 'profile.edit' : 'login')} className="flex min-w-0 items-center gap-3 rounded-xl p-1">
                            <span className="hidden max-w-48 text-right sm:block"><span className="block truncate text-sm font-bold text-slate-800">{user?.name ?? 'Selamat datang'}</span><span className="text-[11px] text-slate-500">{auth?.isSchoolAdmin ? 'Admin sekolah' : user ? 'Akun ' + (user.role === 'guru' ? 'guru' : user.role === 'admin' ? 'admin' : 'siswa') : 'Masuk ke akunmu'}</span></span>
                            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border-4 border-white bg-teal-100 text-xs font-extrabold text-teal-800 ring-1 ring-slate-200">{initials}</span>
                        </Link></div>
                    </div>
                </header>
                <main id="main-content" className="mx-auto max-w-7xl px-5 pb-28 pt-7 sm:px-8 sm:pt-9 lg:pb-10 xl:px-10">{user?.role === 'siswa' && pendingInvite && <div className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-teal-200 bg-teal-50 p-4 text-sm text-teal-800"><span>Ada undangan kelas yang bisa kamu lanjutkan.</span><Link className="font-bold underline" href={pendingInvite}>Buka undangan</Link></div>}{children}</main>
            </div>
            <nav aria-label="Navigasi seluler" className="glass-nav fixed inset-x-0 bottom-0 z-40 flex gap-1 border-t border-white/75 px-3 pb-[max(0.5rem,env(safe-area-inset-bottom))] pt-2 lg:hidden">{navItems({ shortcutsOnly: true })}</nav>
        </div>
    );
}
