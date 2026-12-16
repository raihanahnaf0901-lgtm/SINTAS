import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { createInertiaApp } from '@inertiajs/react';
import { createElement } from 'react';
import { renderToStaticMarkup, renderToString } from 'react-dom/server';
import { build, createServer } from 'vite';

const server = await createServer({ server: { middlewareMode: true, hmr: false } });
after(() => server.close());
const { RegisterSchoolForm, SchoolMembershipCard, SchoolSelector, SchoolOnboardingForms } = await server.ssrLoadModule('/resources/js/Pages/School.jsx');
const { JoinSchoolForm, SchoolEnrollmentNotice } = await server.ssrLoadModule('/resources/js/Components/SchoolUI.jsx');
const { TeacherRow } = await server.ssrLoadModule('/resources/js/Pages/SchoolAdmin.jsx');
const { SchoolAdminAccess, classroomTeacherAccess } = await server.ssrLoadModule('/resources/js/Pages/Classroom/MembersPanel.jsx');
const { profileRoleLabel, TeacherSchoolProfile } = await server.ssrLoadModule('/resources/js/Pages/Profile/Edit.jsx');
const { default: Subjects, CreateClassForm, classCreationPayload } = await server.ssrLoadModule('/resources/js/Pages/Subjects.jsx');
const render = (Component, props) => renderToStaticMarkup(createElement(Component, props));
globalThis.route = (name) => '/' + name;
after(() => { delete globalThis.route; });

test('the production manifest exposes School.jsx under the path used by Blade', async () => {
    const result = await build({ build: { write: false }, logLevel: 'error' });
    const manifestAsset = result.output.find((asset) => asset.fileName === 'manifest.json');

    assert.ok(manifestAsset, 'Vite did not generate the Laravel manifest');
    const manifest = JSON.parse(manifestAsset.source);
    assert.ok(manifest['resources/js/Pages/School.jsx']?.file, 'The school page is missing from the manifest');
});

test('school registration accepts school identity without a package or payment controls', () => {
    const html = render(RegisterSchoolForm, {});

    assert.match(html, /name="nama_sekolah"/);
    assert.match(html, /name="npsn"[^>]*inputMode="numeric"/);
    assert.match(html, /name="alamat"/);
    assert.match(html, /Daftarkan sekolah/);
    assert.doesNotMatch(html, /plan_code|langganan|Midtrans|<button[^>]*disabled/);
});

test('teacher joining explains admin approval and uses the server code limit', () => {
    const html = render(JoinSchoolForm, {});

    assert.match(html, /Kode sekolah/);
    assert.match(html, /setelah admin menyetujui/);
    assert.match(html, /Ajukan bergabung/);
    assert.match(html, /maxLength="16"/);
});

test('teacher profile requires a code, shows pending requests, and displays approved school identity', () => {
    const empty = render(TeacherSchoolProfile, {});
    const pending = render(TeacherSchoolProfile, { pendingSchool: 'SMK Contoh' });
    const accepted = render(TeacherSchoolProfile, {
        schools: [{ id: 1, nama_sekolah: '<script>SMK Contoh</script>', npsn: '01234567', alamat: 'Jl. Sekolah 1' }],
    });

    assert.match(empty, /Wajib diisi/);
    assert.match(empty, /name="kode_sekolah"/);
    assert.match(empty, /Daftarkan sekolah baru/);
    assert.match(pending, /Menunggu persetujuan dari admin SMK Contoh/);
    assert.match(pending, /Perbarui status/);
    assert.doesNotMatch(pending, /name="kode_sekolah"/);
    assert.match(accepted, /&lt;script&gt;SMK Contoh/);
    assert.match(accepted, /01234567/);
    assert.match(accepted, /Jl\. Sekolah 1/);
    assert.doesNotMatch(accepted, /<script>|Wajib diisi|name="kode_sekolah"/);
});

test('pending teachers can cancel requests and active founders see admin tools', () => {
    const school = { id: 1, nama_sekolah: 'SMK Contoh', npsn: '01234567', kode_sekolah: 'ABC123', status: 'aktif' };
    const teacher = render(SchoolMembershipCard, { membership: { status: 'pending', sekolah: school } });
    const founder = render(SchoolMembershipCard, { membership: { status: 'diterima', sekolah: { ...school, is_owner: true, is_admin: true } } });

    assert.match(teacher, /Batalkan permintaan/);
    assert.match(teacher, /Tunggu persetujuan admin sekolah/);
    assert.doesNotMatch(teacher, /ABC123|Buka admin sekolah/);
    assert.match(founder, /ABC123/);
    assert.match(founder, /Buka admin sekolah/);
    assert.match(founder, /Lihat identitas di profil/);
    assert.doesNotMatch(founder, /Batalkan permintaan|langganan|pembayaran/);
});

