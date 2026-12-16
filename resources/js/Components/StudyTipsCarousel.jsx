import Icon from '@/Components/Icon';
import { Link } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

const tips = [
    { icon: 'sparkles', title: 'Mulai dari yang kecil', description: 'Pilih satu langkah yang bisa selesai dalam 5 menit. Setelah itu, lanjutkan kalau sudah siap.' },
    { icon: 'clock', title: 'Coba Pomodoro', description: 'Fokus 25 menit pada satu tugas. Setelah itu, istirahat 5 menit sebelum mulai lagi.' },
    { icon: 'clipboard', title: 'Pakai flashcard', description: 'Tulis pertanyaan di depan kartu dan jawaban di belakang. Coba jawab sebelum membaliknya.' },
    { icon: 'book', title: 'Ingat tanpa catatan', description: 'Tutup catatan dan sebutkan tiga hal yang kamu ingat. Buka lagi untuk mengecek yang terlewat.' },
    { icon: 'calendar', title: 'Ulangi bertahap', description: 'Ulas materi besok dan beberapa hari lagi. Mulai dari bagian yang paling sulit diingat.' },
    { icon: 'calculator', title: 'Latihan satu soal', description: 'Coba kerjakan tanpa melihat jawaban. Setelah itu, cek langkah yang masih keliru.' },
];

function StudyTipText({ tip }) {
    return <>
        <h2 className="text-sm font-bold leading-5 text-slate-800">{tip.title}</h2>
        <p className="mt-2 text-xs leading-5 text-slate-600">{tip.description}</p>
    </>;
}

function useAutoplay(region, intervalMs, paused, advance) {
    const [playing, setPlaying] = useState(false);
    const [visible, setVisible] = useState(false);
    const rotating = playing && visible && !paused;

    useEffect(() => {
        const motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
        setPlaying(!motionPreference.matches);
        const onMotionChange = (event) => { if (event.matches) setPlaying(false); };
        motionPreference.addEventListener('change', onMotionChange);

        const observer = new IntersectionObserver(([entry]) => setVisible(entry.intersectionRatio >= 0.5), { threshold: 0.5 });
        observer.observe(region.current);

        return () => {
            motionPreference.removeEventListener('change', onMotionChange);i
            observer.disconnect();
        };
    }, [region]);

    useEffect(() => {
        if (!rotating) return;
        const timer = window.setInterval(() => {
            if (!document.hidden) advance();
        }, intervalMs);

        return () => window.clearInterval(timer);
    }, [rotating, intervalMs, advance]);

    return { playing, setPlaying, rotating };
}

export default function StudyTipsCarousel() {
    const card = useRef(null);
    const [slide, setSlide] = useState(0);
    const [hovered, setHovered] = useState(false);
    const [focusPaused, setFocusPaused] = useState(false);
    const advance = useCallback(() => setSlide((index) => index + 1), []);
    const { playing, setPlaying, rotating } = useAutoplay(card, 3000, hovered || focusPaused, advance);
    const tip = tips[slide % tips.length];

    const playbackLabel = playing ? 'Jeda slideshow' : 'Putar slideshow';

    return (
        <section ref={card} aria-label="Tips belajar" className="mt-8 min-w-0 shrink-0 rounded-2xl bg-beige/35 p-4 text-teal-800"
            onMouseEnter={() => setHovered(true)} onMouseLeave={() => setHovered(false)}>
            <div className="flex items-center justify-between gap-2">
                <div className="flex min-w-0 items-center gap-2">
                    <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white/45"><Icon name={tip.icon} className="h-4 w-4" /></span>
                    <span className="text-xs font-semibold">Tips belajar</span>
                </div>
                <button type="button" className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg hover:bg-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current"
                    aria-label={playbackLabel} title={playbackLabel} onFocus={() => setFocusPaused(true)} onBlur={() => setFocusPaused(false)}
                    onClick={() => {
                        setFocusPaused(false);
                        setPlaying((value) => !value);
                    }}>
                    <Icon name={playing ? 'pause' : 'play'} className="h-4 w-4" />
                </button>
            </div>
            <div aria-live={rotating ? 'off' : 'polite'} aria-atomic="true" className="mt-3 overflow-hidden">
                <div key={slide} className="grid min-h-[7.5rem]">
                    {slide > 0 && <div aria-hidden="true" className="study-tip-exit pointer-events-none col-start-1 row-start-1 hidden min-w-0 motion-safe:block">
                        <StudyTipText tip={tips[(slide - 1) % tips.length]} />
                    </div>}
                    <div className={`col-start-1 row-start-1 min-w-0 ${slide > 0 ? 'study-tip-enter' : ''}`}>
                        <StudyTipText tip={tip} />
                    </div>
                </div>
            </div>
        </section>
    );
}

