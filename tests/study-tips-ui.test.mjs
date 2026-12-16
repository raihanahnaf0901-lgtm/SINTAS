import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { createInertiaApp } from '@inertiajs/react';
import { createElement } from 'react';
import { renderToString } from 'react-dom/server';
import { createServer } from 'vite';

const server = await createServer({ server: { middlewareMode: true, hmr: false } });
after(() => server.close());
const { default: StudentLayout } = await server.ssrLoadModule('/resources/js/Layouts/StudentLayout.jsx');
const { default: Dashboard } = await server.ssrLoadModule('/resources/js/Pages/Dashboard.jsx');

test('the student sidebar displays an automatically rotating study tip with a playback control', async (context) => {
    globalThis.route = (name) => `/${name}`;
    context.after(() => { delete globalThis.route; });

    const { body } = await createInertiaApp({
        page: {
            component: 'StudentLayout', url: '/dashboard', version: null,
            props: { auth: { user: { name: 'Siswa', role: 'siswa' } }, title: 'Beranda' },
        },
        resolve: () => StudentLayout,
        render: renderToString,
        setup: ({ App, props }) => createElement(App, props),
    });

    const sidebar = body.match(/<aside\b[^>]*>(.*?)<\/aside>/s)?.[1] ?? '';
    const carousel = sidebar.match(/<section\b[^>]*aria-label="Tips belajar"[^>]*>(.*?)<\/section>/s)?.[1] ?? '';
    assert.match(carousel, /<h[2-6]\b[^>]*>Mulai dari yang kecil<\/h[2-6]>/);
    assert.match(carousel, /<button\b[^>]*aria-label="Putar slideshow"/);
    assert.match(carousel, /<div\b[^>]*aria-atomic="true"[^>]*class="[^"]*overflow-hidden/);
    assert.doesNotMatch(carousel, /study-tip-(enter|exit)/);
    assert.doesNotMatch(carousel, /Tips sebelumnya|Tips berikutnya|>\s*\d+\s*\/\s*\d+\s*</);
});

test('the student dashboard uses one carousel of full banners for the welcome and study tips', async (context) => {
    globalThis.route = (name) => `/${name}`;
    context.after(() => { delete globalThis.route; });

    const { body } = await createInertiaApp({
        page: {
            component: 'Dashboard', url: '/dashboard', version: null,
            props: {
                auth: { user: { name: 'Siswa', role: 'siswa' } },
                summaries: [], activities: { deadline: [], susulan: [] }, subjects: [],
            },
        },
        resolve: () => Dashboard,
        render: renderToString,
        setup: ({ App, props }) => createElement(App, props),
    });

    const banner = body.match(/<section\b[^>]*aria-label="Banner beranda"[^>]*>.*?<\/section>/s)?.[0] ?? '';
    assert.match(body, /class="glass-canvas min-h-screen"/);
    assert.match(body, /<header class="glass-nav[^"]*"/);
    assert.match(body, /<nav aria-label="Navigasi seluler" class="glass-nav[^"]*"/);
    const studyPanel = body.match(/<section[^>]*class="surface glass-panel[^"]*"[^>]*aria-labelledby="ringkasan-belajar"[^>]*>(.*?)<\/main>/s)?.[1] ?? '';
    assert.match(studyPanel, /id="ringkasan-belajar".*?id="aktivitas".*?Progres keseluruhan/s);
    assert.match(body, /aria-pressed="true"[^>]*>Deadline<\/button>/);
    assert.match(banner, /<article[^>]*class="hero-pattern[^>]*>.*?Belajar lebih terarah\..*?<\/article><article[^>]*class="hero-pattern[^>]*>.*?Mulai dari yang kecil/s);
    assert.match(banner, /snap-x snap-mandatory/);
    assert.match(banner, /aria-label="Slide sambutan dan tips belajar"[^>]*data-lenis-prevent-horizontal/);
    assert.match(banner, /basis-full snap-start/);
    assert.doesNotMatch(banner, /<button\b/);
    assert.doesNotMatch(body, /aria-label="Tips belajar"/);
    assert.ok(body.indexOf(banner) < body.indexOf('Ringkasan belajarmu'));
});
