import { Button, Field, Notice, useApiForm } from '@/Components/AcademicUI';

export function SchoolEnrollmentNotice({ auth }) {
    if (auth?.user?.role !== 'guru' || auth.canCreateClass) return null;
    return <div className="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">Pembuatan kelas tersedia untuk akun guru yang aktif.</div>;
}

export function SchoolIdentity({ school }) {
    return <dl className="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
        <div><dt className="text-slate-500">Nama sekolah</dt><dd className="mt-1 break-words font-semibold">{school.nama_sekolah}</dd></div>
        <div><dt className="text-slate-500">NPSN</dt><dd className="mt-1 font-semibold">{school.npsn}</dd></div>
        {school.alamat && <div className="sm:col-span-2"><dt className="text-slate-500">Alamat</dt><dd className="mt-1 whitespace-pre-line break-words font-semibold">{school.alamat}</dd></div>}
    </dl>;
}

export function JoinSchoolForm({ onUpdated, embedded = false }) {
    const form = useApiForm({ kode_sekolah: '' });

    async function submit(event) {
        event.preventDefault();
        const result = await form.submit('post', '/api/v1/sekolah/gabung');
        if (result) onUpdated?.(result.message);
    }

    return <form onSubmit={submit} className={embedded ? 'flex flex-col items-start gap-4' : 'surface flex flex-col gap-5 p-6'}>
        {!embedded && <div>
            <h2 className="text-lg font-bold">Bergabung ke sekolah</h2>
            <p className="mt-2 text-sm leading-6 text-slate-500">Minta kode kepada admin sekolah. Data sekolah akan tampil di profil setelah admin menyetujui permintaan Anda.</p>
        </div>}
        <div className="w-full">
            <Field label="Kode sekolah" error={form.errors.kode_sekolah}>
                <input className="input uppercase" name="kode_sekolah" required maxLength={16} autoComplete="off" autoCapitalize="characters" value={form.data.kode_sekolah} onChange={(event) => form.setData('kode_sekolah', event.target.value)} placeholder="Kode dari admin sekolah" />
            </Field>
        </div>
        <Notice message={form.errors._general} />
        <Button type="submit" disabled={form.processing}>{form.processing ? 'Mengirim permintaan...' : 'Ajukan bergabung'}</Button>
    </form>;
}
