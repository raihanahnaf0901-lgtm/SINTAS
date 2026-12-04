import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { createInertiaApp } from '@inertiajs/react';
import { createElement } from 'react';
import { renderToStaticMarkup, renderToString } from 'react-dom/server';
import { createServer } from 'vite';

const server = await createServer({ server: { middlewareMode: true, hmr: false } });
after(() => server.close());
const { default: AccountAuthForm } = await server.ssrLoadModule('/resources/js/Components/AccountAuthForm.jsx');
const { api } = await server.ssrLoadModule('/resources/js/Components/AcademicUI.jsx');
const { default: MembersPanel } = await server.ssrLoadModule('/resources/js/Pages/Classroom/MembersPanel.jsx');
const { default: ClassroomContentPanel, ContentCard } = await server.ssrLoadModule('/resources/js/Pages/Classroom/ClassroomContentPanel.jsx');
const { default: TasksPanel, TaskCard } = await server.ssrLoadModule('/resources/js/Pages/Classroom/TasksPanel.jsx');
const { default: SubjectTasks, classroomTabs } = await server.ssrLoadModule('/resources/js/Pages/SubjectTasks.jsx');
const { default: SupplementalGradesPanel } = await server.ssrLoadModule('/resources/js/Pages/Classroom/SupplementalGradesPanel.jsx');
const { default: StudentLayout } = await server.ssrLoadModule('/resources/js/Layouts/StudentLayout.jsx');
const render = (Component, props) => renderToStaticMarkup(createElement(Component, props));
globalThis.route = (name) => '/' + name;
after(() => { delete globalThis.route; });

const classroom = { id: 3, status: 'aktif', guru_pembuat_id: 5 };
const piket = { isTeacher: true, classRole: 'guru_piket', teacherId: 9, createTask: true, createAnnouncement: true, viewGrades: false };
const owner = { isTeacher: true, classRole: 'guru_pengajar', teacherId: 5, createTask: true, manageAcademic: true, reviewMembers: true, viewGrades: true };

test('teacher registration has only student and teacher account types', () => {
    const html = render(AccountAuthForm, { registering: true, initialRole: 'guru' });

    assert.match(html, /name="role"[^>]*value="siswa"/);
    assert.match(html, /name="role"[^>]*value="guru"/);
    assert.match(html, /name="nip"/);
    assert.doesNotMatch(html, /jenis_guru|Guru Piket|Guru Pengajar/);
});

test('task controls follow the teacher role in the current class and task author', () => {
    const task = { id: 1, guru_id: 9, judul: 'Latihan', jenis: 'tugas', deadline: '2099-01-01T00:00:00Z' };
    const own = render(TaskCard, { task, permissions: piket });
    const other = render(TaskCard, { task: { ...task, guru_id: 5 }, permissions: piket });
    const teacher = render(TaskCard, { task, permissions: owner, canManage: true });
    const archived = render(TaskCard, { task, permissions: { ...piket, createTask: false } });
    const admin = render(TaskCard, { task, permissions: { isTeacher: true, viewAllSubmissions: true } });

    assert.match(own, /Status pengumpulan/);
    assert.match(own, /Edit tugas/);
    assert.match(own, /Hapus tugas/);
    assert.doesNotMatch(own, /Penilaian/);
    assert.doesNotMatch(other, /Status pengumpulan|Edit tugas|Hapus tugas/);
    assert.match(other, /Latihan/);
    assert.match(teacher, /Penilaian/);
    assert.match(teacher, /Edit tugas/);
    assert.doesNotMatch(archived, /Edit tugas|Hapus tugas/);
    assert.match(admin, /Status pengumpulan/);
    assert.doesNotMatch(admin, /Penilaian|Edit tugas|Hapus tugas/);
    assert.match(render(TasksPanel, { kelasMapel: classroom, permissions: piket }), /Buat tugas/);
    assert.doesNotMatch(render(TasksPanel, { kelasMapel: classroom, permissions: { isTeacher: false } }), /Buat tugas/);
});

test('the grade tabs follow read permissions and members can find material and announcements', () => {
    const memberTabs = classroomTabs({ isTeacher: false, viewGrades: true, viewRekap: true }).map(([key]) => key);
    const piketTabs = classroomTabs(piket).map(([key]) => key);

    assert.deepEqual(memberTabs, ['tugas', 'materi', 'pengumuman', 'jadwal', 'ujian', 'nilai', 'rekap']);
    assert.deepEqual(piketTabs, ['tugas', 'materi', 'pengumuman', 'jadwal', 'ujian', 'anggota']);
});

