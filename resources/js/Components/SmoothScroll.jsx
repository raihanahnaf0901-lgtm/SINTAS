import { router } from '@inertiajs/react';
import Lenis from 'lenis';
import 'lenis/dist/lenis.css';
import { useEffect } from 'react';

export default function SmoothScroll({ children }) {
    useEffect(() => {
        const lenis = new Lenis({
            autoRaf: true,
            autoToggle: true,
            allowNestedScroll: 'smooth',
            lerp: 0.16,
            stopInertiaOnNavigate: true,
        });
        const unsubscribe = router.on('navigate', () => lenis.reset());

        return () => {
            unsubscribe();
            lenis.destroy();
        };
    }, []);

    return children;
}
