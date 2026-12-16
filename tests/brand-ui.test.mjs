import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { after, test } from 'node:test';
import { createInertiaApp } from '@inertiajs/react';
import { createElement } from 'react';
import { renderToStaticMarkup, renderToString } from 'react-dom/server';
import { createServer } from 'vite';

const server = await createServer({ server: { middlewareMode: true, hmr: false } });
after(() => server.close());

const { default: Brand } = await server.ssrLoadModule('/resources/js/Components/Brand.jsx');
const { default: Welcome } = await server.ssrLoadModule('/resources/js/Pages/Welcome.jsx');
const { default: TeacherDashboard } = await server.ssrLoadModule('/resources/js/Pages/TeacherDashboard.jsx');
const { default: Login } = await server.ssrLoadModule('/resources/js/Pages/Auth/Login.jsx');
const { default: Register } = await server.ssrLoadModule('/resources/js/Pages/Auth/Register.jsx');

test('the application head uses the SINTAS browser tab icon', async () => {
    const [template, icon] = await Promise.all([
        readFile('resources/views/app.blade.php', 'utf8'),
        readFile('public/sintas-icon.svg', 'utf8'),
    ]);

    assert.match(template, /<link rel="icon" type="image\/svg\+xml" href="\/sintas-icon\.svg">/);
    assert.match(icon, /<svg[^>]*viewBox="368 291 288 288"/);
    assert.match(icon, /fill="#E8BE41"/);
    assert.match(icon, /fill="#328E83"/);
});

test('the compact brand renders a transparent mark and readable identification', () => {
    const standard = renderToStaticMarkup(createElement(Brand));
    const dark = renderToStaticMarkup(createElement(Brand, { light: true }));

    assert.deepEqual([...standard.matchAll(/<path fill="([^"]+)"/g)].map((match) => match[1]), ['#E8BE41', '#328E83']);
    assert.deepEqual([...dark.matchAll(/<path fill="([^"]+)"/g)].map((match) => match[1]), ['#FFFFFF', '#FFFFFF']);
    for (const html of [standard, dark]) {
        assert.match(html, /<svg aria-hidden="true"[^>]*>\s*<path[^>]*>\s*<\/path>\s*<path[^>]*>\s*<\/path>\s*<\/svg>/);
        assert.match(html, />SINTAS</);
        assert.match(html, />Belajar lebih terarah</);
    }
});

test('the welcome page renders the recolored hero and keeps both login links available', async (context) => {
    globalThis.route = (name) => name === 'home' ? '/' : '/login';
    context.after(() => { delete globalThis.route; });

    const { body } = await createInertiaApp({
        page: { component: 'Welcome', url: '/', version: null, props: {} },
        resolve: () => Welcome,
        render: renderToString,
        setup: ({ App, props }) => createElement(App, props),
    });

    assert.match(body, /<header[^>]*>.*?<svg aria-hidden="true"[^>]*>.*?<\/svg>.*?>SINTAS<.*?<\/header>/s);
    assert.match(body, /<div[^>]*class="[^"]*\bbg-bone\b/);
    assert.match(body, /<section[^>]*class="[^"]*\bwelcome-hero\b/);
    assert.match(body, /<h1[^>]*>.*<span class="hero-accent">Mulai dari sini\.<\/span><\/h1>/);
    assert.match(body, /<header[^>]*>.*?<a[^>]*href="\/login"[^>]*>Masuk<\/a>/s);
    assert.match(body, /<a(?=[^>]*href="\/login")(?=[^>]*class="[^"]*\bbg-bone\/90\b)[^>]*><span>Masuk untuk melanjutkan/);
    const heroLogo = body.match(/<main[^>]*>.*?<span aria-hidden="true" class="([^"]*)">\s*(<img[^>]*src="\/sintas-logo-dark\.jpg"[^>]*>)\s*<span class="[^"]*\bbrand-featured-tint\b/s);
    assert.ok(heroLogo, 'the welcome hero renders the dark logo');
    assert.match(heroLogo[1], /\bmix-blend-screen\b/);
    assert.match(heroLogo[2], /\bgrayscale\b/);
    assert.match(heroLogo[2], /\bcontrast-200\b/);
});

test('the teaching dashboard highlights the banner title in gold and keeps the class link available', async (context) => {
    globalThis.route = (name) => name === 'subjects.index' ? '/mata-pelajaran' : `/${name}`;
    context.after(() => { delete globalThis.route; });

    const { body } = await createInertiaApp({
        page: {
            component: 'TeacherDashboard', url: '/dashboard', version: null,
            props: {
                auth: { user: { name: 'Guru Uji', role: 'guru' }, canCreateClass: true, isSchoolAdmin: true },
                stats: { kelas: 0, siswa: 0, pending: 0, pengumpulan: 0 },
                rooms: [], requests: [],
            },
        },
        resolve: () => TeacherDashboard,
        render: renderToString,
        setup: ({ App, props }) => createElement(App, props),
    });

    const banner = body.match(/<section class="teaching-hero\b[^>]*>.*?<\/section>/s)?.[0] ?? '';
    assert.match(banner, /<span class="hero-accent">kegiatan belajar yang teratur\.<\/span>/);
    assert.match(banner, /<a(?=[^>]*href="\/mata-pelajaran")(?=[^>]*class="[^"]*\bbg-bone\b)[^>]*>Kelola mata pelajaran<\/a>/);
});

test('login and registration share the teal banner, role selector and primary form action', async (context) => {
    globalThis.route = (name) => `/${name}`;
    context.after(() => { delete globalThis.route; });

    for (const [component, Page, action] of [
        ['Auth/Login', Login, 'Masuk ke SINTAS'],
        ['Auth/Register', Register, 'Kirim kode verifikasi'],
    ]) {
        const { body } = await createInertiaApp({
            page: { component, url: '/akun', version: null, props: {} },
            resolve: () => Page,
            render: renderToString,
            setup: ({ App, props }) => createElement(App, props),
        });

        assert.match(body, /<aside class="hero-pattern\b[^>]*>.*?<span class="hero-accent">Masa depan besar\.<\/span>/s);
        assert.match(body, /<fieldset[^>]*>.*?<span[^>]*class="account-role-highlight\b/s);
        assert.ok(body.includes(`<button class="button-primary w-full" type="submit">${action}</button>`));
    }
});