test('students and teachers who can create classes receive no school warning', () => {
    assert.equal(render(SchoolEnrollmentNotice, { auth: { user: { role: 'siswa' } } }), '');
    assert.equal(render(SchoolEnrollmentNotice, { auth: { user: { role: 'guru' }, canCreateClass: true } }), '');
});

test('admin can review pending teachers but cannot reject the school founder', () => {
    const member = { id: 1, status: 'pending', guru: { id: 2, nama_lengkap: '<script>Nama</script>', jenis_guru: 'guru_mapel' } };
    const regular = render(TeacherRow, { member, ownerId: 1 });
    const owner = render(TeacherRow, { member, ownerId: 2 });
    assert.match(regular, /Terima guru/);
    assert.match(regular, /Tolak/);
    assert.match(regular, /&lt;script&gt;Nama/);
    assert.doesNotMatch(regular, /<script>/);
    assert.doesNotMatch(owner, /Terima guru|>Tolak</);
});

test('accepted teachers only have mapel or piket options and pending teachers cannot change type', () => {
    const member = { id: 1, status: 'diterima', guru: { id: 2, nama_lengkap: 'Guru', jenis_guru: 'guru_piket' } };
    const html = render(TeacherRow, { member, ownerId: 1 });
    assert.match(html, /value="guru_mapel"/);
    assert.match(html, /value="guru_piket" selected=""/);
    assert.doesNotMatch(html, /value="admin_sekolah"/);
    assert.doesNotMatch(render(TeacherRow, { member: { ...member, status: 'pending' }, ownerId: 1 }), /<select/);
});

async function renderSubjects(auth) {
    const response = await createInertiaApp({
        page: { component: 'Subjects', url: '/mata-pelajaran', version: null, props: { auth } },
        resolve: () => Subjects,
        render: renderToString,
        setup: ({ App, props }) => createElement(App, props),
    });
    return response.body;
}

test('class creation uses backend eligibility and admin navigation uses school role', async () => {
    const teacher = { name: 'Guru', role: 'guru', guru: { jenis_guru: 'guru_mapel' } };
    const blocked = await renderSubjects({ user: teacher, canCreateClass: false });
    const allowed = await renderSubjects({ user: teacher, canCreateClass: true, isSchoolAdmin: true });
    assert.doesNotMatch(blocked, /\+ Buat kelas|href="\/school-admin.index"/);
    assert.match(blocked, /Pembuatan kelas tersedia untuk akun guru yang aktif/);
    assert.doesNotMatch(blocked, /wajib bergabung ke sekolah|Langganan sekolah belum aktif/);
    assert.match(allowed, /\+ Buat kelas/);
    assert.match(allowed, /href="\/school-admin.index"/);
});

test('school membership does not add an enrollment warning when class creation is allowed', async () => {
    const html = await renderSubjects({
        user: { name: 'Guru', role: 'guru', guru: { jenis_guru: 'guru_mapel' } }, canCreateClass: true,
        school: { subscription_active: false }, schoolMembership: { status: 'ditolak' },
    });
    assert.match(html, /\+ Buat kelas/);
    assert.doesNotMatch(html, /Permintaan bergabung belum disetujui|wajib bergabung|Langganan sekolah belum aktif/);
});

test('standalone class creation does not require a school or include a stale school ID', () => {
    const html = render(CreateClassForm, {});
    const payload = classCreationPayload({ nama_kelas_mapel: 'Matematika', deskripsi: '', sekolah_id: 5 });

    assert.deepEqual(payload, { nama_kelas_mapel: 'Matematika', deskripsi: '' });
    assert.match(html, /Buat kelas/);
    assert.doesNotMatch(html, /Pilih sekolah|Sekolah tujuan:|<button[^>]*disabled/);
});

test('teachers already in a school can register another school without bypassing the member-school limit', () => {
    const html = render(SchoolOnboardingForms, { hasMembership: true, canRegister: true, canJoin: false });

    assert.match(html, /Daftarkan sekolah lain/);
    assert.doesNotMatch(html, /langganan|pembayaran/);
    assert.doesNotMatch(html, /Gabung sebagai guru anggota/);
});

test('school founders without a separate member school may also request membership', () => {
    const html = render(SchoolOnboardingForms, { hasMembership: true, canRegister: true, canJoin: true });

    assert.match(html, /Daftarkan sekolah lain/);
    assert.match(html, /Gabung sebagai guru anggota/);
});

