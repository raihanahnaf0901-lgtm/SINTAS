import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { createInertiaApp, Link } from '@inertiajs/react';
import { Children, createElement } from 'react';
import { renderToString } from 'react-dom/server';
import { createServer } from 'vite';

const server = await createServer({ server: { middlewareMode: true, hmr: false } });
after(() => server.close());
const { default: Welcome } = await server.ssrLoadModule('/resources/js/Pages/Welcome.jsx');
const { default: Login } = await server.ssrLoadModule('/resources/js/Pages/Auth/Login.jsx');
const { default: GuestLayout } = await server.ssrLoadModule('/resources/js/Layouts/GuestLayout.jsx');
const { default: AccountAuthForm, submitAccountLogin } = await server.ssrLoadModule('/resources/js/Components/AccountAuthForm.jsx');

function findLinks(children, destination) {
    return Children.toArray(children).flatMap((child) => {
        if (child.type === Link && child.props.href === destination) {
            return [child];
        }

        return findLinks(child.props?.children, destination);
    });
}

function renderAuthForm(props) {
    return createInertiaApp({
        page: { component: 'AccountAuthForm', url: props.registering ? '/register' : '/login', version: null, props },
        resolve: () => AccountAuthForm,
        render: renderToString,
        setup: ({ App, props }) => createElement(App, props),
    });
}

test('both welcome links to login opt in to a page transition', (context) => {
    globalThis.route = (name) => name === 'home' ? '/' : `/${name}`;
    context.after(() => { delete globalThis.route; });

    const loginLinks = findLinks(Welcome(), '/login');

    assert.equal(loginLinks.length, 2);
    for (const link of loginLinks) {
        assert.equal(link.props.viewTransition, true);
    }
});

test('all links from login back to the welcome page opt in to a page transition', (context) => {
    globalThis.route = () => '/';
    context.after(() => { delete globalThis.route; });

    const homeLinks = findLinks(GuestLayout(Login({}).props), '/');

    assert.equal(homeLinks.length, 3);
    assert.ok(homeLinks.every((link) => link.props.viewTransition));
});

test('login requests a page transition and resets the password after submission', (context) => {
    globalThis.route = (name) => `/${name}`;
    context.after(() => { delete globalThis.route; });
    const form = { post() {}, reset() {} };
    const post = context.mock.method(form, 'post');
    const reset = context.mock.method(form, 'reset');

    submitAccountLogin(form);

    assert.equal(post.mock.callCount(), 1);
    const [url, options] = post.mock.calls[0].arguments;
    assert.equal(url, '/login');
    assert.equal(options.viewTransition, true);
    options.onFinish();
    assert.deepEqual(reset.mock.calls[0].arguments, ['password']);
});

test('the login role switch shows the active account and only exposes teacher guidance for teachers', async (context) => {
    globalThis.route = (name, parameters) => parameters ? `/${name}?role=${parameters.role}` : `/${name}`;
    context.after(() => { delete globalThis.route; });

    for (const role of ['siswa', 'guru']) {
        const isTeacher = role === 'guru';
        const { body } = await renderAuthForm({ initialRole: role });

        const checkedRole = body.match(/<input\b(?=[^>]*type="radio")(?=[^>]*checked="")[^>]*value="([^"]+)"/);
        assert.equal(checkedRole?.[1], role);
        assert.equal(body.includes('translate-x-[calc(100%+0.5rem)]'), isTeacher);
        assert.match(body, new RegExp(`<div aria-hidden="${!isTeacher}"[^>]*>\\s*<div[^>]*>\\s*<p[^>]*>Gunakan akun guru`));
        assert.match(body, new RegExp(`<a[^>]*href="/register\\?role=${role}"[^>]*>Daftar akun ${role}</a>`));
    }
});

test('registration keeps teacher fields disabled and hidden for students and links back to login', async (context) => {
    globalThis.route = (name) => `/${name}`;
    context.after(() => { delete globalThis.route; });

    for (const role of ['siswa', 'guru']) {
        const isTeacher = role === 'guru';
        const { body } = await renderAuthForm({ registering: true, initialRole: role });

        const teacherFields = body.match(/<div aria-hidden="(true|false)"[^>]*><div[^>]*>(<fieldset[^>]*>)<legend[^>]*>Data guru/);
        assert.equal(teacherFields?.[1], String(!isTeacher));
        assert.equal(teacherFields[2].includes('disabled=""'), !isTeacher);
        assert.equal(body.includes('translate-x-[calc(100%+0.5rem)]'), isTeacher);
        assert.match(body, /<a[^>]*href="\/login"[^>]*>Sudah punya akun\? Masuk<\/a>/);
    }
});