const bannerSlides = [
    {
        title: 'Belajar lebih terarah.',
        emphasis: 'Raih lebih banyak.',
        description: 'Pantau tugas, cek progres, dan siapkan langkah berikutnya. Semua dalam satu tempat.',
    },
    ...tips,
];

export function StudyBannerCarousel() {
    const region = useRef(null);
    const track = useRef(null);
    const [hovered, setHovered] = useState(false);
    const [focusPaused, setFocusPaused] = useState(false);
    const [touching, setTouching] = useState(false);

    const advance = useCallback(() => {
        const rail = track.current;
        const slideStep = rail?.children[1].offsetLeft;
        if (!slideStep) return;
        const next = Math.round(rail.scrollLeft / slideStep) + 1;
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        rail.scrollTo({ left: rail.children[next % (bannerSlides.length + 1)].offsetLeft, behavior: reducedMotion ? 'auto' : 'smooth' });
    }, []);

    useAutoplay(region, 2600, hovered || focusPaused || touching, advance);

    function resetLoop(event) {
        const rail = event.currentTarget;
        // Reset at the trailing copy so the first slide stays in place visually.
        if (rail.scrollLeft >= rail.children[bannerSlides.length].offsetLeft - 1) rail.scrollLeft = 0;
    }

    return (
        <section ref={region} aria-label="Banner beranda" className="relative mb-7 min-w-0"
            onPointerEnter={(event) => { if (event.pointerType === 'mouse') setHovered(true); }} onPointerLeave={() => setHovered(false)}
            onFocus={() => setFocusPaused(true)} onBlur={(event) => {
                if (!event.currentTarget.contains(event.relatedTarget)) setFocusPaused(false);
            }}>
            <div ref={track} tabIndex={0} role="group" aria-label="Slide sambutan dan tips belajar" data-lenis-prevent-horizontal
                className="relative flex snap-x snap-mandatory gap-3 overflow-x-auto !overscroll-y-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                onScroll={resetLoop} onTouchStart={() => setTouching(true)} onTouchEnd={() => setTouching(false)} onTouchCancel={() => setTouching(false)}>
                {[...bannerSlides, bannerSlides[0]].map((slide, index) => {
                    const copy = index >= bannerSlides.length;

                    return <article key={index} aria-hidden={copy || undefined}
                        className="hero-pattern flex min-w-0 shrink-0 basis-full snap-start flex-col justify-center rounded-3xl p-5 sm:px-8 sm:py-5">
                        <div className="relative max-w-lg">
                            <h2 className="text-xl font-bold leading-snug tracking-tight sm:text-3xl">
                                {slide.title}
                                {slide.emphasis && <><br /><span className="hero-accent">{slide.emphasis}</span></>}
                            </h2>
                            <p className="mt-2 max-w-md text-sm leading-6">{slide.description}</p>
                            {slide.emphasis && <Link href={route('subjects.index')} tabIndex={copy ? -1 : undefined}
                                className="mt-5 inline-flex items-center gap-2 rounded-xl bg-bone px-4 py-3 text-xs font-bold text-teal-950 hover:bg-gold">
                                Jelajahi mata pelajaran <Icon name="arrow" className="h-4 w-4 shrink-0" />
                            </Link>}
                        </div>
                    </article>;
                })}
            </div>
        </section>
    );
}