test('school selector retains the selected school and distinguishes a pending founder from an admin', () => {
    const html = render(SchoolSelector, { selectedSchoolId: 2, memberships: [
        { id: 10, status: 'diterima', sekolah: { id: 1, nama_sekolah: 'Sekolah Lama', is_owner: true, is_admin: true } },
        { id: 20, status: 'pending', sekolah: { id: 2, nama_sekolah: '<script>Sekolah Baru</script>', is_owner: true, is_admin: false } },
    ] });

    assert.match(html, /value="2" selected=""/);
    assert.match(html, /Sekolah Lama · Admin sekolah/);
    assert.match(html, /&lt;script&gt;Sekolah Baru&lt;\/script&gt; · Pendaftar sekolah \(menunggu\)/);
    assert.doesNotMatch(html, /<script>/);
    assert.match(html, /<button[^>]*disabled=""/);
});

test('class creation identifies the selected school rather than an old form school', () => {
    const payload = classCreationPayload({ nama_kelas_mapel: 'Matematika', deskripsi: 'Kelas pagi', sekolah_id: 1 }, 2);
    const html = render(CreateClassForm, { school: { id: 2, nama_sekolah: '<script>Sekolah Dua</script>' } });

    assert.deepEqual(payload, { nama_kelas_mapel: 'Matematika', deskripsi: 'Kelas pagi', sekolah_id: 2 });
    assert.match(html, /Sekolah tujuan:/);
    assert.match(html, /&lt;script&gt;Sekolah Dua/);
    assert.doesNotMatch(html, /<script>/);
});

test('school founder class creation follows backend permissions even when their teaching type is piket', async () => {
    const html = await renderSubjects({
        user: { name: 'Pendiri', role: 'guru', guru: { jenis_guru: 'guru_piket' } },
        school: { id: 2, nama_sekolah: 'Sekolah Dua' }, schoolTeacherType: 'guru_piket',
        isSchoolAdmin: true, canCreateClass: true,
    });

    assert.match(html, /\+ Buat kelas/);
    assert.match(html, /href="\/school-admin.index"/);
    assert.doesNotMatch(html, /Akun guru piket dapat memantau/);
});

test('admin teacher type editor uses the selected school membership type', () => {
    const html = render(TeacherRow, { member: {
        id: 10, status: 'diterima', jenis_guru: 'guru_piket',
        guru: { id: 3, nama_lengkap: 'Guru', jenis_guru: 'guru_mapel' },
    }, ownerId: 1, schoolId: 2 });

    assert.match(html, /value="guru_piket" selected=""/);
    assert.doesNotMatch(html, /value="guru_mapel" selected=""/);
});

test('implicit school admin access is permanent, escaped, and has no revoke controls', () => {
    const html = render(SchoolAdminAccess, { admin: { id: 3, nama_lengkap: '<script>Pendiri</script>' } });

    assert.match(html, /&lt;script&gt;Pendiri/);
    assert.match(html, /Admin sekolah · Akses tetap/);
    assert.match(html, /dapat memantau kelas/);
    assert.match(html, /dikelola melalui keanggotaan sekolah/);
    assert.doesNotMatch(html, /<script>|<button|<select|<form/);
    assert.equal(render(SchoolAdminAccess, { admin: null }), '');
});

test('implicit admin is not duplicated in the whitelist and neither founder nor creator can be selected for access revocation', () => {
    const entries = [{ id: 10, guru_id: 1 }, { id: 20, guru_id: 2 }, { id: 30, guru_id: 3 }];
    const teachers = [{ id: 1 }, { id: 2 }, { id: 3 }];

    assert.deepEqual(classroomTeacherAccess({ entries, teachers, creatorId: 1, adminId: 3 }), {
        entries: [entries[0], entries[1]], options: [teachers[1]],
    });
    assert.deepEqual(classroomTeacherAccess({ entries, teachers, creatorId: 1 }), {
        entries, options: [teachers[1], teachers[2]],
    });
});

test('profile reflects the global teacher role and school admin status', () => {
    const user = { role: 'guru', guru: { jenis_guru: 'guru_piket' } };

    assert.equal(profileRoleLabel({ user, isSchoolAdmin: true, schoolTeacherType: 'guru_piket' }), 'Admin sekolah');
    assert.equal(profileRoleLabel({ user, schoolTeacherType: 'guru_mapel' }), 'Guru');
    assert.equal(profileRoleLabel({ user: { role: 'guru', guru: { jenis_guru: 'guru_mapel' } }, schoolTeacherType: 'guru_piket' }), 'Guru');
    assert.equal(profileRoleLabel({ user }), 'Guru');
    assert.equal(profileRoleLabel({ user: { role: 'siswa' } }), 'Siswa');
});
