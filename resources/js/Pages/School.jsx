import { Button, EmptyState, Field, LoadingState, Notice, StatusBadge, useApiData, useApiForm } from '@/Components/AcademicUI';
import { JoinSchoolForm, SchoolIdentity } from '@/Components/SchoolUI';
import StudentLayout from '@/Layouts/StudentLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

export function RegisterSchoolForm({ onUpdated }) {
    const form = useApiForm({ nama_sekolah: '', npsn: '', alamat: '' });

    async function submit(event) {
        event.preventDefault();
        const result = await form.submit('post', '/api/v1/sekolah');
        if (result) onUpdated?.(result.message);
    }

    return <form onSubmit={submit} className="surface flex flex-col gap-5 p-6">
        <div>
            <h2 className="text-lg font-bold">Daftarkan sekolah baru</h2>
            <p className="mt-2 text-sm leading-6 text-slate-500">Isi data resmi sekolah. Setelah mendaftar, Anda menjadi admin dan bisa membagikan kode sekolah kepada guru lain.</p>
        </div>
        <Field label="Nama sekolah" error={form.errors.nama_sekolah}>
            <input className="input" name="nama_sekolah" required maxLength={255} value={form.data.nama_sekolah} onChange={(event) => form.setData('nama_sekolah', event.target.value)} />
        </Field>
        <Field label="NPSN" error={form.errors.npsn}>
            <input className="input" name="npsn" required inputMode="numeric" pattern="[0-9]{8}" maxLength={8} title="Masukkan 8 angka NPSN sekolah." value={form.data.npsn} onChange={(event) => form.setData('npsn', event.target.value)} placeholder="8 angka" />
        </Field>
        <Field label="Alamat (opsional)" error={form.errors.alamat}>
            <textarea className="input" name="alamat" rows={3} maxLength={2000} value={form.data.alamat} onChange={(event) => form.setData('alamat', event.target.value)} />
        </Field>
        <Notice message={form.errors._general} />
        <Button type="submit" disabled={form.processing}>{form.processing ? 'Mendaftarkan sekolah...' : 'Daftarkan sekolah'}</Button>
    </form>;
}

export function SchoolMembershipCard({ membership, onUpdated }) {
    const form = useApiForm({});
    const school = membership.sekolah;
    const pending = membership.status === 'pending';
    const active = school.status === 'aktif';

    async function cancel() {
        const result = await form.submit('delete', '/api/v1/sekolah/permintaan', { sekolah_id: school.id });
        if (result) onUpdated?.(result.message);
    }

    return <section className="surface flex flex-col gap-5 p-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 className="text-lg font-bold">{school.is_owner ? 'Sekolah yang Anda kelola' : 'Sekolah dipilih'}</h2>
            <StatusBadge status={active ? membership.status : school.status} />
        </div>
        <SchoolIdentity school={school} />
        {pending && active && <p className="text-sm text-slate-600">Permintaan terkirim. Tunggu persetujuan admin sekolah.</p>}
        {active && !pending && school.kode_sekolah && <div className="rounded-xl bg-slate-50 p-4">
            <p className="text-xs text-slate-500">Kode sekolah</p>
            <p className="mt-2 select-all break-all font-mono text-lg font-bold text-teal-800">{school.kode_sekolah}</p>
        </div>}
        <div className="flex flex-wrap gap-3">
            {school.is_admin && <Link href={route('school-admin.index', { sekolah_id: school.id })} className="button-primary">Buka admin sekolah</Link>}
            {active && !pending && <Link href={route('profile.edit') + '#sekolah-mengajar'} className="button-secondary">Lihat identitas di profil</Link>}
            {pending && !school.is_owner && <Button variant="danger" disabled={form.processing} onClick={cancel}>{form.processing ? 'Membatalkan...' : 'Batalkan permintaan'}</Button>}
        </div>
        <Notice message={form.errors._general} />
    </section>;
}

