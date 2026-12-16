export default function Brand({ light = false, featured = false, large = false }) {
    if (featured) {
        return (
            <span aria-hidden="true" className="relative isolate block aspect-square overflow-hidden bg-black mix-blend-screen">
                <img src="/sintas-logo-dark.jpg" alt="" width="957" height="887" className="absolute left-1/2 top-[-33%] h-auto w-[174%] max-w-none -translate-x-1/2 grayscale contrast-200" />
                <span className="brand-featured-tint absolute inset-0 mix-blend-multiply" />
            </span>
        );
    }

    return (
        <span className="flex items-center gap-3">
            <svg aria-hidden="true" viewBox="368 291 288 288" width={large ? 52 : 40} height={large ? 52 : 40} className="shrink-0">
                <path fill={light ? '#FFFFFF' : '#E8BE41'} d="M378 294 512 372 646 294V332L512 410 378 332Z" />
                <path
                    fill={light ? '#FFFFFF' : '#328E83'}
                    fillRule="evenodd"
                    d="M378 354 512 433 646 354V515C599 515 554 533 512 577C470 533 425 515 378 515Z M413 414V483C450 490 483 505 512 530C541 505 574 490 611 483V414L512 473Z"
                />
            </svg>
            <span>
                <span className={`block ${large ? 'text-3xl' : 'text-xl'} font-extrabold leading-tight tracking-[0.08em] ${light ? 'text-white' : 'text-teal-800'}`}>SINTAS</span>
                <span className={`block ${large ? 'text-sm' : 'text-[10px]'} font-medium leading-tight ${light ? 'text-slate-200' : 'text-slate-600'}`}>Belajar lebih terarah</span>
            </span>
        </span>
    );
}