test('the sidebar highlights the main menu for the current classroom tab', async () => {
    const cases = [
        ['tugas', 'Tugas'], ['jadwal', 'Jadwal pelajaran'], ['ujian', 'Ujian'],
        ['nilai', 'Nilai saya'], ['rekap', 'Nilai saya'], ['materi', 'Mata pelajaran'], ['pengumuman', 'Mata pelajaran'],
    ];

    for (const [section, expectedLabel] of cases) {
        const { body } = await createInertiaApp({
            page: {
                component: 'SubjectTasks', url: `/mata-pelajaran/3/${section}`, version: null,
                props: {
                    auth: { user: { name: 'Siswa', role: 'siswa' } },
                    kelasMapel: { ...classroom, nama_kelas_mapel: 'Bahasa Indonesia' },
                    permissions: { isTeacher: false, viewGrades: true, viewRekap: true }, section,
                },
            },
            resolve: () => SubjectTasks,
            render: renderToString,
            setup: ({ App, props }) => createElement(App, props),
        });

        const sidebar = body.match(/<nav aria-label="Navigasi utama"[^>]*>(.*?)<\/nav>/s)?.[1] ?? '';
        const activeLinks = [...sidebar.matchAll(/<a\b[^>]*aria-current="page"[^>]*>(.*?)<\/a>/gs)];
        const activeLabels = activeLinks.map(([, contents]) => contents.match(/<span>([^<]+)<\/span>/)?.[1]);
        assert.deepEqual(activeLabels, [expectedLabel], section);
    }
});

test('the mobile menu trigger starts collapsed in the sticky header', async () => {
    const { body } = await createInertiaApp({
        page: {
            component: 'StudentLayout', url: '/dashboard', version: null,
            props: { auth: { user: { name: 'Siswa', role: 'siswa' } }, title: 'Beranda' },
        },
        resolve: () => StudentLayout,
        render: renderToString,
        setup: ({ App, props }) => createElement(App, props),
    });

    const header = body.match(/<header\b[^>]*>.*?<\/header>/s)?.[0] ?? '';
    const toggle = header.match(/<button\b[^>]*aria-label="Buka semua menu"[^>]*>/)?.[0] ?? '';
    assert.match(header, /class="[^"]*sticky top-0/);
    assert.match(toggle, /aria-expanded="false"/);
    assert.doesNotMatch(body, /aria-label="Semua menu seluler"/);
    assert.match(body, /<nav aria-label="Navigasi seluler"/);
});

test('the owner and school administrator can manage classroom members', () => {
    const teacher = render(MembersPanel, { kelasMapel: classroom, permissions: owner });
    const monitor = render(MembersPanel, { kelasMapel: classroom, permissions: piket });
    const administrator = render(MembersPanel, { kelasMapel: classroom, permissions: { isTeacher: true, reviewMembers: true } });

    assert.match(teacher, /Tambah siswa/);
    assert.match(teacher, /Undang Guru Piket/);
    assert.match(administrator, /Tambah siswa/);
    assert.match(administrator, /Undang Guru Piket/);
    assert.doesNotMatch(monitor, /Tambah siswa|Undang Guru Piket/);
});

test('a duty teacher can create an announcement but has no material editor', () => {
    const announcement = render(ClassroomContentPanel, { kelasMapel: classroom, permissions: piket, section: 'pengumuman' });
    const material = render(ClassroomContentPanel, { kelasMapel: classroom, permissions: piket, section: 'materi' });
    const card = render(ContentCard, { item: { judul: '<script>alert(1)</script>', isi: 'Bahan pembelajaran', tautan: 'javascript:alert(1)' }, canAct: true });

    assert.match(announcement, /Buat pengumuman/);
    assert.doesNotMatch(material, /Buat materi/);
    assert.match(card, /&lt;script&gt;/);
    assert.doesNotMatch(card, /<script>|href=|<button/);
});

test('manual grades and Excel import controls require grade management access', () => {
    const base = '/api/v1/kelas-mapel/3';
    const editing = render(SupplementalGradesPanel, { base, canManage: true });
    const readOnly = render(SupplementalGradesPanel, { base, canManage: false });

    assert.match(editing, /Tambah nilai manual/);
    assert.match(editing, /Import Excel/);
    assert.doesNotMatch(readOnly, /Tambah nilai manual|Import Excel/);
});

test('successful deletion without a response body is handled as a completed form submission', async () => {
    globalThis.window = { axios: { request: async () => ({ status: 204, data: '' }) } };
    try {
        assert.deepEqual(await api('delete', '/api/v1/kelas-mapel/3/tugas/1'), {});
    } finally {
        delete globalThis.window;
    }
});