export function SchoolSelector({ memberships = [], selectedSchoolId, onSelected }) {
    const form = useApiForm({ sekolah_id: String(selectedSchoolId ?? '') });
    if (memberships.length < 2) return null;
    const changed = form.data.sekolah_id && String(selectedSchoolId) !== form.data.sekolah_id;

    async function submit(event) {
        event.preventDefault();
        if (!changed) return;
        const result = await form.submit('post', '/api/v1/sekolah/pilih');
        if (result) onSelected?.(result.message);
    }

    return <form onSubmit={submit} className="surface flex flex-col items-start gap-4 p-6">
        <div>
            <h2 className="text-lg font-bold">Pilih sekolah</h2>
            <p className="mt-1 text-sm leading-6 text-slate-500">Pilihan ini menentukan sekolah untuk kelas baru dan menu admin.</p>
        </div>
        <div className="w-full">
            <Field label="Sekolah dipilih" error={form.errors.sekolah_id}>
                <select className="input" name="sekolah_id" required disabled={form.processing} value={form.data.sekolah_id} onChange={(event) => form.setData('sekolah_id', event.target.value)}>
                    <option value="">Pilih sekolah</option>
                    {memberships.map((entry) => <option key={entry.id} value={entry.sekolah.id}>
                        {entry.sekolah.nama_sekolah} · {entry.sekolah.is_admin ? 'Admin sekolah' : entry.sekolah.is_owner ? 'Pendaftar sekolah' : 'Guru anggota'}
                        {entry.status === 'pending' && ' (menunggu)'}
                        {entry.status === 'ditolak' && ' (ditolak/dibatalkan)'}
                    </option>)}
                </select>
            </Field>
        </div>
        <Notice message={form.errors._general} />
        <Button type="submit" disabled={form.processing || !changed}>{form.processing ? 'Mengganti sekolah...' : 'Gunakan sekolah ini'}</Button>
    </form>;
}

export function SchoolOnboardingForms({ hasMembership, canRegister, canJoin, onUpdated }) {
    const [mode, setMode] = useState('');
    if (!hasMembership) return <div className="grid items-start gap-6 lg:grid-cols-2">
        {canJoin && <JoinSchoolForm onUpdated={onUpdated} />}
        {canRegister && <RegisterSchoolForm onUpdated={onUpdated} />}
    </div>;

    return <section className="flex flex-col gap-5">
        <div className="surface flex flex-wrap gap-3 p-6">
            {canRegister && <Button variant="secondary" aria-expanded={mode === 'register'} onClick={() => setMode(mode === 'register' ? '' : 'register')}>{mode === 'register' ? 'Tutup pendaftaran sekolah' : 'Daftarkan sekolah lain'}</Button>}
            {canJoin && <Button variant="secondary" aria-expanded={mode === 'join'} onClick={() => setMode(mode === 'join' ? '' : 'join')}>{mode === 'join' ? 'Tutup pengajuan sekolah' : 'Gabung sebagai guru anggota'}</Button>}
        </div>
        {mode === 'register' && canRegister && <RegisterSchoolForm onUpdated={onUpdated} />}
        {mode === 'join' && canJoin && <JoinSchoolForm onUpdated={onUpdated} />}
    </section>;
}

export default function School() {
    const auth = usePage().props.auth;
    const resource = useApiData('/api/v1/sekolah');
    const [message, setMessage] = useState('');
    const membership = resource.data?.membership;
    const school = membership?.sekolah;
    const hasMembership = Boolean(membership && membership.status !== 'ditolak');

    function refresh(updatedMessage = '') {
        setMessage(updatedMessage);
        resource.reload();
        router.reload({ only: ['auth'] });
    }

    return <StudentLayout active="master" title="Data sekolah">
        <Head title="Data sekolah" />
        <div className="mb-7 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 className="text-3xl font-extrabold tracking-tight">Data sekolah</h1>
                <p className="mt-2 max-w-2xl text-sm leading-6 text-slate-500">Bergabung ke sekolah tempat Anda mengajar atau daftarkan sekolah yang belum terdaftar.</p>
            </div>
            {membership?.status === 'pending' && <Button variant="secondary" onClick={() => refresh()}>Perbarui status</Button>}
        </div>
        {auth.canManageSchoolReferences && <Link href={route('school-reference.index')} className="mb-6 inline-flex text-sm font-bold text-teal-700 underline">Referensi mata pelajaran &amp; kelas</Link>}
        {message && <div className="mb-5"><Notice tone="success" message={message} /></div>}
        {resource.loading ? <LoadingState /> : resource.error ? (
            <div className="flex flex-col gap-3"><Notice message={resource.error} /><Button variant="secondary" onClick={() => refresh()} className="self-start">Coba lagi</Button></div>
        ) : !resource.data ? <EmptyState title="Data sekolah belum tersedia" /> : (
            <div className="flex flex-col gap-6">
                <SchoolSelector key={school?.id ?? 'none'} memberships={resource.data.memberships} selectedSchoolId={school?.id} onSelected={refresh} />
                {membership?.status === 'ditolak' && <Notice message={'Permintaan bergabung ke ' + school.nama_sekolah + ' ditolak atau dibatalkan. Hubungi admin sekolah untuk mengajukan kembali.'} />}
                {hasMembership && <SchoolMembershipCard key={membership.id} membership={membership} onUpdated={refresh} />}
                <SchoolOnboardingForms key={membership?.id ?? 'none'} hasMembership={hasMembership} canRegister={resource.data.can_register_school} canJoin={resource.data.can_join_school} onUpdated={refresh} />
            </div>
        )}
    </StudentLayout>;
}
